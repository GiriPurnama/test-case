<?php

namespace App\Http\Controllers;

use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\UatCycle;
use App\Models\UatFinding;
use App\Models\User;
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
        $filters = TestCaseFilters::fromRequest($request, defaultRange: true);

        $cacheKey = 'dashboard.stats.'.md5(json_encode($filters));
        $minutes = (int) config('uat.dashboard_cache_minutes', 5);

        $stats = Cache::remember($cacheKey, now()->addMinutes($minutes), function () use ($filters) {
            return $this->computeStats($filters);
        });

        $query = TestCase::query()->filter($filters);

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
            'projects' => TestProject::orderBy('name')->get(),
            'modules' => TestCase::query()->whereNotNull('module')->distinct()->orderBy('module')->pluck('module'),
            'findingStats' => $this->findingStats(),
            'testerWorkload' => $this->testerWorkload(),
            'activeCycles' => $this->activeCycles(),
        ]);
    }

    /**
     * Statistik utama dashboard (di-cache).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function computeStats(array $filters): array
    {
        $query = TestCase::query()->filter($filters);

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
     * @return array<string, mixed>
     */
    private function findingStats(): array
    {
        $open = UatFinding::query()->open();

        return [
            'open' => (clone $open)->count(),
            'overdue' => (clone $open)->whereNotNull('due_date')->whereDate('due_date', '<', now())->count(),
            'by_severity' => UatFinding::query()->open()
                ->select('severity', DB::raw('count(*) as total'))
                ->groupBy('severity')
                ->pluck('total', 'severity'),
            'oldest' => (clone $open)->orderBy('created_at')->first(),
        ];
    }

    /**
     * Beban kerja per tester.
     */
    private function testerWorkload(): Collection
    {
        return TestCase::query()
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
     * Progres ronde UAT yang sedang aktif.
     */
    private function activeCycles(): Collection
    {
        return UatCycle::query()
            ->where('status', 'aktif')
            ->withCount('testCases')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(function (UatCycle $cycle) {
                $counts = TestCase::query()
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
