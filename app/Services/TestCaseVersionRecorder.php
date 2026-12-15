<?php

namespace App\Services;

use App\Models\TestCase;
use App\Models\TestCaseVersion;
use App\Models\User;

class TestCaseVersionRecorder
{
    /**
     * Simpan snapshot versi baru bila isi test case berubah.
     */
    public function recordIfChanged(TestCase $testCase, ?User $user = null): ?TestCaseVersion
    {
        $testCase->loadMissing('steps');
        $snapshot = $testCase->snapshot();
        $last = $testCase->versions()->first();

        if ($last && $last->snapshot == $snapshot) {
            return null;
        }

        $version = (int) ($last->version ?? 0) + 1;

        $record = $testCase->versions()->create([
            'version' => $version,
            'snapshot' => $snapshot,
            'created_by' => $user?->id,
        ]);

        $testCase->forceFill(['version' => $version])->saveQuietly();

        return $record;
    }

    /**
     * Selalu buat snapshot versi baru (tanpa cek perubahan).
     */
    public function forceVersion(TestCase $testCase, ?User $user = null): TestCaseVersion
    {
        $testCase->loadMissing('steps');
        $snapshot = $testCase->snapshot();
        $version = (int) ($testCase->versions()->max('version') ?? 0) + 1;

        $record = $testCase->versions()->create([
            'version' => $version,
            'snapshot' => $snapshot,
            'created_by' => $user?->id,
        ]);

        $testCase->forceFill(['version' => $version])->saveQuietly();

        return $record;
    }
}
