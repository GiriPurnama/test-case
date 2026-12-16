<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestProject extends Model
{
    public const PROJECT_ROLES = [
        'viewer' => 'Viewer',
        'tester' => 'Tester',
        'developer' => 'Developer',
        'approver' => 'Approver',
        'admin' => 'Admin Proyek',
    ];

    use HasFactory;

    protected $fillable = [
        'name',
        'application_name',
        'work_order',
        'brd_reference',
        'environment',
        'cover_color',
        'logo_path',
        'guide_title',
        'guide_subtitle',
        'guide_options',
        'tracker_project_key',
        'tracker_issue_type',
        'tracker_severity_map',
        'finding_fields',
        'signoff',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'signoff' => 'array',
            'guide_options' => 'array',
            'tracker_severity_map' => 'array',
            'finding_fields' => 'array',
        ];
    }

    public function guideTitle(): string
    {
        return $this->guide_title ?: 'Manual Guide - '.($this->application_name ?: $this->name);
    }

    public function guideSubtitle(): string
    {
        return $this->guide_subtitle ?: 'Panduan langkah demi langkah berdasarkan hasil UAT';
    }

    public function guideOption(string $key, mixed $default = null): mixed
    {
        return $this->guide_options[$key] ?? $default;
    }

    public function suites(): HasMany
    {
        return $this->hasMany(TestSuite::class)->orderBy('sort_order')->orderBy('name');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    /**
     * Definisi field kustom temuan: [{key, label}].
     *
     * @return array<int, array{key: string, label: string}>
     */
    public function findingFieldDefinitions(): array
    {
        return collect($this->finding_fields ?? [])
            ->filter(fn ($field) => is_array($field) && ! empty($field['key']))
            ->map(fn ($field) => [
                'key' => (string) $field['key'],
                'label' => (string) ($field['label'] ?? $field['key']),
            ])
            ->values()
            ->all();
    }

    /**
     * Proyek tanpa anggota dianggap terbuka untuk semua pengguna.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $inner) use ($user) {
            $inner->whereDoesntHave('members')
                ->orWhereHas('members', fn (Builder $members) => $members->whereKey($user->id));
        });
    }

    public function trackerPriority(string $severity): ?string
    {
        return $this->tracker_severity_map[$severity] ?? null;
    }

    public function isVisibleTo(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $this->members()->exists()) {
            return true;
        }

        return $this->members()->whereKey($user->id)->exists();
    }

    public function coverColor(): string
    {
        return $this->cover_color ?: '#1E3A5F';
    }

    public function signoffPerson(string $role, string $field): ?string
    {
        $value = $this->signoff[$role][$field] ?? null;

        return filled($value) ? (string) $value : null;
    }

    public function testCases(): HasMany
    {
        return $this->hasMany(TestCase::class);
    }

    public function environments(): HasMany
    {
        return $this->hasMany(ProjectEnvironment::class);
    }

    public function phases(): HasMany
    {
        return $this->hasMany(ProjectPhase::class)->orderBy('sort_order')->orderBy('start_date');
    }

    /**
     * Temuan yang tercatat pada proyek ini, termasuk temuan lewat test case.
     */
    public function findings(): HasMany
    {
        return $this->hasMany(UatFinding::class, 'test_project_id');
    }

    /**
     * Total mandays yang direncanakan pada seluruh fase proyek.
     */
    public function totalMandays(): float
    {
        return (float) $this->phases()->sum('mandays');
    }

    public function isMember(User $user): bool
    {
        return $this->members()->whereKey($user->id)->exists();
    }
}
