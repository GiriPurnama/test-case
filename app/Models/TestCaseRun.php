<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestCaseRun extends Model
{
    protected $fillable = [
        'test_case_id',
        'attempt',
        'result',
        'test_date',
        'tester_name',
        'tester_id',
        'build_version',
        'environment',
        'actual_result',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'attempt' => 'integer',
            'test_date' => 'date',
        ];
    }

    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class);
    }

    public function tester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tester_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function resultLabel(): string
    {
        return $this->result ?: TestCase::RESULT_NOT_RUN;
    }
}
