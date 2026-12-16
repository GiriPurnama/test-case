<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ChangeLog extends Model
{
    public const ACTION_CREATED = 'created';

    public const ACTION_UPDATED = 'updated';

    public const ACTION_DELETED = 'deleted';

    public const ACTIONS = [
        self::ACTION_CREATED => 'Dibuat',
        self::ACTION_UPDATED => 'Diubah',
        self::ACTION_DELETED => 'Dihapus',
    ];

    protected $fillable = [
        'auditable_type',
        'auditable_id',
        'action',
        'changes',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
        ];
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? ucfirst((string) $this->action);
    }

    public function subjectLabel(): string
    {
        $class = class_basename($this->auditable_type);

        if ($this->auditable_type === TestCase::class && $this->auditable?->test_id) {
            return (string) $this->auditable->test_id;
        }

        return $class.' #'.$this->auditable_id;
    }

    /**
     * Tautan ke objek yang tercatat bila tersedia.
     */
    public function subjectUrl(): ?string
    {
        return match ($this->auditable_type) {
            TestCase::class => route('test-cases.show', $this->auditable_id),
            UatFinding::class => route('findings.show', $this->auditable_id),
            Requirement::class => route('requirements.index'),
            UatCycle::class => route('cycles.index'),
            Tag::class => route('tags.index'),
            ModuleApproval::class => route('approvals.index'),
            ProjectPhase::class => $this->auditable?->test_project_id ? route('projects.show', $this->auditable->test_project_id) : null,
            Release::class => $this->auditable?->test_project_id ? route('releases.index', ['project_id' => $this->auditable->test_project_id]) : null,
            default => null,
        };
    }

    /**
     * Daftar kolom yang berubah dalam format ringkas.
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public function changedFields(): array
    {
        $changes = $this->changes ?? [];

        if (isset($changes['new']) && is_array($changes['new'])) {
            $changes = array_map(
                fn ($value) => ['old' => null, 'new' => $value],
                $changes['new']
            );
        }

        if (isset($changes['old']) && is_array($changes['old']) && count($changes) === 1) {
            $changes = array_map(
                fn ($value) => ['old' => $value, 'new' => null],
                $changes['old']
            );
        }

        return array_filter($changes, fn ($value) => is_array($value));
    }
}
