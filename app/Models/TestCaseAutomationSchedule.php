<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestCaseAutomationSchedule extends Model
{
    protected $fillable = [
        'test_project_id',
        'suite_id',
        'interval_minutes',
        'enabled',
        'last_run_at',
        'next_run_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'interval_minutes' => 'integer',
            'enabled' => 'boolean',
            'last_run_at' => 'datetime',
            'next_run_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(TestProject::class, 'test_project_id');
    }

    public function suite(): BelongsTo
    {
        return $this->belongsTo(\App\Models\AutomationSuite::class, 'suite_id');
    }

    public function scopeVisibleTo($query, User $user)
    {
        if ($user->isAdmin()) {
            return $query;
        }

        return $query->where(function ($inner) use ($user) {
            $inner->where('created_by', $user->id)
                ->orWhereHas('project', fn ($project) => $project->visibleTo($user));
        });
    }

    public function isDue(): bool
    {
        return $this->enabled && ($this->next_run_at === null || $this->next_run_at->lte(now()));
    }
}
