<?php

namespace App\Models;

use App\Services\FindingAssignmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class UatFinding extends Model
{
    use SoftDeletes;

    public const SEVERITIES = [
        'rendah' => 'Rendah',
        'sedang' => 'Sedang',
        'tinggi' => 'Tinggi',
        'kritis' => 'Kritis',
    ];

    /**
     * Prioritas penanganan issue (low, medium, high, bloker).
     */
    public const PRIORITIES = [
        'low' => 'Low',
        'medium' => 'Medium',
        'high' => 'High',
        'blocker' => 'Blocker',
    ];

    /**
     * Urutan prioritas dari paling mendesak (bloker) ke paling rendah (low).
     */
    public const PRIORITY_ORDER = [
        'blocker' => 0,
        'high' => 1,
        'medium' => 2,
        'low' => 3,
    ];

    public const STATUSES = [
        'terbuka' => 'Terbuka',
        'proses' => 'Proses',
        'siap_uji' => 'Siap Diuji',
        'perlu_diperbaiki' => 'Perlu Diperbaiki',
        'ditunda' => 'Ditunda',
        'selesai' => 'Selesai',
        'ditutup' => 'Ditutup',
    ];

    /**
     * Status yang masih membutuhkan tindak lanjut (open).
     */
    public const OPEN_STATUSES = ['terbuka', 'proses', 'siap_uji', 'perlu_diperbaiki', 'ditunda'];

    /**
     * Status terminal (tidak boleh dibuka kembali kecuali oleh admin).
     */
    public const CLOSED_STATUSES = ['selesai', 'ditutup'];

    /**
     * Kode penyelesaian standar (root cause analysis).
     */
    public const RESOLUTION_CODES = [
        'perbaiki_kode' => 'Perbaikan Kode',
        'perbaiki_konfigurasi' => 'Perbaikan Konfigurasi',
        'perbaiki_data' => 'Perbaikan Data',
        'kebutuhan_bisnis' => 'Kebutuhan Bisnis',
        'duplikat' => 'Duplikat Temuan',
        'bukan_cacat' => 'Bukan Cacat',
        'tidak_bisa_direproduksi' => 'Tidak Bisa Direproduksi',
        'ditunda' => 'Ditunda',
    ];

    protected $fillable = [
        'test_case_id',
        'test_project_id',
        'project_phase_id',
        'title',
        'description',
        'reproduction_steps',
        'expected_result',
        'actual_result',
        'build_version',
        'environment',
        'root_cause',
        'resolution_code',
        'reopen_count',
        'custom_fields',
        'severity',
        'priority',
        'status',
        'source',
        'error_signature',
        'automation_occurrences',
        'last_seen_at',
        'assignee_id',
        'due_date',
        'estimated_mandays',
        'actual_mandays',
        'sla_days',
        'sla_due_date',
        'triaged_at',
        'triaged_by',
        'rejected_at',
        'rejection_reason',
        'retest_scheduled_at',
        'retest_date',
        'retest_build',
        'retest_outcome',
        'retest_assignee_id',
        'retest_task_status',
        'sla_reminded_at',
        'sla_escalated_at',
        'uat_cycle_id',
        'requirement_id',
        'closed_at',
        'ready_at',
        'issue_key',
        'issue_url',
        'issue_pushed_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'sla_due_date' => 'date',
            'retest_date' => 'date',
            'closed_at' => 'datetime',
            'ready_at' => 'datetime',
            'triaged_at' => 'datetime',
            'rejected_at' => 'datetime',
            'retest_scheduled_at' => 'datetime',
            'sla_reminded_at' => 'datetime',
            'sla_escalated_at' => 'datetime',
            'issue_pushed_at' => 'datetime',
            'custom_fields' => 'array',
            'estimated_mandays' => 'float',
            'actual_mandays' => 'float',
            'reopen_count' => 'integer',
            'sla_days' => 'integer',
            'automation_occurrences' => 'integer',
            'last_seen_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Developer yang menerima penugasan otomatis menjadi anggota proyek.
        static::saved(function (self $finding) {
            if (! $finding->assignee_id) {
                return;
            }

            if (! $finding->wasRecentlyCreated && ! $finding->wasChanged('assignee_id')) {
                return;
            }

            app(FindingAssignmentService::class)->apply($finding, $finding->assignee);
        });
    }

    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(TestProject::class, 'test_project_id');
    }

    public function projectPhase(): BelongsTo
    {
        return $this->belongsTo(ProjectPhase::class, 'project_phase_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(UatFindingAttachment::class)->latest();
    }

    public function comments(): HasMany
    {
        return $this->hasMany(UatFindingComment::class)->oldest();
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'uat_finding_tag')->withTimestamps();
    }

    public function watchers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'uat_finding_watcher')->withTimestamps();
    }

    public function triagedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triaged_by');
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(UatCycle::class, 'uat_cycle_id');
    }

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(Requirement::class, 'requirement_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function audits(): HasMany
    {
        return $this->hasMany(UatFindingAudit::class)->latest();
    }

    public function retests(): HasMany
    {
        return $this->hasMany(FindingRetest::class)->latest('id');
    }

    public function retestAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'retest_assignee_id');
    }

    public function isSyncedToTracker(): bool
    {
        return $this->issue_key !== null || $this->issue_url !== null;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function isClosed(): bool
    {
        return in_array($this->status, self::CLOSED_STATUSES, true);
    }

    public function isReadyForTest(): bool
    {
        return $this->status === 'siap_uji';
    }

    public function isRejected(): bool
    {
        return $this->status === 'perlu_diperbaiki';
    }

    public function isDeferred(): bool
    {
        return $this->status === 'ditunda';
    }

    public function isTriaged(): bool
    {
        return $this->triaged_at !== null;
    }

    public function resolutionLabel(): string
    {
        return self::RESOLUTION_CODES[$this->resolution_code] ?? '-';
    }

    public function severityLabel(): string
    {
        return self::SEVERITIES[$this->severity] ?? ucfirst((string) $this->severity);
    }

    public function priorityLabel(): string
    {
        return self::PRIORITIES[$this->priority] ?? ucfirst((string) $this->priority);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    /**
     * Nomor urut prioritas, makin kecil makin mendesak.
     */
    public function priorityRank(): int
    {
        return self::PRIORITY_ORDER[$this->priority] ?? 4;
    }

    /**
     * Umur temuan dalam hari sejak dibuat (untuk sumber daya).
     */
    public function ageInDays(): int
    {
        return (int) $this->created_at->diffInDays(now());
    }

    /**
     * Sisa waktu pengerjaan terhadap batas timeline (hari). Null bila tanpa target.
     */
    public function remainingDays(): ?int
    {
        if (! $this->due_date) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($this->due_date->startOfDay(), false);
    }

    /**
     * Proyek efektif: temuan bisa punya proyek sendiri atau mengikuti proyek test case.
     */
    public function effectiveProject(): ?TestProject
    {
        return $this->project ?: $this->testCase?->project;
    }

    /**
     * Findings yang boleh dilihat pengguna.
     *
     * Admin melihat seluruh temuan, tester melihat temuan proyek yang
     * dianggotanya, sedangkan developer hanya melihat temuan yang
     * ditugaskan kepadanya pada proyek yang dianggotanya.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        if ($user->isDeveloper()) {
            return $query
                ->where('uat_findings.assignee_id', $user->id)
                ->where(function (Builder $inner) use ($user) {
                    $inner->where(function (Builder $nullProject) {
                        $nullProject->whereNull('uat_findings.test_project_id')
                            ->whereNull('uat_findings.test_case_id');
                    })->orWhereHas('project', fn (Builder $project) => $project
                        ->whereDoesntHave('members')
                        ->orWhereHas('members', fn (Builder $members) => $members->whereKey($user->id)))
                        ->orWhereHas('testCase.project', fn (Builder $project) => $project
                            ->whereDoesntHave('members')
                            ->orWhereHas('members', fn (Builder $members) => $members->whereKey($user->id)));
                });
        }

        return $query->where(function (Builder $inner) use ($user) {
            $inner->where(function (Builder $global) {
                $global->whereNull('uat_findings.test_project_id')
                    ->whereNull('uat_findings.test_case_id');
            })->orWhereHas('project', fn (Builder $project) => $project->visibleTo($user))
                ->orWhereHas('testCase.project', fn (Builder $project) => $project->visibleTo($user));
        });
    }

    /**
     * Urutan bawaan saat temuan sudah dikirim ke developer: prioritas
     * (bloker → low), lalu estimasi waktu pengerjaan, lalu deadline.
     */
    public function scopeDeveloperOrder(Builder $query): Builder
    {
        return $query
            ->orderByRaw("case priority when 'blocker' then 0 when 'high' then 1 when 'medium' then 2 when 'low' then 3 else 4 end")
            ->orderByRaw('coalesce(estimated_mandays, 9999)')
            ->orderBy('due_date');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('uat_findings.status', self::OPEN_STATUSES);
    }
}
