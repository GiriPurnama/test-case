<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestCaseRecordingVersion extends Model
{
    protected $fillable = [
        'recording_id',
        'steps',
        'checks',
        'test_data',
        'note',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'steps' => 'array',
            'checks' => 'array',
            'test_data' => 'array',
        ];
    }

    public function recording(): BelongsTo
    {
        return $this->belongsTo(TestCaseRecording::class, 'recording_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
