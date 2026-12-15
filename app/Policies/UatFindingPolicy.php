<?php

namespace App\Policies;

use App\Models\UatFinding;
use App\Models\User;

/**
 * Aturan akses temuan (issue).
 *
 * Developer hanya boleh melihat dan mengubah temuan yang ditugaskan
 * kepadanya; menutup temuan tetap reserved untuk tester/admin.
 */
class UatFindingPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, UatFinding $finding): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isDeveloper()) {
            return $finding->assignee_id === $user->id
                && $this->projectVisible($user, $finding);
        }

        return $this->projectVisible($user, $finding);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, UatFinding $finding): bool
    {
        if (! $this->view($user, $finding)) {
            return false;
        }

        if ($user->isDeveloper()) {
            return $finding->assignee_id === $user->id;
        }

        return true;
    }

    public function delete(User $user, UatFinding $finding): bool
    {
        if ($user->isDeveloper()) {
            return false;
        }

        return $this->view($user, $finding);
    }

    public function bulk(User $user): bool
    {
        return true;
    }

    private function projectVisible(User $user, UatFinding $finding): bool
    {
        $project = $finding->effectiveProject();

        return ! $project || $project->isVisibleTo($user);
    }
}
