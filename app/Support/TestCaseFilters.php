<?php

namespace App\Support;

use App\Models\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class TestCaseFilters
{
    /**
     * @return array{from: ?string, to: ?string, project_id: ?int, type: ?string, result: ?string, module: ?string, q: ?string}
     */
    public static function fromRequest(Request $request, bool $defaultRange = false): array
    {
        $from = self::date($request->query('from'));
        $to = self::date($request->query('to'));

        if ($defaultRange && ! $from && ! $to) {
            $from = Carbon::today()->startOfMonth()->toDateString();
            $to = Carbon::today()->toDateString();
        }

        $type = $request->query('type');
        $result = $request->query('result');

        return [
            'from' => $from,
            'to' => $to,
            'project_id' => $request->filled('project_id') ? (int) $request->query('project_id') : null,
            'type' => in_array($type, TestCase::TYPES, true) ? $type : null,
            'result' => in_array($result, TestCase::RESULTS, true) ? $result : null,
            'module' => $request->filled('module') ? (string) $request->query('module') : null,
            'q' => $request->filled('q') ? trim((string) $request->query('q')) : null,
        ];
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
