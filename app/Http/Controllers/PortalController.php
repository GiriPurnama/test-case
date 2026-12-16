<?php

namespace App\Http\Controllers;

use App\Models\TestCase;
use App\Models\UatCycle;
use App\Models\UatFinding;
use App\Services\QualityMetricsService;
use Illuminate\View\View;

class PortalController extends Controller
{
    public function index(QualityMetricsService $metrics): View
    {
        $cycles = UatCycle::query()
            ->withCount('testCases')
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(function (UatCycle $cycle) {
                $cycle->gate = $cycle->gateStatus();
                $cycle->passed = $cycle->testCases()->where('result', TestCase::RESULT_PASSED)->count();
                $cycle->failed_count = $cycle->testCases()->where('result', TestCase::RESULT_FAILED)->count();

                return $cycle;
            });

        return view('reports.portal', [
            'metrics' => $metrics->summary(),
            'cycles' => $cycles,
            'openFindings' => UatFinding::query()->whereIn('status', UatFinding::OPEN_STATUSES)->latest()->limit(10)->get(),
        ]);
    }
}
