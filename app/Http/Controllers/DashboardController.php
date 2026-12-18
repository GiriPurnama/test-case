<?php

namespace App\Http\Controllers;

use App\Models\ManualGuideExport;
use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\UatCycle;
use App\Models\UatFinding;
use App\Models\User;
use App\Services\DeveloperWorkloadService;
use App\Support\TestCaseFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $filters = TestCaseFilters::fromRequest($request, defaultRange: true);

        $cacheKey = 'dashboard.stats.'.$user->id.'.'.md5(json_encode($filters));
        $minutes = (int) config('uat.dashboard_cache_minutes', 5);

        $stats = Cache::remember($cacheKey, now()->addMinutes($minutes), function () use ($filters, $user) {
            return $this->computeStats($filters, $user);
        });

        $query = TestCase::query()->visibleTo($user)->filter($filters);

        $counts = (clone $query)
            ->select('result', DB::raw('count(*) as total'))
            ->groupBy('result')
            ->pluck('total', 'result');

        $total = (int) $counts->sum();
        $passed = (int) ($counts[TestCase::RESULT_PASSED] ?? 0);
        $failed = (int) ($counts[TestCase::RESULT_FAILED] ?? 0);
        $blocked = (int) ($counts[TestCase::RESULT_BLOCKED] ?? 0);
        $notRun = (int) ($counts[TestCase::RESULT_NOT_RUN] ?? 0);
        $executed = $passed + $failed + $blocked;

        $moduleStats = (clone $query)
            ->whereNotNull('module')
            ->select('module', DB::raw('count(*) as total'))
            ->selectRaw('sum(case when result = ? then 1 else 0 end) as passed', [TestCase::RESULT_PASSED])
            ->selectRaw('sum(case when result = ? then 1 else 0 end) as failed', [TestCase::RESULT_FAILED])
            ->selectRaw('sum(case when result = ? then 1 else 0 end) as blocked', [TestCase::RESULT_BLOCKED])
            ->groupBy('module')
            ->orderByDesc('total')
            ->get();

        $typeStats = (clone $query)
            ->select('type', DB::raw('count(*) as total'))
            ->selectRaw('sum(case when result = ? then 1 else 0 end) as passed', [TestCase::RESULT_PASSED])
            ->groupBy('type')
            ->orderBy('type')
            ->get();

        $dailyStats = (clone $query)
            ->whereNotNull('test_date')
            ->select('test_date', DB::raw('count(*) as total'))
            ->selectRaw('sum(case when result = ? then 1 else 0 end) as passed', [TestCase::RESULT_PASSED])
            ->selectRaw('sum(case when result = ? then 1 else 0 end) as failed', [TestCase::RESULT_FAILED])
            ->selectRaw('sum(case when result = ? then 1 else 0 end) as blocked', [TestCase::RESULT_BLOCKED])
            ->groupBy('test_date')
            ->orderBy('test_date')
            ->get();

        $recent = (clone $query)
            ->with('project')
            ->orderByDesc('test_date')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        return view('dashboard', [
            'filters' => $filters,
            'stats' => $stats,
            'moduleStats' => $moduleStats,
            'typeStats' => $typeStats,
            'dailyStats' => $dailyStats,
            'recent' => $recent,
            'projects' => TestProject::query()->visibleTo($user)->orderBy('name')->get(),
            'modules' => TestCase::query()->visibleTo($user)->whereNotNull('module')->distinct()->orderBy('module')->pluck('module'),
            'findingStats' => $this->findingStats(),
            'findingModuleStats' => $this->findingModuleStats(),
            'findingAging' => $this->findingAging(),
            'guideReadiness' => $this->guideReadiness($filters, $user),
            'testerWorkload' => $this->testerWorkload($user),
            'developerWorkload' => $this->developerWorkload(),
            'activeCycles' => $this->activeCycles(),
            'attentionFindings' => $this->attentionFindings($user),
        ]);
    }

    /**
     * Statistik utama dashboard (di-cache).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function computeStats(array $filters, User $user): array
    {
        $query = TestCase::query()->visibleTo($user)->filter($filters);

        $counts = (clone $query)
            ->select('result', DB::raw('count(*) as total'))
            ->groupBy('result')
            ->pluck('total', 'result');

        $total = (int) $counts->sum();
        $passed = (int) ($counts[TestCase::RESULT_PASSED] ?? 0);
        $failed = (int) ($counts[TestCase::RESULT_FAILED] ?? 0);
        $blocked = (int) ($counts[TestCase::RESULT_BLOCKED] ?? 0);
        $notRun = (int) ($counts[TestCase::RESULT_NOT_RUN] ?? 0);
        $executed = $passed + $failed + $blocked;

        return [
            'total' => $total,
            'passed' => $passed,
            'failed' => $failed,
            'blocked' => $blocked,
            'not_run' => $notRun,
            'executed' => $executed,
            'pass_rate' => $executed > 0 ? round($passed / $executed * 100, 1) : 0,
        ];
    }

    /**
     * Temuan yang perlu perhatian: melewati target atau sudah dieskalasi.
     */
    private function attentionFindings(User $user): Collection
    {
        return UatFinding::query()
            ->visibleTo($user)
            ->open()
            ->whereNotNull('due_date')
            ->where(function ($query) {
                $query->whereDate('due_date', '<', now()->toDateString())
                    ->orWhereNotNull('sla_escalated_at');
            })
            ->with(['assignee', 'project'])
            ->orderBy('due_date')
            ->limit(8)
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function findingStats(): array
    {
        $open = UatFinding::query()->visibleTo(auth()->user())->open();

        return [
            'open' => (clone $open)->count(),
            'ready' => UatFinding::query()->visibleTo(auth()->user())->where('status', 'siap_uji')->count(),
            'overdue' => (clone $open)->whereNotNull('due_date')->whereDate('due_date', '<', now())->count(),
            'total' => UatFinding::query()->visibleTo(auth()->user())->count(),
            'by_severity' => (clone $open)->select('severity', DB::raw('count(*) as total'))
                ->groupBy('severity')
                ->pluck('total', 'severity'),
            'oldest' => (clone $open)->orderBy('created_at')->first(),
        ];
    }

    /**
     * Temuan terbuka per modul.
     */
    private function findingModuleStats(): Collection
    {
        return UatFinding::query()
            ->visibleTo(auth()->user())
            ->open()
            ->join('test_cases', 'test_cases.id', '=', 'uat_findings.test_case_id')
            ->select('test_cases.module', DB::raw('count(*) as total'))
            ->groupBy('test_cases.module')
            ->orderByDesc('total')
            ->get();
    }

    /**
     * Umur temuan terbuka dalam beberapa kelompok hari.
     *
     * @return array<string, int>
     */
    private function findingAging(): array
    {
        $aging = ['0-7 hari' => 0, '8-30 hari' => 0, '>30 hari' => 0];

        UatFinding::query()->visibleTo(auth()->user())->open()->get(['created_at'])->each(function (UatFinding $finding) use (&$aging) {
            $age = $finding->ageInDays();

            if ($age <= 7) {
                $aging['0-7 hari']++;
            } elseif ($age <= 30) {
                $aging['8-30 hari']++;
            } else {
                $aging['>30 hari']++;
            }
        });

        return $aging;
    }

    /**
     * Kesiapan test case Passed untuk dijadikan manual guide.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, int|float>
     */
    private function guideReadiness(array $filters, User $user): array
    {
        $passedCases = TestCase::query()
            ->visibleTo($user)
            ->filter($filters)
            ->where('result', TestCase::RESULT_PASSED)
            ->with(['evidences', 'findings'])
            ->get();

        $passed = $passedCases->count();
        $withImages = $passedCases->filter(fn (TestCase $case) => $case->evidences->contains(fn ($evidence) => $evidence->isImage()))->count();
        $withOpenFindings = $passedCases->filter(fn (TestCase $case) => $case->findings->contains(fn ($finding) => $finding->isOpen()))->count();

        return [
            'passed' => $passed,
            'with_images' => $withImages,
            'with_open_findings' => $withOpenFindings,
            'percent' => $passed > 0 ? round($withImages / $passed * 100, 1) : 0.0,
            'exports' => ManualGuideExport::query()
                ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
                ->count(),
            'final_exports' => ManualGuideExport::query()
                ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
                ->where('status', 'final')
                ->count(),
        ];
    }

    /**
     * Beban kerja per tester.
     */
    private function testerWorkload(User $user): Collection
    {
        return TestCase::query()
            ->visibleTo($user)
            ->whereNotNull('tester_id')
            ->select('tester_id', DB::raw('count(*) as total'))
            ->selectRaw('sum(case when result = ? then 1 else 0 end) as passed', [TestCase::RESULT_PASSED])
            ->selectRaw('sum(case when result = ? then 1 else 0 end) as failed', [TestCase::RESULT_FAILED])
            ->selectRaw('sum(case when result = ? then 1 else 0 end) as pending', [TestCase::RESULT_NOT_RUN])
            ->groupBy('tester_id')
            ->orderByDesc('total')
            ->get()
            ->map(function ($row) {
                $row->tester = User::find($row->tester_id);

                return $row;
            });
    }

    /**
     * Beban kerja per developer: temuan aktif, siap diuji, dan yang terlambat.
     *
     * @return Collection<int, object>
     */
    private function developerWorkload(): Collection
    {
        return app(DeveloperWorkloadService::class)->forViewer(auth()->user());
    }

    /**
     * Progres ronde UAT yang sedang aktif.
     */
    private function activeCycles(): Collection
    {
        $user = auth()->user();

        return UatCycle::query()
            ->where('status', 'aktif')
            ->when($user, fn ($query) => $query->whereHas('testCases', fn ($case) => $case->visibleTo($user)))
            ->withCount('testCases')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(function (UatCycle $cycle) use ($user) {
                $counts = TestCase::query()
                    ->when($user, fn ($query) => $query->visibleTo($user))
                    ->whereHas('cycles', fn ($query) => $query->where('uat_cycles.id', $cycle->id))
                    ->selectRaw('count(*) as total')
                    ->selectRaw('sum(case when result = ? then 1 else 0 end) as passed', [TestCase::RESULT_PASSED])
                    ->selectRaw('sum(case when result = ? then 1 else 0 end) as failed', [TestCase::RESULT_FAILED])
                    ->selectRaw('sum(case when result = ? then 1 else 0 end) as blocked', [TestCase::RESULT_BLOCKED])
                    ->first();

                $total = (int) ($counts->total ?? 0);
                $done = (int) ($counts->passed ?? 0) + (int) ($counts->failed ?? 0) + (int) ($counts->blocked ?? 0);

                $cycle->progress = [
                    'total' => $total,
                    'passed' => (int) ($counts->passed ?? 0),
                    'failed' => (int) ($counts->failed ?? 0),
                    'percent' => $total > 0 ? round($done / $total * 100, 1) : 0.0,
                ];

                return $cycle;
            });
    }
}
