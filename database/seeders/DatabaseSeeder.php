<?php

namespace Database\Seeders;

use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::updateOrCreate(
            ['email' => 'admin@testcase.test'],
            [
                'name' => 'Administrator QA',
                'password' => 'password',
                'role' => User::ROLE_ADMIN,
                'must_change_password' => false,
            ]
        );

        User::updateOrCreate(
            ['email' => 'tester@testcase.test'],
            [
                'name' => 'Tester UAT',
                'password' => 'password',
                'role' => User::ROLE_TESTER,
                'must_change_password' => false,
            ]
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
