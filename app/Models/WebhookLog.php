<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebhookLog extends Model
{
    protected $fillable = [
        'event',
        'payload',
        'url',
        'subject_type',
        'subject_id',
        'attempts',
        'status_code',
        'success',
        'error',
    ];

    protected function casts(): array
    {
        return [
            'success' => 'boolean',
            'attempts' => 'integer',
            'status_code' => 'integer',
            'payload' => 'array',
        ];
    }
}
