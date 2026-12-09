<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Requirement extends Model
{
    protected $fillable = [
        'test_project_id',
        'code',
        'title',
        'description',
        'source',
        'created_by',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(TestProject::class, 'test_project_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function testCases(): BelongsToMany
    {
        return $this->belongsToMany(TestCase::class, 'requirement_test_case');
    }

    /**
     * Jumlah test case pada requirement ini.
     */
    public function testCaseCount(): int
    {
        return $this->test_cases_count ?? $this->testCases()->count();
    }
}
