<?php

namespace Database\Seeders;

use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Buat akun demo dengan password acak (atau dari env). Password default
     * lama "password" tidak dipakai lagi. Password yang baru dibuat atau
     * dirotasi wajib diganti saat login pertama.
     */
    private function seedUser(string $email, string $name, string $role, string $configuredPassword): User
    {
        $user = User::query()->where('email', $email)->first();
        $temporary = $configuredPassword !== '' ? $configuredPassword : Str::password(24, symbols: false);

        if (! $user) {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => $temporary,
                'role' => $role,
                'is_active' => true,
                'must_change_password' => true,
            ]);

            $this->command?->warn($configuredPassword !== ''
                ? 'Akun demo dibuat: '.$email.' (password dari env).'
                : 'Akun demo dibuat: '.$email.' — password sementara: '.$temporary);

            return $user;
        }

        // Rotasi akun lama yang masih memakai password bawaan "password".
        if (Hash::check('password', (string) $user->password)) {
            $user->update([
                'password' => $temporary,
                'must_change_password' => true,
            ]);

            $this->command?->warn($configuredPassword !== ''
                ? 'Password lemah dirotasi untuk '.$email.' (password dari env).'
                : 'Password lemah dirotasi untuk '.$email.' — password sementara: '.$temporary);
        }

        return $user;
    }

    public function run(): void
    {
        $admin = $this->seedUser(
            'admin@testcase.test',
            'Administrator QA',
            User::ROLE_ADMIN,
            (string) env('DEMO_ADMIN_PASSWORD', '')
        );

        $this->seedUser(
            'tester@testcase.test',
            'Tester UAT',
            User::ROLE_TESTER,
            (string) env('DEMO_TESTER_PASSWORD', '')
        );

        $project = TestProject::updateOrCreate(
            ['name' => 'AI Regulation Search (Priventry LM v1.16.1)'],
            [
                'application_name' => 'AI Regulation Search (Priventry LM v1.16.1)',
                'work_order' => 'ITWO-2026-12-011',
                'brd_reference' => 'PRV-KAI-ARS-BRD-01 (Jira RGH-5) & Formulir UAT-BAP',
                'environment' => 'Environment QA PT KAI (OKD)',
                'description' => 'Dokumen test case & ringkasan eksekusi UAT untuk PT Kereta Api Indonesia (Persero).',
            ]
        );

        if ($project->testCases()->exists()) {
            return;
        }

        $rows = require database_path('seeders/data/test_cases.php');
        $testers = ['Giri Purnama', 'Gaffy Abdul Gofur', 'Tester Unit IT KAI', 'Tester Unit BPO KAI'];
        $today = Carbon::today();

        foreach ($rows as $index => $row) {
            $originalResult = trim((string) ($row['result'] ?? ''));
            $isOriginalFailure = strcasecmp($originalResult, TestCase::RESULT_FAILED) === 0;

            // Sebar tanggal uji ke 14 hari terakhir agar dashboard & export periode
            // memiliki data demo yang bisa difilter.
            $testDate = $today->copy()->subDays($index % 14);

            if ($isOriginalFailure) {
                $result = TestCase::RESULT_FAILED;
            } else {
                $result = match ($index % 10) {
                    0, 1, 2, 3, 4, 5 => TestCase::RESULT_PASSED,
                    6 => TestCase::RESULT_FAILED,
                    7 => TestCase::RESULT_BLOCKED,
                    default => TestCase::RESULT_NOT_RUN,
                };
            }

            $actual = $isOriginalFailure
                ? $row['actual_result']
                : match ($result) {
                    TestCase::RESULT_PASSED => 'Hasil sesuai dengan expected result.',
                    TestCase::RESULT_FAILED => 'Hasil belum sesuai expected result, perlu perbaikan.',
                    TestCase::RESULT_BLOCKED => 'Pengujian terblokir karena data uji belum tersedia.',
                    default => null,
                };

            TestCase::create([
                'test_project_id' => $project->id,
                'no' => $row['no'] ?? $index + 1,
                'module' => $row['module'],
                'feature_code' => $row['feature_code'],
                'function_name' => $row['function_name'],
                'test_id' => $row['test_id'],
                'reference' => $row['reference'],
                'type' => $row['type'] ?: 'Positif',
                'script_test' => $row['script_test'],
                'procedure_test' => $row['procedure_test'],
                'expected_result' => $row['expected_result'],
                'result' => $result,
                'actual_result' => $actual,
                'tester_name' => $result === TestCase::RESULT_NOT_RUN
                    ? null
                    : $testers[$index % count($testers)],
                'test_date' => $testDate->toDateString(),
                'evidence' => $row['evidence'],
                'created_by' => $admin->id,
                'updated_by' => $admin->id,
            ]);
        }
    }
}
