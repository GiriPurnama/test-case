<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestCaseRecording extends Model
{
    public const STATUS_RECORDING = 'recording';

    public const STATUS_RECORDED = 'recorded';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'test_case_id',
        'token',
        'start_url',
        'expected_text',
        'steps',
        'status',
        'error',
        'recorded_by',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'steps' => 'array',
            'recorded_at' => 'datetime',
        ];
    }

    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function stepList(): array
    {
        return is_array($this->steps) ? array_values($this->steps) : [];
    }

    public function isRecording(): bool
    {
        return $this->status === self::STATUS_RECORDING;
    }

    public function isRecorded(): bool
    {
        return $this->status === self::STATUS_RECORDED && $this->stepList() !== [];
    }
}
