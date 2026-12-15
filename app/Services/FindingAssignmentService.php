<?php

namespace App\Services;

use App\Models\TestProject;
use App\Models\UatFinding;
use App\Models\User;

/**
 * Aturan penugasan temuan (issue).
 *
 * Developer yang menerima temuan otomatis ditambahkan sebagai anggota
 * proyek terkait dengan peran "developer" agar akses dan penggunaan
 * Gantt proyek tetap konsisten.
 */
class FindingAssignmentService
{
    /**
     * Pastikan penugasan konsisten dengan keanggotaan proyek.
     */
    public function apply(UatFinding $finding, ?User $assignee): void
    {
        if (! $assignee) {
            return;
        }

        $project = $this->projectFor($finding);

        if (! $project || ! $assignee->isDeveloper()) {
            return;
        }

        if ($project->isMember($assignee)) {
            return;
        }

        $project->members()->syncWithoutDetaching([
            $assignee->id => ['role' => 'developer'],
        ]);
    }

    /**
     * Proyek tempat temuan berada.
     */
    public function projectFor(UatFinding $finding): ?TestProject
    {
        return $finding->effectiveProject();
    }
}
