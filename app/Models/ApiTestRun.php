<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiTestRun extends Model
{
    public const STATUS_PASSED = 'passed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'api_test_request_id',
        'test_case_id',
        'status',
        'status_code',
        'duration_ms',
        'response_body',
        'error',
        'log',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
            'duration_ms' => 'integer',
            'log' => 'array',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(ApiTestRequest::class, 'api_test_request_id');
    }

    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
