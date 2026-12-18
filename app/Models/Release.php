<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Release extends Model
{
    public const STATUSES = [
        'draft' => 'Draft',
        'aktif' => 'Aktif',
        'dirilis' => 'Dirilis',
        'ditutup' => 'Ditutup',
    ];

    protected $fillable = [
        'test_project_id',
        'name',
        'version',
        'environment',
        'status',
        'start_date',
        'target_date',
        'released_at',
        'notes',
        'gate_snapshot',
        'baseline_frozen_at',
        'baseline_frozen_by',
        'berita_acara_number',
        'berita_acara_generated_at',
        'berita_acara_signatories',
        'created_by',
        'released_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'target_date' => 'date',
            'released_at' => 'datetime',
            'gate_snapshot' => 'array',
            'baseline_frozen_at' => 'datetime',
            'berita_acara_generated_at' => 'datetime',
            'berita_acara_signatories' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(TestProject::class, 'test_project_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function isReleased(): bool
    {
        return in_array($this->status, ['dirilis', 'ditutup'], true);
    }

    public function baselines(): HasMany
    {
        return $this->hasMany(ReleaseBaseline::class);
    }

    public function baselineFrozenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'baseline_frozen_by');
    }

    public function hasBaseline(): bool
    {
        return $this->baseline_frozen_at !== null;
    }

    public function testPlan(): HasOne
    {
        return $this->hasOne(ReleaseTestPlan::class);
    }
}
