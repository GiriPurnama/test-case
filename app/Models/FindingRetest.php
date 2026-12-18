<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FindingRetest extends Model
{
    protected $fillable = [
        'uat_finding_id',
        'test_case_id',
        'result',
        'notes',
        'retest_build',
        'test_date',
        'tester_id',
    ];

    protected function casts(): array
    {
        return [
            'test_date' => 'date',
        ];
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(UatFinding::class, 'uat_finding_id');
    }

    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class)->withTrashed();
    }

    public function tester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tester_id');
    }
}
