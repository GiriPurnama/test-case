<?php

namespace App\Services;

use App\Models\TestCase;
use App\Models\TestCaseRun;
use App\Models\User;

class TestCaseRunRecorder
{
    /**
     * Catat riwayat eksekusi (run) untuk sebuah test case.
     *
     * @param  array<string, mixed>  $data
     */
    public function record(TestCase $testCase, array $data, ?User $user = null): TestCaseRun
    {
        $attempt = (int) $testCase->runs()->max('attempt') + 1;

        return $testCase->runs()->create([
            'attempt' => $attempt,
            'result' => $data['result'] ?? $testCase->result,
            'test_date' => $data['test_date'] ?? $testCase->test_date,
            'tester_name' => $data['tester_name'] ?? $testCase->tester_name,
            'tester_id' => $data['tester_id'] ?? $testCase->tester_id,
            'build_version' => $data['build_version'] ?? $testCase->build_version,
            'environment' => $data['environment'] ?? $testCase->environment,
            'actual_result' => $data['actual_result'] ?? $testCase->actual_result,
            'notes' => $data['notes'] ?? null,
            'created_by' => $user?->id,
        ]);
    }

    /**
     * Catat run berdasarkan perubahan status test case.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordIfChanged(TestCase $testCase, array $data, ?User $user = null): ?TestCaseRun
    {
        $changed = false;

        if (array_key_exists('result', $data) && $data['result'] !== null && $data['result'] !== $testCase->result) {
            $changed = true;
        }

        if (array_key_exists('test_date', $data)) {
            $new = $data['test_date'] ?: null;
            $current = $testCase->test_date?->toDateString();

            if ($new !== $current) {
                $changed = true;
            }
        }

        if (array_key_exists('actual_result', $data)) {
            $new = $data['actual_result'] ?: null;

            if ($new !== $testCase->actual_result) {
                $changed = true;
            }
        }

        foreach (['build_version', 'environment'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null && $data[$field] !== $testCase->{$field}) {
                $changed = true;
            }
        }

        if (! $changed) {
            return null;
        }

        return $this->record($testCase, $data, $user);
    }
}
