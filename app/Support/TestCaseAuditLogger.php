<?php

namespace App\Support;

use App\Models\TestCase;
use App\Models\TestCaseAudit;
use App\Models\User;
use Illuminate\Support\Carbon;

class TestCaseAuditLogger
{
    /**
     * Field yang dicatat pada riwayat perubahan.
     *
     * @var array<int, string>
     */
    public const TRACKED_FIELDS = [
        'no',
        'test_project_id',
        'module',
        'feature_code',
        'function_name',
        'test_id',
        'reference',
        'type',
        'script_test',
        'procedure_test',
        'expected_result',
        'result',
        'actual_result',
        'tester_name',
        'test_date',
        'evidence',
        'evidence_original_name',
    ];

    /**
     * Bandingkan data baru dengan kondisi test case saat ini.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public static function diff(TestCase $testCase, array $data): array
    {
        $changes = [];

        foreach (self::TRACKED_FIELDS as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $old = self::normalize($field, $testCase->{$field});
            $new = self::normalize($field, $data[$field]);

            if ($old !== $new) {
                $changes[$field] = ['old' => $old, 'new' => $new];
            }
        }

        return $changes;
    }

    /**
     * @param  array<string, array{old: mixed, new: mixed}>  $changes
     */
    /**
     * @param  array<string, mixed>|null  $changes
     */
    public static function log(TestCase $testCase, string $action, ?array $changes = [], ?User $user = null): void
    {
        $testCase->audits()->create([
            'user_id' => $user?->id ?? auth()->id(),
            'action' => $action,
            'changes' => $changes ?: null,
        ]);
    }

    public static function fieldLabel(string $field): string
    {
        return match ($field) {
            'no' => 'No',
            'test_project_id' => 'Dokumen / Proyek',
            'module' => 'Modul',
            'feature_code' => 'Kode Fitur',
            'function_name' => 'Fungsi / Sub-Modul',
            'test_id' => 'Test ID',
            'reference' => 'Ref. BRD / UAT',
            'type' => 'Jenis Test',
            'script_test' => 'Script Test',
            'procedure_test' => 'Procedure Test',
            'expected_result' => 'Expected Result',
            'result' => 'Test Result',
            'actual_result' => 'Test Explain',
            'tester_name' => 'Nama Tester',
            'test_date' => 'Tanggal Uji',
            'evidence' => 'Evidence / Lampiran',
            'evidence_original_name' => 'File Evidence',
            'evidence_files' => 'File Evidence',
            default => ucfirst(str_replace('_', ' ', $field)),
        };
    }

    private static function normalize(string $field, mixed $value): mixed
    {
        if ($field === 'test_date') {
            if (! $value) {
                return null;
            }

            try {
                return Carbon::parse($value)->toDateString();
            } catch (\Throwable) {
                return (string) $value;
            }
        }

        if ($value === '' || $value === null) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return (string) $value;
    }
}
