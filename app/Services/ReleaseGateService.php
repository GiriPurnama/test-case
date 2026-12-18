<?php

namespace App\Services;

use App\Models\Release;
use App\Models\TestCase;
use App\Models\UatFinding;

class ReleaseGateService
{
    /**
     * Evaluasi kesiapan rilis: temuan tinggi/kritis terbuka dan test case gagal.
     *
     * @return array{blocking_findings: int, open_findings: int, failed_cases: int, total_cases: int, ready: bool, blockers: array<int, string>}
     */
    public function evaluate(Release $release): array
    {
        $projectId = (int) $release->test_project_id;

        $findings = UatFinding::query()->where(function ($query) use ($projectId) {
            $query->where('test_project_id', $projectId)
                ->orWhereHas('testCase', fn ($case) => $case->where('test_project_id', $projectId));
        });

        $openFindings = (clone $findings)->whereIn('status', UatFinding::OPEN_STATUSES)->count();
        $blockingFindings = (clone $findings)
            ->whereIn('status', UatFinding::OPEN_STATUSES)
            ->whereIn('severity', ['tinggi', 'kritis'])
            ->count();

        $failedCases = TestCase::query()
            ->where('test_project_id', $projectId)
            ->where('result', TestCase::RESULT_FAILED)
            ->count();

        $totalCases = TestCase::query()->where('test_project_id', $projectId)->count();

        $unapprovedCases = TestCase::query()
            ->where('test_project_id', $projectId)
            ->where('approval_status', '!=', TestCase::APPROVAL_APPROVED)
            ->count();

        $blockers = [];

        if ($blockingFindings > 0) {
            $blockers[] = "{$blockingFindings} temuan tinggi/kritis masih terbuka.";
        }

        if ($failedCases > 0) {
            $blockers[] = "{$failedCases} test case masih berstatus Failed.";
        }

        if ($unapprovedCases > 0) {
            $blockers[] = "{$unapprovedCases} test case belum disetujui (Approved).";
        }

        return [
            'blocking_findings' => $blockingFindings,
            'open_findings' => $openFindings,
            'failed_cases' => $failedCases,
            'unapproved_cases' => $unapprovedCases,
            'total_cases' => $totalCases,
            'ready' => $blockers === [],
            'blockers' => $blockers,
        ];
    }
}
