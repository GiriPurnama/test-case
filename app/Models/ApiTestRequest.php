<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApiTestRequest extends Model
{
    public const METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

    protected $fillable = [
        'test_case_id',
        'name',
        'method',
        'url',
        'headers',
        'body',
        'expected_status',
        'expected_body_contains',
        'max_duration_ms',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'headers' => 'array',
            'expected_status' => 'integer',
            'max_duration_ms' => 'integer',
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

    public function runs(): HasMany
    {
        return $this->hasMany(ApiTestRun::class)->orderByDesc('id');
    }

    public function latestRun(): HasMany
    {
        return $this->runs()->limit(1);
    }
}
