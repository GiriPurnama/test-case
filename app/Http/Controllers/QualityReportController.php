<?php

namespace App\Http\Controllers;

use App\Services\QualityMetricsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QualityReportController extends Controller
{
    public function index(Request $request, QualityMetricsService $metrics): View
    {
        return view('reports.quality', [
            'metrics' => $metrics->summary($request->user()),
        ]);
    }
}
