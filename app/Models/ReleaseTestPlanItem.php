<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReleaseTestPlanItem extends Model
{
    protected $fillable = [
        'release_test_plan_id',
        'test_case_id',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ReleaseTestPlan::class, 'release_test_plan_id');
    }

    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class);
    }
}
