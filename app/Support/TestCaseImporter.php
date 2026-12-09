<?php

namespace App\Support;

use App\Models\TestCase;
use App\Models\TestCaseAudit;
use Illuminate\Support\Facades\DB;

class TestCaseImporter
{
    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{created: int, updated: int}
     */
    public function import(array $rows, int $projectId, string $defaultDate, string $mode, int $userId): array
    {
        $created = 0;
        $updated = 0;
        $nextNo = (int) TestCase::max('no') + 1;

        DB::transaction(function () use ($rows, $projectId, $defaultDate, $mode, $userId, &$nextNo, &$created, &$updated) {
            foreach ($rows as $row) {
                $row['test_project_id'] = $projectId;
                $row['updated_by'] = $userId;

                $existing = $mode === 'update' && ! empty($row['test_id'])
                    ? TestCase::query()
                        ->where('test_project_id', $projectId)
                        ->where('test_id', $row['test_id'])
                        ->first()
                    : null;

                if ($existing) {
                    $changes = array_filter($row, fn ($value) => $value !== null && $value !== '');
                    unset($changes['no']);

                    $diff = TestCaseAuditLogger::diff($existing, $changes);
                    $existing->update($changes);

                    if ($diff !== []) {
                        TestCaseAuditLogger::log($existing, TestCaseAudit::ACTION_UPDATED, $diff);
                    }

                    $updated++;

                    continue;
                }

                $row['no'] = $row['no'] ?? $nextNo++;
                $row['test_date'] = $row['test_date'] ?? $defaultDate;
                $row['created_by'] = $userId;

                $testCase = TestCase::create($row);
                TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_CREATED);
                $created++;
            }
        });

        return ['created' => $created, 'updated' => $updated];
    }
}
