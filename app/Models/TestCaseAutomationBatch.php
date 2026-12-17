<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestCaseAutomationBatch extends Model
{
    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'suite_id',
        'token',
        'status',
        'total',
        'concurrency',
        'trigger',
        'trigger_ref',
        'changed_modules',
        'summary_sent_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'integer',
            'concurrency' => 'integer',
            'summary_sent_at' => 'datetime',
            'changed_modules' => 'array',
        ];
    }

    public function suite(): BelongsTo
    {
        return $this->belongsTo(\App\Models\AutomationSuite::class, 'suite_id');
    }

    public function isCi(): bool
    {
        return $this->trigger === 'ci';
    }

    public function runs(): HasMany
    {
        return $this->hasMany(TestCaseAutomationRun::class, 'batch_id')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isRunning(): bool
    {
        return $this->status === self::STATUS_RUNNING;
    }
}
