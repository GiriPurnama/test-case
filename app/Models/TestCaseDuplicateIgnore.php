<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestCaseDuplicateIgnore extends Model
{
    protected $fillable = [
        'test_case_a_id',
        'test_case_b_id',
        'ignored_by',
    ];

    public function ignorer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ignored_by');
    }
}
