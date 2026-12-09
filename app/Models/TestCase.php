<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestCase extends Model
{
    use HasFactory;

    public const RESULT_PASSED = 'Passed';

    public const RESULT_FAILED = 'Failed';

    public const RESULT_BLOCKED = 'Blocked';

    public const RESULT_NOT_RUN = 'Belum Diuji';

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

    protected $fillable = [
        'test_project_id',
        'no',
        'module',
        'feature_code',
        'function_name',
        'test_id',
        'reference',
        'type',
        'script_test',
        'procedure_test',
        'expected_result',
        'result',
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
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(TestProject::class, 'test_project_id');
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

    public function evidences(): HasMany
    {
        return $this->hasMany(TestCaseEvidence::class)
            ->orderBy('guide_order')
            ->orderBy('id');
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

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('test_date', '>=', $date))
            ->when($filters['to'] ?? null, fn (Builder $q, $date) => $q->whereDate('test_date', '<=', $date))
            ->when($filters['project_id'] ?? null, fn (Builder $q, $id) => $q->where('test_project_id', $id))
            ->when($filters['type'] ?? null, fn (Builder $q, $type) => $q->where('type', $type))
            ->when($filters['result'] ?? null, fn (Builder $q, $result) => $q->where('result', $result))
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
