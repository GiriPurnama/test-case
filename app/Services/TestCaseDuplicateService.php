<?php

namespace App\Services;

use App\Models\TestCase;
use App\Models\TestCaseDuplicateIgnore;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Deteksi pasangan test case yang mirip berdasarkan modul, nama fungsi,
 * langkah uji, dan test ID.
 */
class TestCaseDuplicateService
{
    private const THRESHOLD = 55;

    private const MAX_CASES = 400;

    /**
     * @return Collection<int, array{a: TestCase, b: TestCase, score: int, reasons: array<int, string>}>
     */
    public function pairs(User $user, ?int $projectId = null): Collection
    {
        $cases = TestCase::query()
            ->visibleTo($user)
            ->with('project:id,name')
            ->when($projectId, fn ($query, $id) => $query->where('test_project_id', $id))
            ->orderBy('module')
            ->orderBy('no')
            ->orderBy('id')
            ->limit(self::MAX_CASES)
            ->get()
            ->values();

        if ($cases->count() < 2) {
            return collect();
        }

        $ids = $cases->pluck('id')->all();
        $ignored = TestCaseDuplicateIgnore::query()
            ->whereIn('test_case_a_id', $ids)
            ->whereIn('test_case_b_id', $ids)
            ->get()
            ->mapWithKeys(fn (TestCaseDuplicateIgnore $row) => [
                min($row->test_case_a_id, $row->test_case_b_id).':'.max($row->test_case_a_id, $row->test_case_b_id) => true,
            ]);

        $pairs = collect();
        $count = $cases->count();

        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $a = $cases[$i];
                $b = $cases[$j];
                $key = min($a->id, $b->id).':'.max($a->id, $b->id);

                if ($ignored->has($key)) {
                    continue;
                }

                [$score, $reasons] = $this->compare($a, $b);

                if ($score >= self::THRESHOLD) {
                    $pairs->push([
                        'a' => $a,
                        'b' => $b,
                        'score' => $score,
                        'reasons' => $reasons ?: ['Konten test case mirip'],
                    ]);
                }
            }
        }

        return $pairs->sortByDesc('score')->take(100)->values();
    }

    /**
     * @return array{0: int, 1: array<int, string>}
     */
    public function compare(TestCase $a, TestCase $b): array
    {
        $funcA = $this->clean($a->function_name ?: $a->module);
        $funcB = $this->clean($b->function_name ?: $b->module);
        $modA = $this->clean($a->module);
        $modB = $this->clean($b->module);
        $scriptA = $this->clean(Str::limit((string) $a->script_test, 2000, ''));
        $scriptB = $this->clean(Str::limit((string) $b->script_test, 2000, ''));
        $idA = $this->clean($a->test_id);
        $idB = $this->clean($b->test_id);

        $func = $this->percent($funcA, $funcB);
        $mod = $modA !== '' && $modA === $modB ? 100 : $this->percent($modA, $modB);
        $script = $this->percent($scriptA, $scriptB);
        $testId = $idA !== '' && $idA === $idB ? 100 : $this->percent($idA, $idB);

        $score = (int) round($func * 0.45 + $mod * 0.15 + $script * 0.35 + $testId * 0.05);
        $reasons = [];

        if ($func >= 70) {
            $reasons[] = 'Nama fungsi mirip ('.$func.'%)';
        }
        if ($mod >= 85) {
            $reasons[] = 'Modul sama';
        }
        if ($script >= 70) {
            $reasons[] = 'Langkah uji mirip ('.$script.'%)';
        }
        if ($idA !== '' && $idA === $idB) {
            $reasons[] = 'Test ID sama';
        }

        return [min(100, $score), $reasons];
    }

    private function clean(?string $text): string
    {
        $value = Str::lower(trim((string) $text));
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;

        return trim($value);
    }

    private function percent(string $a, string $b): int
    {
        if ($a === '' || $b === '') {
            return 0;
        }
        if ($a === $b) {
            return 100;
        }

        similar_text($a, $b, $percent);

        return (int) round($percent);
    }
}
