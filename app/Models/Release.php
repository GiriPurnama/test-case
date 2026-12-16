<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
}
