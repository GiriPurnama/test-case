<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AutomationStepTemplate extends Model
{
    protected $fillable = [
        'name',
        'steps',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'steps' => 'array',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
