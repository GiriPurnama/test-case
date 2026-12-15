<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectPhase extends Model
{
    public const STATUSES = [
        'belum_mulai' => 'Belum Mulai',
        'berjalan' => 'Berjalan',
        'selesai' => 'Selesai',
        'tertunda' => 'Tertunda',
    ];

    protected $fillable = [
        'test_project_id',
        'owner_id',
        'depends_on_id',
        'name',
        'start_date',
        'end_date',
        'baseline_start_date',
        'baseline_end_date',
        'actual_start_date',
        'actual_end_date',
        'actual_mandays',
        'mandays',
        'status',
        'sort_order',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'baseline_start_date' => 'date',
            'baseline_end_date' => 'date',
            'actual_start_date' => 'date',
            'actual_end_date' => 'date',
            'actual_mandays' => 'float',
            'mandays' => 'float',
            'sort_order' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(TestProject::class, 'test_project_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function dependsOn(): BelongsTo
    {
        return $this->belongsTo(self::class, 'depends_on_id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(UatFinding::class, 'project_phase_id');
    }

    /**
     * Selisih mandays aktual terhadap rencana (positif = melebihi rencana).
     */
    public function mandayVariance(): ?float
    {
        if ($this->actual_mandays === null || $this->mandays === null) {
            return null;
        }

        return round($this->actual_mandays - $this->mandays, 1);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    /**
     * Lama fase dalam hari (inklusif).
     */
    public function durationInDays(): int
    {
        return (int) $this->start_date->diffInDays($this->end_date) + 1;
    }

    public function isOverdue(): bool
    {
        return $this->status !== 'selesai' && $this->end_date->isPast();
    }

    /**
     * Apakah fase sudah melewati rencana awal (baseline).
     */
    public function isSlipped(): bool
    {
        if (! $this->baseline_end_date) {
            return false;
        }

        return $this->end_date->gt($this->baseline_end_date);
    }

    public function hasBaseline(): bool
    {
        return $this->baseline_start_date !== null && $this->baseline_end_date !== null;
    }
}
