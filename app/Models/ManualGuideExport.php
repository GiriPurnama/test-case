<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManualGuideExport extends Model
{
    protected $fillable = [
        'user_id',
        'title',
        'version',
        'status',
        'change_note',
        'approved_name',
        'approved_by',
        'approved_at',
        'share_token',
        'share_expires_at',
        'share_views',
        'share_expiry_notified_at',
        'format',
        'narration',
        'case_count',
        'step_count',
        'file_path',
        'file_name',
        'filters',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'case_count' => 'integer',
            'step_count' => 'integer',
            'share_expires_at' => 'datetime',
            'approved_at' => 'datetime',
            'share_expiry_notified_at' => 'datetime',
            'share_views' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ManualGuideExportLog::class)->latest();
    }

    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    public function formatLabel(): string
    {
        return match ($this->format) {
            'pptx' => 'PowerPoint',
            'zip' => 'ZIP per Modul',
            default => 'PDF',
        };
    }

    public function narrationLabel(): string
    {
        return $this->narration === 'ai' ? 'AI MiniMax' : 'Standar';
    }

    public function statusLabel(): string
    {
        return $this->status === 'final' ? 'Final' : 'Draf';
    }

    public function isShared(): bool
    {
        return $this->share_token !== null
            && $this->share_expires_at !== null
            && $this->share_expires_at->isFuture();
    }

    public function shareUrl(): ?string
    {
        return $this->share_token ? route('manual-guide.shared', $this->share_token) : null;
    }
}
