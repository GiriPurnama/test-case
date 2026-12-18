<?php

namespace App\Services;

use App\Models\TestCase;
use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Skor risiko test case untuk menentukan urutan pengujian.
 *
 * Komponen: temuan terbuka, tingkat risiko, flag regresi, dan hasil uji.
 */
class TestCaseRiskService
{
    private const SEVERITY_WEIGHT = [
        'kritis' => 40,
        'tinggi' => 25,
        'sedang' => 10,
        'rendah' => 4,
    ];

    private const RISK_LEVEL_WEIGHT = [
        'critical' => 25,
        'high' => 15,
        'medium' => 8,
        'low' => 2,
    ];

    /**
     * @return Collection<int, array{case: TestCase, score: int, level: string, reasons: array<int, string>}>
     */
    public function scores(User $user, ?int $projectId = null): Collection
    {
        $cases = TestCase::query()
            ->visibleTo($user)
            ->with([
                'project:id,name',
                'findings' => fn ($query) => $query
                    ->whereIn('status', UatFinding::OPEN_STATUSES)
                    ->select('id', 'test_case_id', 'severity', 'status'),
            ])
            ->when($projectId, fn ($query, $id) => $query->where('test_project_id', $id))
            ->orderBy('module')
            ->orderBy('no')
            ->orderBy('id')
            ->get();

        return $cases->map(fn (TestCase $case) => $this->scoreOne($case))
            ->sortByDesc('score')
            ->values();
    }

    /**
     * @return array{case: TestCase, score: int, level: string, reasons: array<int, string>}
     */
    public function scoreOne(TestCase $case): array
    {
        $reasons = [];
        $score = 0;

        $findingScore = 0;
        foreach ($case->findings as $finding) {
            $findingScore += self::SEVERITY_WEIGHT[$finding->severity] ?? 0;
        }
        $findingScore = min(60, $findingScore);
        if ($findingScore > 0) {
            $score += $findingScore;
            $reasons[] = count($case->findings).' temuan terbuka (+'.$findingScore.')';
        }

        $riskScore = self::RISK_LEVEL_WEIGHT[$case->risk_level] ?? 2;
        $score += $riskScore;
        if ($riskScore > 2) {
            $reasons[] = 'Tingkat risiko '.(TestCase::RISK_LEVELS[$case->risk_level] ?? $case->risk_level).' (+'.$riskScore.')';
        }

        if ($case->regression_flag) {
            $score += 15;
            $reasons[] = 'Ditandai regresi (+15)';
        }

        $resultScore = match ($case->result) {
            TestCase::RESULT_FAILED => 10,
            TestCase::RESULT_BLOCKED => 6,
            TestCase::RESULT_NOT_RUN => 8,
            default => 0,
        };
        if ($resultScore > 0) {
            $score += $resultScore;
            $reasons[] = 'Hasil '.$case->result.' (+'.$resultScore.')';
        }

        $score = min(100, $score);
        $level = match (true) {
            $score >= 70 => 'Kritis',
            $score >= 45 => 'Tinggi',
            $score >= 25 => 'Sedang',
            default => 'Rendah',
        };

        return [
            'case' => $case,
            'score' => $score,
            'level' => $level,
            'reasons' => $reasons ?: ['Tidak ada faktor risiko utama'],
        ];
    }
}
