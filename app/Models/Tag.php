<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Tag extends Model
{
    protected $fillable = [
        'name',
        'color',
    ];

    public function testCases(): BelongsToMany
    {
        return $this->belongsToMany(TestCase::class, 'test_case_tag');
    }

    public function findings(): BelongsToMany
    {
        return $this->belongsToMany(UatFinding::class, 'uat_finding_tag');
    }
}
