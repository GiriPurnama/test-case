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
            default => ucfirst((string) $this->action),
        };
    }

    public static function fieldLabel(string $field): string
    {
        return match ($field) {
            'title' => 'Judul',
            'description' => 'Deskripsi',
            'severity' => 'Severity',
            'status' => 'Status',
            'assignee_id' => 'PIC',
            'due_date' => 'Target Selesai',
            'closed_at' => 'Ditutup Pada',
            'test_case_id' => 'Test Case',
            'test_project_id' => 'Proyek',
            'issue_key' => 'Issue Key',
            'issue_url' => 'Issue URL',
            default => ucfirst(str_replace('_', ' ', $field)),
        };
    }
}
