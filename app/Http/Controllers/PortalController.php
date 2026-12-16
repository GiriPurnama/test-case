<?php

namespace App\Http\Controllers;

use App\Models\TestCase;
use App\Models\UatCycle;
use App\Models\UatFinding;
use App\Services\QualityMetricsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PortalController extends Controller
{
    public function index(Request $request, QualityMetricsService $metrics): View
    {
        $user = $request->user();

        abort_unless(
            $user->isAdmin() || $user->isStakeholder(),
            403,
            'Portal Business Owner hanya dapat diakses oleh Business Owner atau admin.'
        );

        $cycles = UatCycle::query()
            ->withCount('testCases')
            ->when(! $user->isAdmin() && ! $user->isStakeholder(), function ($query) use ($user) {
                $query->whereHas('testCases', fn ($case) => $case->visibleTo($user));
            })
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $cycleIds = $cycles->pluck('id')->all();

        $countsByCycle = DB::table('cycle_test_case')
            ->join('test_cases', 'test_cases.id', '=', 'cycle_test_case.test_case_id')
            ->whereIn('cycle_test_case.uat_cycle_id', $cycleIds)
            ->selectRaw('cycle_test_case.uat_cycle_id as cycle_id, count(*) as total')
            ->selectRaw('sum(case when test_cases.result = ? then 1 else 0 end) as passed', [TestCase::RESULT_PASSED])
            ->selectRaw('sum(case when test_cases.result = ? then 1 else 0 end) as failed', [TestCase::RESULT_FAILED])
            ->groupBy('cycle_test_case.uat_cycle_id')
            ->get()
            ->keyBy('cycle_id');

        $openFindingsByCycle = UatFinding::query()
            ->whereIn('uat_cycle_id', $cycleIds)
            ->whereIn('status', UatFinding::OPEN_STATUSES)
            ->selectRaw('uat_cycle_id, count(*) as total')
            ->groupBy('uat_cycle_id')
            ->pluck('total', 'uat_cycle_id');

        foreach ($cycles as $cycle) {
            $counts = $countsByCycle->get($cycle->id);
            $total = (int) ($counts->total ?? 0);
            $passed = (int) ($counts->passed ?? 0);
            $failed = (int) ($counts->failed ?? 0);
            $openFindings = (int) ($openFindingsByCycle[$cycle->id] ?? 0);

            $cycle->passed = $passed;
            $cycle->failed_count = $failed;

            $blockers = [];
            if ($openFindings > 0) {
                $blockers[] = $openFindings.' temuan masih terbuka';
            }
            if ($total - $passed > 0) {
                $blockers[] = ($total - $passed).' test case belum lulus';
            }

            $cycle->gate = [
                'blockers' => $blockers,
                'open_findings' => $openFindings,
                'unfinished_cases' => $total - $passed,
                'can_close' => $blockers === [],
            ];
        }

        return view('reports.portal', [
            'metrics' => $metrics->summary($user),
            'cycles' => $cycles,
            'openFindings' => UatFinding::query()
                ->visibleTo($user)
                ->whereIn('status', UatFinding::OPEN_STATUSES)
                ->latest()
                ->limit(10)
                ->get(),
        ]);
    }
}
