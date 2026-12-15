<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestCaseAudit extends Model
{
    public const ACTION_CREATED = 'created';

    public const ACTION_UPDATED = 'updated';

    public const ACTION_BULK_UPDATED = 'bulk_updated';

    public const ACTION_DELETED = 'deleted';

    public const ACTION_ASSIGNED = 'assigned';

    public const ACTION_STEP_ADDED = 'step_added';

    public const ACTION_STEP_UPDATED = 'step_updated';

    public const ACTION_STEP_REMOVED = 'step_removed';

    public const ACTION_EVIDENCE_ADDED = 'evidence_added';

    public const ACTION_EVIDENCE_REMOVED = 'evidence_removed';

    protected $fillable = [
        'test_case_id',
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

    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return match ($this->action) {
            self::ACTION_CREATED => 'Dibuat',
            self::ACTION_UPDATED => 'Diperbarui',
            self::ACTION_BULK_UPDATED => 'Diperbarui massal',
            self::ACTION_DELETED => 'Dihapus',
            self::ACTION_ASSIGNED => 'Ditugaskan',
            self::ACTION_STEP_ADDED => 'Langkah ditambahkan',
            self::ACTION_STEP_UPDATED => 'Langkah diperbarui',
            self::ACTION_STEP_REMOVED => 'Langkah dihapus',
            self::ACTION_EVIDENCE_ADDED => 'Bukti ditambahkan',
            self::ACTION_EVIDENCE_REMOVED => 'Bukti dihapus',
            default => ucfirst($this->action),
        };
    }
}
