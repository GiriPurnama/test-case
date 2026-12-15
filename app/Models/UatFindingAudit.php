<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UatFindingAudit extends Model
{
    public const ACTION_CREATED = 'created';

    public const ACTION_UPDATED = 'updated';

    public const ACTION_ATTACHMENT_ADDED = 'attachment_added';

    public const ACTION_ATTACHMENT_REMOVED = 'attachment_removed';

    public const ACTION_TRACKER_PUSHED = 'tracker_pushed';

    public const ACTION_DELETED = 'deleted';

    public const ACTION_REOPENED = 'reopened';

    public const ACTION_TRIAGED = 'triaged';

    public const ACTION_REJECTED = 'rejected';

    public const ACTION_COMMENTED = 'commented';

    protected $fillable = [
        'uat_finding_id',
        'user_id',
        'action',
        'changes',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
        ];
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(UatFinding::class, 'uat_finding_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return match ($this->action) {
            self::ACTION_CREATED => 'Temuan dibuat',
            self::ACTION_UPDATED => 'Temuan diperbarui',
            self::ACTION_ATTACHMENT_ADDED => 'Lampiran ditambahkan',
            self::ACTION_ATTACHMENT_REMOVED => 'Lampiran dihapus',
            self::ACTION_TRACKER_PUSHED => 'Dikirim ke issue tracker',
            self::ACTION_DELETED => 'Temuan dihapus',
            self::ACTION_REOPENED => 'Temuan dibuka kembali',
            self::ACTION_TRIAGED => 'Temuan ditriase',
            self::ACTION_REJECTED => 'Perbaikan ditolak',
            self::ACTION_COMMENTED => 'Komentar ditambahkan',
            default => ucfirst((string) $this->action),
        };
    }

    public static function fieldLabel(string $field): string
    {
        return match ($field) {
            'title' => 'Judul',
            'description' => 'Deskripsi',
            'severity' => 'Severity',
            'priority' => 'Prioritas',
            'status' => 'Status',
            'assignee_id' => 'PIC',
            'due_date' => 'Target Selesai',
            'estimated_mandays' => 'Estimasi Mandays',
            'actual_mandays' => 'Mandays Aktual',
            'actual_result' => 'Hasil Aktual',
            'expected_result' => 'Hasil Diharapkan',
            'reproduction_steps' => 'Langkah Reproduksi',
            'root_cause' => 'Root Cause',
            'resolution_code' => 'Kode Penyelesaian',
            'reopen_count' => 'Jumlah Reopen',
            'build_version' => 'Build Version',
            'environment' => 'Environment',
            'closed_at' => 'Ditutup Pada',
            'ready_at' => 'Siap Diuji Pada',
            'test_case_id' => 'Test Case',
            'test_project_id' => 'Proyek',
            'uat_cycle_id' => 'Ronde UAT',
            'requirement_id' => 'Requirement',
            'issue_key' => 'Issue Key',
            'issue_url' => 'Issue URL',
            default => ucfirst(str_replace('_', ' ', $field)),
        };
    }
}
