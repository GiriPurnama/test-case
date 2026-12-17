<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisualBaselineHistory extends Model
{
    protected $fillable = [
        'recording_id',
        'run_id',
        'baseline_path',
        'baseline_hash',
        'previous_path',
        'reason',
        'approved_by',
    ];

    public function recording(): BelongsTo
    {
        return $this->belongsTo(TestCaseRecording::class, 'recording_id');
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(TestCaseAutomationRun::class, 'run_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
