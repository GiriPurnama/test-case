<?php

namespace App\Services;

use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestCaseAutomationRun;
use App\Models\UatFinding;

class QualityMetricsService
{
    /**
     * Ringkasan metrik kualitas UAT.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $caseTotal = TestCase::query()->count();
        $passed = TestCase::query()->where('result', TestCase::RESULT_PASSED)->count();
        $failed = TestCase::query()->where('result', TestCase::RESULT_FAILED)->count();
        $blocked = TestCase::query()->where('result', TestCase::RESULT_BLOCKED)->count();
        $notRun = TestCase::query()->where('result', TestCase::RESULT_NOT_RUN)->count();
        $executed = $passed + $failed + $blocked;

        $reqTotal = Requirement::query()->count();
        $linked = Requirement::query()->has('testCases')->count();
        $executedReq = Requirement::query()
            ->whereHas('testCases', fn ($q) => $q->where('result', '!=', TestCase::RESULT_NOT_RUN))
            ->count();
        $passedReq = Requirement::query()
            ->has('testCases')
            ->whereDoesntHave('testCases', fn ($q) => $q->where('result', '!=', TestCase::RESULT_PASSED))
            ->count();

        $findingTotal = UatFinding::query()->count();
        $open = UatFinding::query()->whereIn('status', UatFinding::OPEN_STATUSES)->count();
        $reopened = UatFinding::query()->where('reopen_count', '>', 0)->count();
        $slaBreached = UatFinding::query()
            ->whereIn('status', UatFinding::OPEN_STATUSES)
            ->whereNotNull('sla_due_date')
            ->whereDate('sla_due_date', '<', now()->toDateString())
            ->count();

        $aging = UatFinding::query()
            ->whereIn('status', UatFinding::OPEN_STATUSES)
            ->whereNotNull('created_at')
            ->pluck('created_at')
            ->avg(fn ($date) => max(0, (int) $date->diffInDays(now())));

        $autoTotal = TestCaseAutomationRun::query()->count();
        $autoPassed = TestCaseAutomationRun::query()->where('status', 'passed')->count();

        $builds = TestCase::query()
            ->selectRaw("coalesce(nullif(build_version, ''), '-') as build, count(*) as total")
            ->selectRaw('sum(case when result = ? then 1 else 0 end) as passed', [TestCase::RESULT_PASSED])
            ->selectRaw('sum(case when result = ? then 1 else 0 end) as failed', [TestCase::RESULT_FAILED])
            ->groupBy('build')
            ->orderByDesc('total')
            ->limit(20)
            ->get();

        $testers = TestCase::query()
            ->selectRaw("coalesce(nullif(tester_name, ''), 'Belum ditugaskan') as tester, count(*) as total")
            ->selectRaw('sum(case when result = ? then 1 else 0 end) as passed', [TestCase::RESULT_PASSED])
            ->selectRaw('sum(case when result = ? then 1 else 0 end) as failed', [TestCase::RESULT_FAILED])
            ->selectRaw('sum(case when result = ? then 1 else 0 end) as not_run', [TestCase::RESULT_NOT_RUN])
            ->groupBy('tester')
            ->orderByDesc('total')
            ->limit(20)
            ->get();

        return [
            'cases' => [
                'total' => $caseTotal,
                'passed' => $passed,
                'failed' => $failed,
                'blocked' => $blocked,
                'not_run' => $notRun,
                'executed' => $executed,
                'pass_rate' => $executed > 0 ? round($passed / $executed * 100, 1) : 0.0,
                'execution_rate' => $caseTotal > 0 ? round($executed / $caseTotal * 100, 1) : 0.0,
            ],
            'coverage' => [
                'total' => $reqTotal,
                'linked' => $linked,
                'executed' => $executedReq,
                'passed' => $passedReq,
                'percent_linked' => $reqTotal > 0 ? round($linked / $reqTotal * 100, 1) : 0.0,
                'percent_executed' => $reqTotal > 0 ? round($executedReq / $reqTotal * 100, 1) : 0.0,
                'percent_passed' => $reqTotal > 0 ? round($passedReq / $reqTotal * 100, 1) : 0.0,
            ],
            'findings' => [
                'total' => $findingTotal,
                'open' => $open,
                'reopened' => $reopened,
                'reopen_rate' => $findingTotal > 0 ? round($reopened / $findingTotal * 100, 1) : 0.0,
                'density' => $caseTotal > 0 ? round($findingTotal / $caseTotal, 2) : 0.0,
                'sla_breached' => $slaBreached,
                'avg_aging_days' => round((float) ($aging ?? 0), 1),
            ],
            'automation' => [
                'total' => $autoTotal,
                'passed' => $autoPassed,
                'failed' => $autoTotal - $autoPassed,
                'pass_rate' => $autoTotal > 0 ? round($autoPassed / $autoTotal * 100, 1) : 0.0,
            ],
            'builds' => $builds,
            'testers' => $testers,
        ];
    }
}
