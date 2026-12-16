<?php

namespace App\Services;

use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestCaseAutomationRun;
use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class QualityMetricsService
{
    /**
     * Ringkasan metrik kualitas UAT.
     *
     * Bila pengguna diberikan, data dibatasi pada proyek yang terlihat oleh
     * pengguna tersebut. Admin dan Business Owner melihat seluruh data; null
     * (mis. perintah terjadwal) berarti seluruh data.
     *
     * @return array<string, mixed>
     */
    public function summary(?User $user = null): array
    {
        $scoped = $user !== null && ! $user->isAdmin() && ! $user->isStakeholder();

        $cases = fn (): Builder => TestCase::query()
            ->when($scoped, fn (Builder $query) => $query->visibleTo($user));

        $requirements = fn (): Builder => Requirement::query()
            ->when($scoped, function (Builder $query) use ($user) {
                $query->where(function (Builder $inner) use ($user) {
                    $inner->whereNull('requirements.test_project_id')
                        ->orWhereHas('project', fn (Builder $project) => $project->visibleTo($user))
                        ->orWhereHas('testCases', fn (Builder $tc) => $tc->visibleTo($user));
                });
            });

        $findings = fn (): Builder => UatFinding::query()
            ->when($scoped, fn (Builder $query) => $query->visibleTo($user));

        $caseTotal = $cases()->count();
        $passed = $cases()->where('result', TestCase::RESULT_PASSED)->count();
        $failed = $cases()->where('result', TestCase::RESULT_FAILED)->count();
        $blocked = $cases()->where('result', TestCase::RESULT_BLOCKED)->count();
        $notRun = $cases()->where('result', TestCase::RESULT_NOT_RUN)->count();
        $executed = $passed + $failed + $blocked;

        $reqTotal = $requirements()->count();
        $linked = $requirements()->has('testCases')->count();
        $executedReq = $requirements()
            ->whereHas('testCases', fn ($q) => $q->where('result', '!=', TestCase::RESULT_NOT_RUN))
            ->count();
        $passedReq = $requirements()
            ->has('testCases')
            ->whereDoesntHave('testCases', fn ($q) => $q->where('result', '!=', TestCase::RESULT_PASSED))
            ->count();

        $findingTotal = $findings()->count();
        $open = $findings()->whereIn('status', UatFinding::OPEN_STATUSES)->count();
        $reopened = $findings()->where('reopen_count', '>', 0)->count();
        $slaBreached = $findings()
            ->whereIn('status', UatFinding::OPEN_STATUSES)
            ->whereNotNull('sla_due_date')
            ->whereDate('sla_due_date', '<', now()->toDateString())
            ->count();

        $aging = $findings()
            ->whereIn('status', UatFinding::OPEN_STATUSES)
            ->whereNotNull('created_at')
            ->pluck('created_at')
            ->avg(fn ($date) => max(0, (int) $date->diffInDays(now())));

        $autoQuery = fn (): Builder => TestCaseAutomationRun::query()
            ->when($scoped, fn (Builder $query) => $query->whereHas('testCase', fn (Builder $tc) => $tc->visibleTo($user)));

        $autoTotal = $autoQuery()->count();
        $autoPassed = $autoQuery()->where('status', 'passed')->count();

        $builds = $cases()
            ->selectRaw("coalesce(nullif(build_version, ''), '-') as build, count(*) as total")
            ->selectRaw('sum(case when result = ? then 1 else 0 end) as passed', [TestCase::RESULT_PASSED])
            ->selectRaw('sum(case when result = ? then 1 else 0 end) as failed', [TestCase::RESULT_FAILED])
            ->groupBy('build')
            ->orderByDesc('total')
            ->limit(20)
            ->get();

        $testers = $cases()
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
