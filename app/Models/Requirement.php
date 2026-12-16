<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Requirement extends Model
{
    protected $fillable = [
        'test_project_id',
        'parent_id',
        'code',
        'title',
        'description',
        'acceptance_criteria',
        'source',
        'version',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'acceptance_criteria' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(TestProject::class, 'test_project_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('code');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(UatFinding::class);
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
