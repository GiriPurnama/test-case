<?php

namespace App\Http\Controllers;

use App\Services\QualityMetricsService;
use Illuminate\View\View;

class QualityReportController extends Controller
{
    public function index(QualityMetricsService $metrics): View
    {
        return view('reports.quality', [
            'metrics' => $metrics->summary(),
        ]);
    }
}
