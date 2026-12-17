<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AutomationSuite extends Model
{
    public const KINDS = [
        'smoke' => 'Smoke',
        'regression' => 'Regression',
        'nightly' => 'Nightly',
        'custom' => 'Kustom',
    ];

    protected $fillable = [
        'name',
        'kind',
        'description',
        'created_by',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recordings(): BelongsToMany
    {
        return $this->belongsToMany(
            TestCaseRecording::class,
            'automation_suite_recording',
            'automation_suite_id',
            'recording_id'
        )->withTimestamps();
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst((string) $this->kind);
    }
}
