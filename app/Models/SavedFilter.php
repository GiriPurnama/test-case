<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedFilter extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'payload',
        'is_shared',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'is_shared' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function queryParams(): array
    {
        return array_filter(
            (array) $this->payload,
            fn ($value) => $value !== null && $value !== ''
        );
    }
}
