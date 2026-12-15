<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StepTemplate extends Model
{
    protected $fillable = [
        'test_project_id',
        'module',
        'action',
        'expected_result',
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
}
