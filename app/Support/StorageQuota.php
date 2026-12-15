<?php

namespace App\Support;

use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\UatFinding;

/**
 * Kuota penyimpanan per proyek (evidence test case + lampiran temuan).
 */
class StorageQuota
{
    /**
     * Kuota proyek dalam megabyte (0 = tanpa batas).
     */
    public static function projectQuotaMb(): int
    {
        return (int) config('uat.project_storage_quota_mb', 0);
    }

    /**
     * Pemakaian penyimpanan proyek dalam megabyte.
     */
    public static function projectUsageMb(?TestProject $project): float
    {
        if (! $project) {
            return 0.0;
        }

        $evidence = (int) TestCase::query()
            ->where('test_project_id', $project->id)
            ->withTrashed()
            ->join('test_case_evidences', 'test_case_evidences.test_case_id', '=', 'test_cases.id')
            ->sum('test_case_evidences.size');

        $attachments = (int) UatFinding::query()
            ->where('test_project_id', $project->id)
            ->withTrashed()
            ->join('uat_finding_attachments', 'uat_finding_attachments.uat_finding_id', '=', 'uat_findings.id')
            ->sum('uat_finding_attachments.size');

        return round(($evidence + $attachments) / 1024 / 1024, 2);
    }

    /**
     * Apakah ukuran tambahan membuat kuota proyek terlampaui.
     */
    public static function exceedsProjectQuota(?TestProject $project, int $incomingBytes): bool
    {
        $quotaMb = self::projectQuotaMb();

        if ($quotaMb <= 0 || ! $project) {
            return false;
        }

        $usedBytes = (int) (self::projectUsageMb($project) * 1024 * 1024);

        return $usedBytes + $incomingBytes > $quotaMb * 1024 * 1024;
    }
}
