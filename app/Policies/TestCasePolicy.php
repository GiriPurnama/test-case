<?php

namespace App\Policies;

use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\User;

/**
 * Aturan akses test case.
 *
 * Admin bebas, developer hanya dapat membaca (bukan mengubah). Tester atau
 * approver hanya dapat mengubah test case pada proyek yang terlihat olehnya
 * dan peran pivot proyeknya bukan "viewer".
 */
class TestCasePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, TestCase $testCase): bool
    {
        return $this->visible($user, $testCase);
    }

    public function create(User $user): bool
    {
        return ! $user->isDeveloper();
    }

    public function update(User $user, TestCase $testCase): bool
    {
        return $this->canManage($user, $testCase);
    }

    public function delete(User $user, TestCase $testCase): bool
    {
        return $this->canManage($user, $testCase);
    }

    /**
     * Aksi massal hanya untuk pengguna yang boleh mengubah test case.
     */
    public function bulk(User $user): bool
    {
        return ! $user->isDeveloper();
    }

    private function canManage(User $user, TestCase $testCase): bool
    {
        if ($user->isDeveloper()) {
            return false;
        }

        if (! $this->visible($user, $testCase)) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        $project = $testCase->project;

        if (! $project) {
            return true;
        }

        $role = $user->projectRole($project->id);

        if ($role === null) {
            return true;
        }

        return in_array($role, ['admin', 'tester', 'approver'], true);
    }

    /**
     * Test case terlihat bila proyeknya terlihat (atau tanpa proyek).
     */
    private function visible(User $user, TestCase $testCase): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $project = $testCase->project;

        if (! $project) {
            return true;
        }

        return $project->isVisibleTo($user);
    }
}
