<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestCaseAutomationRun extends Model
{
    public const STATUS_RUNNING = 'running';

    public const STATUS_PASSED = 'passed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'build_version',
        'environment',
        'test_case_id',
        'batch_id',
        'status',
        'message',
        'duration_ms',
        'log',
        'steps_total',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'log' => 'array',
            'duration_ms' => 'integer',
            'steps_total' => 'integer',
        ];
    }

    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(TestCaseAutomationBatch::class, 'batch_id');
    }

    public function isRunning(): bool
    {
        return $this->status === self::STATUS_RUNNING;
    }
}
