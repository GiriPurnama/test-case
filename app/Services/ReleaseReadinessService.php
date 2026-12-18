<?php

namespace App\Services;

use App\Models\Release;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\UatFinding;

/**
 * Skor kesiapan rilis 0-100 dari hasil uji, cakupan requirement,
 * temuan terbuka, dan progres rencana uji.
 */
class ReleaseReadinessService
{
    /**
     * @return array<string, mixed>
     */
    public function evaluate(Release $release): array
    {
        $projectId = $release->test_project_id;

        $cases = TestCase::query()->where('test_project_id', $projectId)->get(['id', 'result']);
        $totalCases = $cases->count();
        $passed = $cases->where('result', TestCase::RESULT_PASSED)->count();
        $failed = $cases->where('result', TestCase::RESULT_FAILED)->count();
        $blocked = $cases->where('result', TestCase::RESULT_BLOCKED)->count();
        $notRun = $cases->where('result', TestCase::RESULT_NOT_RUN)->count();

        $resultScore = $totalCases > 0 ? 40 * ($passed / $totalCases) : 0.0;

        $totalRequirements = Requirement::query()->where('test_project_id', $projectId)->count();
        $coveredRequirements = Requirement::query()
            ->where('test_project_id', $projectId)
            ->has('testCases')
            ->count();
        $coveragePercent = $totalRequirements > 0 ? round($coveredRequirements / $totalRequirements * 100, 1) : 0.0;
        $coverageScore = 20 * ($coveragePercent / 100);

        $openFindings = UatFinding::query()
            ->whereIn('status', UatFinding::OPEN_STATUSES)
            ->where(function ($query) use ($projectId) {
                $query->where('test_project_id', $projectId)
                    ->orWhereHas('testCase', fn ($case) => $case->where('test_project_id', $projectId));
            })
            ->get(['id', 'severity']);

        $severityCounts = [
            'kritis' => $openFindings->where('severity', 'kritis')->count(),
            'tinggi' => $openFindings->where('severity', 'tinggi')->count(),
            'sedang' => $openFindings->where('severity', 'sedang')->count(),
            'rendah' => $openFindings->where('severity', 'rendah')->count(),
        ];
        $penalty = $severityCounts['kritis'] * 15
            + $severityCounts['tinggi'] * 8
            + $severityCounts['sedang'] * 3
            + $severityCounts['rendah'] * 1;
        $penalty = min(25, $penalty);
        $findingScore = 25 - $penalty;

        $plan = $release->testPlan()->with('testCases:id,result')->first();
        $planCases = $plan?->testCases ?? collect();
        $planTotal = $planCases->count();
        $planPassed = $planCases->where('result', TestCase::RESULT_PASSED)->count();
        $planPercent = $planTotal > 0 ? round($planPassed / $planTotal * 100, 1) : 0.0;
        $planScore = 15 * ($planPercent / 100);

        $score = round($resultScore + $coverageScore + $findingScore + $planScore, 1);

        $level = match (true) {
            $score >= 85 => 'Siap',
            $score >= 60 => 'Hati-hati',
            default => 'Belum Siap',
        };

        $suggestions = [];
        if ($totalCases === 0) {
            $suggestions[] = 'Belum ada test case di proyek ini. Tambahkan test case terlebih dahulu.';
        }
        if ($severityCounts['kritis'] > 0 || $severityCounts['tinggi'] > 0) {
            $suggestions[] = 'Selesaikan temuan kritis/tinggi terbuka: '
                .($severityCounts['kritis'] + $severityCounts['tinggi']).' temuan.';
        }
        if ($failed > 0) {
            $suggestions[] = 'Perbaiki '.$failed.' test case berstatus Failed.';
        }
        if ($blocked > 0) {
            $suggestions[] = 'Selesaikan penghambat untuk '.$blocked.' test case berstatus Blocked.';
        }
        if ($totalRequirements > 0 && $coveragePercent < 100) {
            $suggestions[] = 'Lengkapi cakupan requirement (saat ini '.number_format($coveragePercent, 1).'%).';
        }
        if (! $plan || $planTotal === 0) {
            $suggestions[] = 'Buat Rencana Uji rilis agar target pengujian terukur.';
        }
        if ($totalCases > 0 && $passed / $totalCases < 0.8) {
            $suggestions[] = 'Tingkatkan persentase test case Passed hingga minimal 80%.';
        }
        if ($suggestions === []) {
            $suggestions[] = 'Tidak ada tindakan wajib. Rilis siap ditinjau.';
        }

        return [
            'score' => $score,
            'level' => $level,
            'components' => [
                [
                    'label' => 'Hasil Uji',
                    'earned' => round($resultScore, 1),
                    'max' => 40,
                    'detail' => $passed.' dari '.$totalCases.' test case Passed',
                ],
                [
                    'label' => 'Cakupan Requirement',
                    'earned' => round($coverageScore, 1),
                    'max' => 20,
                    'detail' => $coveredRequirements.' dari '.$totalRequirements.' requirement tercover ('.number_format($coveragePercent, 1).'%)',
                ],
                [
                    'label' => 'Temuan Terbuka',
                    'earned' => $findingScore,
                    'max' => 25,
                    'detail' => $openFindings->count().' temuan terbuka (kritis '.$severityCounts['kritis'].', tinggi '.$severityCounts['tinggi'].')',
                ],
                [
                    'label' => 'Progres Rencana Uji',
                    'earned' => round($planScore, 1),
                    'max' => 15,
                    'detail' => $plan && $planTotal > 0
                        ? $planPassed.' dari '.$planTotal.' target lulus ('.number_format($planPercent, 1).'%)'
                        : 'Belum ada target rencana uji',
                ],
            ],
            'counts' => [
                'total_cases' => $totalCases,
                'passed' => $passed,
                'failed' => $failed,
                'blocked' => $blocked,
                'not_run' => $notRun,
                'open_findings' => $openFindings->count(),
                'severity' => $severityCounts,
                'requirements_total' => $totalRequirements,
                'requirements_covered' => $coveredRequirements,
                'plan_total' => $planTotal,
                'plan_passed' => $planPassed,
            ],
            'suggestions' => $suggestions,
        ];
    }
}
