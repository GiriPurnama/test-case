<?php

namespace App\Support;

use App\Models\TestCase;
use Illuminate\Support\Collection;

class UatReportSummary
{
    /**
     * @param  Collection<int, TestCase>  $cases
     */
    public function __construct(private readonly Collection $cases) {}

    public function total(): int
    {
        return $this->cases->count();
    }

    public function count(string $result): int
    {
        return (int) $this->cases->where('result', $result)->count();
    }

    public function executed(): int
    {
        return $this->count(TestCase::RESULT_PASSED)
            + $this->count(TestCase::RESULT_FAILED)
            + $this->count(TestCase::RESULT_BLOCKED);
    }

    public function passRate(): float
    {
        $executed = $this->executed();

        return $executed > 0 ? round($this->count(TestCase::RESULT_PASSED) / $executed * 100, 1) : 0.0;
    }

    /**
     * @return array<int, array{label: string, total: int, passed: int, failed: int, blocked: int, not_run: int}>
     */
    public function byModule(): array
    {
        return $this->groupBy(fn (TestCase $case) => $case->module ?: 'Tanpa Modul');
    }

    /**
     * @return array<int, array{label: string, total: int, passed: int, failed: int, blocked: int, not_run: int}>
     */
    public function byType(): array
    {
        return $this->groupBy(fn (TestCase $case) => $case->type ?: '-');
    }

    /**
     * @return array<int, array{label: string, total: int, passed: int, failed: int, blocked: int, not_run: int}>
     */
    private function groupBy(callable $callback): array
    {
        return $this->cases
            ->groupBy($callback)
            ->map(fn (Collection $cases, string $label) => [
                'label' => $label,
                'total' => $cases->count(),
                'passed' => (int) $cases->where('result', TestCase::RESULT_PASSED)->count(),
                'failed' => (int) $cases->where('result', TestCase::RESULT_FAILED)->count(),
                'blocked' => (int) $cases->where('result', TestCase::RESULT_BLOCKED)->count(),
                'not_run' => (int) $cases->where('result', TestCase::RESULT_NOT_RUN)->count(),
            ])
            ->values()
            ->all();
    }
}
