<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class TestCase extends Model
{
    use HasFactory, SoftDeletes;

    public const RESULT_PASSED = 'Passed';

    public const RESULT_FAILED = 'Failed';

    public const RESULT_BLOCKED = 'Blocked';

    public const RESULT_NOT_RUN = 'Belum Diuji';

    public const RISK_LEVELS = [
        'low' => 'Rendah',
        'medium' => 'Sedang',
        'high' => 'Tinggi',
        'critical' => 'Kritis',
    ];

    public const RESULTS = [
        self::RESULT_PASSED,
        self::RESULT_FAILED,
        self::RESULT_BLOCKED,
        self::RESULT_NOT_RUN,
    ];

    public const TYPES = [
        'Positif',
        'Negatif',
    ];

    public const APPROVAL_DRAFT = 'draft';

    public const APPROVAL_REVIEW = 'review';

    public const APPROVAL_APPROVED = 'approved';

    public const APPROVAL_REJECTED = 'rejected';

    public const APPROVAL_STATUSES = [
        self::APPROVAL_DRAFT => 'Draft',
        self::APPROVAL_REVIEW => 'Menunggu Review',
        self::APPROVAL_APPROVED => 'Approved',
        self::APPROVAL_REJECTED => 'Perlu Revisi',
    ];

    protected $fillable = [
        'test_project_id',
        'test_suite_id',
        'no',
        'module',
        'feature_code',
        'function_name',
        'test_id',
        'reference',
        'build_version',
        'environment',
        'version',
        'type',
        'regression_flag',
        'risk_level',
        'script_test',
        'procedure_test',
        'datasets',
        'expected_result',
        'result',
        'approval_status',
        'submitted_by',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
        'actual_result',
        'tester_name',
        'tester_id',
        'assigned_at',
        'test_date',
        'evidence',
        'evidence_path',
        'evidence_original_name',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'test_date' => 'date',
            'assigned_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'version' => 'integer',
            'regression_flag' => 'boolean',
            'datasets' => 'array',
        ];
    }

    /**
     * Ubah teks "Nama: kunci=nilai, kunci2=nilai" per baris menjadi array dataset.
     *
     * @return array<int, array{name: string, values: array<string, string>}>
     */
    public static function parseDatasets(?string $text): array
    {
        $datasets = [];

        foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
            $line = trim($line);

            if ($line === '' || count($datasets) >= 50) {
                continue;
            }

            $name = 'Data '.count($datasets) + 1;
            if (preg_match('/^([^:=]+)[:=]\s*(.*)$/', $line, $m)) {
                $name = trim($m[1]) ?: $name;
                $rest = trim($m[2]);
            } else {
                $rest = $line;
            }

            $values = [];
            foreach (preg_split('/[;,]/', $rest) as $pair) {
                $pair = trim($pair);
                if ($pair === '') {
                    continue;
                }
                if (str_contains($pair, '=')) {
                    [$key, $value] = array_map('trim', explode('=', $pair, 2));
                    if ($key !== '') {
                        $values[$key] = $value;
                    }
                } else {
                    $values['value'] = $pair;
                }
            }

            if ($values !== []) {
                $datasets[] = ['name' => $name, 'values' => $values];
            }
        }

        return $datasets;
    }

    /**
     * Format balik dataset menjadi teks untuk textarea form.
     */
    public static function datasetsToText(?array $datasets): string
    {
        return collect($datasets ?? [])->map(function ($dataset) {
            $pairs = collect($dataset['values'] ?? [])->map(fn ($value, $key) => $key.'='.$value)->implode(', ');

            return ($dataset['name'] ?? 'Data').': '.$pairs;
        })->implode("\n");
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(TestProject::class, 'test_project_id');
    }

    public function suite(): BelongsTo
    {
        return $this->belongsTo(TestSuite::class, 'test_suite_id');
    }

    /**
     * Proyek efektif: langsung dari test case, atau lewat test case yang terhubung.
     */
    public function effectiveProject(): ?TestProject
    {
        return $this->project ?: $this->testCase?->project;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function tester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tester_id');
    }

    public function audits(): HasMany
    {
        return $this->hasMany(TestCaseAudit::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(TestCaseRun::class)->orderByDesc('attempt')->orderByDesc('id');
    }

    public function recording(): HasOne
    {
        return $this->hasOne(TestCaseRecording::class);
    }

    public function automationRuns(): HasMany
    {
        return $this->hasMany(TestCaseAutomationRun::class)->orderByDesc('id');
    }

    public function apiTestRequests(): HasMany
    {
        return $this->hasMany(ApiTestRequest::class)->orderBy('id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(UatFinding::class);
    }

    public function steps(): HasMany
    {
        return $this->hasMany(TestCaseStep::class)->orderBy('position')->orderBy('id');
    }

    public function requirements(): BelongsToMany
    {
        return $this->belongsToMany(Requirement::class, 'requirement_test_case');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'test_case_tag');
    }

    public function cycles(): BelongsToMany
    {
        return $this->belongsToMany(UatCycle::class, 'cycle_test_case');
    }

    /**
     * Apakah test case tergabung dalam ronde UAT yang sudah ditutup?
     */
    public function hasClosedCycle(): bool
    {
        return $this->cycles()->whereNotNull('closed_at')->exists();
    }

    /**
     * Apakah perubahan test case dibekukan untuk pengguna ini?
     */
    public function isFrozenFor(User $user): bool
    {
        return (bool) config('uat.freeze_closed_cycles')
            && ! $user->isAdmin()
            && $this->hasClosedCycle();
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(TestCaseEvidence::class)
            ->orderBy('guide_order')
            ->orderBy('id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TestCaseComment::class)->latest();
    }

    public function versions(): HasMany
    {
        return $this->hasMany(TestCaseVersion::class)->orderByDesc('version');
    }

    /**
     * Riwayat hasil eksekusi (run) secara kronologis (terlama → terbaru).
     *
     * @return array<int, string>
     */
    public function recentRunResults(int $limit = 10): array
    {
        return $this->runs()
            ->reorder()
            ->orderBy('id')
            ->pluck('result')
            ->slice(-$limit)
            ->values()
            ->all();
    }

    /**
     * Deteksi flaky test: dalam jendela run terakhir terdapat hasil lulus
     * sekaligus gagal (hasil tidak konsisten).
     */
    public function isFlaky(int $window = 5): bool
    {
        $results = collect($this->recentRunResults($window))->filter();
        $passed = $results->filter(fn ($r) => $r === self::RESULT_PASSED)->count();
        $failed = $results->filter(fn ($r) => $r === self::RESULT_FAILED)->count();

        return $passed > 0 && $failed > 0;
    }

    /**
     * Deteksi regresi: hasil terakhir gagal padahal sebelumnya pernah lulus.
     */
    public function hasRegression(): bool
    {
        $results = collect($this->recentRunResults(20));

        if ($results->isEmpty() || $results->last() !== self::RESULT_FAILED) {
            return false;
        }

        return $results->slice(0, -1)->contains(self::RESULT_PASSED);
    }

    /**
     * Snapshot data test case untuk penyimpanan versi.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return [
            'no' => $this->no,
            'module' => $this->module,
            'feature_code' => $this->feature_code,
            'function_name' => $this->function_name,
            'test_id' => $this->test_id,
            'reference' => $this->reference,
            'build_version' => $this->build_version,
            'environment' => $this->environment,
            'type' => $this->type,
            'script_test' => $this->script_test,
            'procedure_test' => $this->procedure_test,
            'expected_result' => $this->expected_result,
            'steps' => $this->steps->map(fn (TestCaseStep $step) => [
                'step' => $step->step,
                'expected' => $step->expected,
            ])->all(),
        ];
    }

    /**
     * Ringkasan evidence untuk laporan: teks/link dan daftar nama file.
     */
    public function evidenceSummary(): ?string
    {
        $files = $this->relationLoaded('evidences')
            ? $this->evidences->pluck('original_name')
            : $this->evidences()->pluck('original_name');

        $parts = array_filter([
            $this->evidence,
            $files->isNotEmpty() ? $files->implode(', ') : null,
        ]);

        return $parts === [] ? null : implode(' | ', $parts);
    }

    public function hasEvidenceFile(): bool
    {
        return $this->evidences()->exists();
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function approvalLabel(): string
    {
        return self::APPROVAL_STATUSES[$this->approval_status ?? self::APPROVAL_APPROVED]
            ?? ucfirst((string) $this->approval_status);
    }

    public function isApproved(): bool
    {
        return ($this->approval_status ?? self::APPROVAL_APPROVED) === self::APPROVAL_APPROVED;
    }

    public function approvalBadgeClass(): string
    {
        return match ($this->approval_status ?? self::APPROVAL_APPROVED) {
            self::APPROVAL_APPROVED => 'badge-passed',
            self::APPROVAL_REVIEW => 'badge-blocked',
            self::APPROVAL_REJECTED => 'badge-failed',
            default => 'badge-neutral',
        };
    }

    /**
     * Test case yang boleh dilihat pengguna.
     *
     * Admin melihat seluruh test case, sedangkan pengguna lain hanya melihat
     * test case pada proyek yang dianggotanya (atau proyek tanpa anggota).
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $inner) use ($user) {
            $inner->whereNull('test_cases.test_project_id')
                ->orWhereHas('project', fn (Builder $project) => $project->visibleTo($user));
        });
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('test_date', '>=', $date))
            ->when($filters['to'] ?? null, fn (Builder $q, $date) => $q->whereDate('test_date', '<=', $date))
            ->when($filters['project_id'] ?? null, fn (Builder $q, $id) => $q->where('test_project_id', $id))
            ->when($filters['type'] ?? null, fn (Builder $q, $type) => $q->where('type', $type))
            ->when($filters['result'] ?? null, fn (Builder $q, $result) => $q->where('result', $result))
            ->when($filters['regression'] ?? null, fn (Builder $q) => $q->where('regression_flag', true))
            ->when($filters['risk_level'] ?? null, fn (Builder $q, $risk) => $q->where('risk_level', $risk))
            ->when($filters['module'] ?? null, fn (Builder $q, $module) => $q->where('module', $module))
            ->when($filters['tester_id'] ?? null, fn (Builder $q, $id) => $q->where('tester_id', $id))
            ->when($filters['cycle_id'] ?? null, fn (Builder $q, $id) => $q->whereHas(
                'cycles',
                fn (Builder $inner) => $inner->where('uat_cycles.id', $id)
            ))
            ->when($filters['requirement_id'] ?? null, fn (Builder $q, $id) => $q->whereHas(
                'requirements',
                fn (Builder $inner) => $inner->where('requirements.id', $id)
            ))
            ->when($filters['tag'] ?? null, fn (Builder $q, $tag) => $q->whereHas(
                'tags',
                fn (Builder $inner) => $inner->where('tags.name', $tag)
            ))
            ->when(($filters['finding'] ?? null) === 'ada', fn (Builder $q) => $q->whereHas(
                'findings',
                fn (Builder $inner) => $inner->whereIn('status', UatFinding::OPEN_STATUSES)
            ))
            ->when(($filters['finding'] ?? null) === 'tidak', fn (Builder $q) => $q->whereDoesntHave(
                'findings',
                fn (Builder $inner) => $inner->whereIn('status', UatFinding::OPEN_STATUSES)
            ))
            ->when($filters['q'] ?? null, function (Builder $q, $term) {
                $operator = $q->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $like = '%'.$term.'%';

                $q->where(function (Builder $inner) use ($operator, $like) {
                    $inner->where('test_id', $operator, $like)
                        ->orWhere('script_test', $operator, $like)
                        ->orWhere('function_name', $operator, $like)
                        ->orWhere('tester_name', $operator, $like);
                });
            });
    }

    /**
     * Urutan standar daftar test case: berdasarkan nomor urut (No).
     * Test case tanpa nomor urut selalu berada di akhir.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderByRaw('no IS NULL')
            ->orderBy('no')
            ->orderBy('id');
    }
}
