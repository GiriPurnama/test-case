<?php

namespace App\Http\Controllers;

use App\Models\TestCase;
use App\Models\TestProject;
use App\Support\TestCaseFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = TestCaseFilters::fromRequest($request, defaultRange: true);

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

        $stats = [
            'total' => $total,
            'passed' => $passed,
            'failed' => $failed,
            'blocked' => $blocked,
            'not_run' => $notRun,
            'executed' => $executed,
            'pass_rate' => $executed > 0 ? round($passed / $executed * 100, 1) : 0,
        ];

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
        ]);
    }
}
