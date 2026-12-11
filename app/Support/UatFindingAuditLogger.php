<?php

namespace App\Support;

use App\Models\UatFinding;
use App\Models\UatFindingAudit;
use App\Models\User;
use Illuminate\Support\Carbon;

class UatFindingAuditLogger
{
    /**
     * Catat perubahan temuan. Hanya field yang berubah yang disimpan.
     *
     * @param  array<string, mixed>  $data
     */
    public static function log(UatFinding $finding, string $action, ?array $changes = null, ?User $user = null): void
    {
        UatFindingAudit::create([
            'uat_finding_id' => $finding->id,
            'user_id' => $user?->id ?? auth()->id(),
            'action' => $action,
            'changes' => $changes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, array{old: string, new: string}>
     */
    public static function diff(UatFinding $finding, array $data): array
    {
        $changes = [];
        $labels = [
            'assignee_id' => 'PIC',
            'test_case_id' => 'Test Case',
            'test_project_id' => 'Proyek',
            'custom_fields' => 'Field Kustom',
        ];

        foreach ($data as $field => $newValue) {
            if (in_array($field, ['updated_at', 'created_at'], true)) {
                continue;
            }

            $oldValue = $finding->getAttribute($field);

            if ($oldValue instanceof Carbon) {
                $oldValue = $oldValue->format('Y-m-d H:i');
            }

            if ($newValue instanceof Carbon) {
                $newValue = $newValue->format('Y-m-d H:i');
            }

            if (is_array($oldValue)) {
                $oldValue = json_encode($oldValue, JSON_UNESCAPED_UNICODE);
            }

            if (is_array($newValue)) {
                $newValue = json_encode($newValue, JSON_UNESCAPED_UNICODE);
            }

            if ((string) $oldValue === (string) $newValue) {
                continue;
            }

            if (in_array($field, ['assignee_id'], true)) {
                $oldValue = $oldValue ? (User::find($oldValue)?->name ?? '#'.$oldValue) : '—';
                $newValue = $newValue ? (User::find($newValue)?->name ?? '#'.$newValue) : '—';
            }

            $changes[$labels[$field] ?? $field] = [
                'old' => $oldValue === null || $oldValue === '' ? '—' : (string) $oldValue,
                'new' => $newValue === null || $newValue === '' ? '—' : (string) $newValue,
            ];
        }

        return $changes;
    }
}
