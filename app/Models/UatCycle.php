<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UatCycle extends Model
{
    public const STATUSES = [
        'draft' => 'Draft',
        'aktif' => 'Aktif',
        'ditutup' => 'Ditutup',
    ];

    protected $fillable = [
        'name',
        'description',
        'build_version',
        'environment',
        'scope',
        'exit_criteria',
        'start_date',
        'end_date',
        'status',
        'closed_at',
        'gate_notes',
        'signoff_decision',
        'signoff_notes',
        'signoff_snapshot',
        'signed_off_by',
        'signed_off_at',
        'locked',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'closed_at' => 'datetime',
            'signoff_snapshot' => 'array',
            'signed_off_at' => 'datetime',
            'locked' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function testCases(): BelongsToMany
    {
        return $this->belongsToMany(TestCase::class, 'cycle_test_case');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function findings(): HasMany
    {
        return $this->hasMany(UatFinding::class);
    }

    /**
     * Evaluasi gate penutupan ronde: temuan terbuka dan test case yang belum selesai.
     *
     * @return array{blockers: array<int, string>, open_findings: int, unfinished_cases: int, can_close: bool}
     */
    public function gateStatus(): array
    {
        $openFindings = $this->findings()
            ->whereIn('status', UatFinding::OPEN_STATUSES)
            ->count();

        $unfinishedCases = $this->testCases()
            ->where('result', '!=', TestCase::RESULT_PASSED)
            ->count();

        $blockers = [];

        if ($openFindings > 0) {
            $blockers[] = $openFindings.' temuan masih terbuka';
        }

        if ($unfinishedCases > 0) {
            $blockers[] = $unfinishedCases.' test case belum lulus';
        }

        return [
            'blockers' => $blockers,
            'open_findings' => $openFindings,
            'unfinished_cases' => $unfinishedCases,
            'can_close' => $blockers === [],
        ];
    }
}
