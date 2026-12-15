<?php

namespace App\Policies;

use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\User;

/**
 * Aturan akses test case.
 *
 * Admin bebas, developer hanya dapat membaca (bukan mengubah), sedangkan
 * tester/admin hanya dapat menyentuh test case pada proyek yang terlihatnya.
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
        return ! $user->isDeveloper() && $this->visible($user, $testCase);
    }

    public function delete(User $user, TestCase $testCase): bool
    {
        return ! $user->isDeveloper() && $this->visible($user, $testCase);
    }

    /**
     * Aksi massal hanya untuk pengguna yang boleh mengubah test case.
     */
    public function bulk(User $user): bool
    {
        return ! $user->isDeveloper();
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
