<?php

namespace App\Services;

use App\Models\TestProject;
use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Support\Collection;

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
        return $finding->project ?: $finding->testCase?->project;
    }

    /**
     * Daftar kandidat PIC berdasarkan proyek temuan.
     *
     * @return Collection<int, User>
     */
    public function candidates(?TestProject $project): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->when($project, function ($query) use ($project) {
                $query->where(function ($inner) use ($project) {
                    $inner->whereIn('id', $project->members()->pluck('users.id'))
                        ->orWhere('role', User::ROLE_ADMIN);
                });
            })
            ->orderBy('name')
            ->get();
    }
}
