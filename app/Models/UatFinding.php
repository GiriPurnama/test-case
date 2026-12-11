<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UatFinding extends Model
{
    public const SEVERITIES = [
        'rendah' => 'Rendah',
        'sedang' => 'Sedang',
        'tinggi' => 'Tinggi',
        'kritis' => 'Kritis',
    ];

    public const STATUSES = [
        'terbuka' => 'Terbuka',
        'proses' => 'Proses',
        'selesai' => 'Selesai',
        'ditutup' => 'Ditutup',
    ];

    public const OPEN_STATUSES = ['terbuka', 'proses'];

    protected $fillable = [
        'test_case_id',
        'test_project_id',
        'title',
        'description',
        'custom_fields',
        'severity',
        'status',
        'assignee_id',
        'due_date',
        'closed_at',
        'issue_key',
        'issue_url',
        'issue_pushed_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'closed_at' => 'datetime',
            'issue_pushed_at' => 'datetime',
            'custom_fields' => 'array',
        ];
    }

    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(TestProject::class, 'test_project_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(UatFindingAttachment::class)->latest();
    }

    public function comments(): HasMany
    {
        return $this->hasMany(UatFindingComment::class)->oldest();
    }

    public function audits(): HasMany
    {
        return $this->hasMany(UatFindingAudit::class)->latest();
    }

    public function isSyncedToTracker(): bool
    {
        return $this->issue_key !== null || $this->issue_url !== null;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function severityLabel(): string
    {
        return self::SEVERITIES[$this->severity] ?? ucfirst((string) $this->severity);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    /**
     * Umur temuan dalam hari sejak dibuat (untuk sumber daya).
     */
    public function ageInDays(): int
    {
        return (int) $this->created_at->diffInDays(now());
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }
}
