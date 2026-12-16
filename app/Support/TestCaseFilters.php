<?php

namespace App\Support;

use App\Models\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class TestCaseFilters
{
    /**
     * @return array{from: ?string, to: ?string, project_id: ?int, type: ?string, result: ?string, module: ?string, q: ?string, tester_id: ?int, tag: ?string, cycle_id: ?int, requirement_id: ?int, finding: ?string}
     */
    public static function fromRequest(Request $request, bool $defaultRange = false): array
    {
        return self::fromArray($request->input(), $defaultRange);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array{from: ?string, to: ?string, project_id: ?int, type: ?string, result: ?string, module: ?string, q: ?string, tester_id: ?int, tag: ?string, cycle_id: ?int, requirement_id: ?int, finding: ?string}
     */
    public static function fromArray(array $values, bool $defaultRange = false): array
    {
        $from = self::date($values['from'] ?? null);
        $to = self::date($values['to'] ?? null);

        if ($defaultRange && ! $from && ! $to) {
            $from = Carbon::today()->startOfMonth()->toDateString();
            $to = Carbon::today()->toDateString();
        }

        $type = $values['type'] ?? null;
        $result = $values['result'] ?? null;
        $finding = $values['finding'] ?? null;

        return [
            'from' => $from,
            'to' => $to,
            'project_id' => self::filled($values['project_id'] ?? null) ? (int) $values['project_id'] : null,
            'type' => in_array($type, TestCase::TYPES, true) ? $type : null,
            'result' => in_array($result, TestCase::RESULTS, true) ? $result : null,
            'module' => self::filled($values['module'] ?? null) ? (string) $values['module'] : null,
            'q' => self::filled($values['q'] ?? null) ? trim((string) $values['q']) : null,
            'tester_id' => self::filled($values['tester_id'] ?? null) ? (int) $values['tester_id'] : null,
            'tag' => self::filled($values['tag'] ?? null) ? (string) $values['tag'] : null,
            'cycle_id' => self::filled($values['cycle_id'] ?? null) ? (int) $values['cycle_id'] : null,
            'requirement_id' => self::filled($values['requirement_id'] ?? null) ? (int) $values['requirement_id'] : null,
            'finding' => in_array($finding, ['ada', 'tidak'], true) ? $finding : null,
            'regression' => self::filled($values['regression'] ?? null) && (string) $values['regression'] === '1' ? '1' : null,
            'risk_level' => self::filled($values['risk_level'] ?? null) ? (string) $values['risk_level'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public static function only(array $filters, array $keys): array
    {
        return array_intersect_key($filters, array_flip($keys));
    }

    private static function filled(mixed $value): bool
    {
        return $value !== null && $value !== '' && $value !== [];
    }

    private static function date(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
