<?php

namespace App\Http\Controllers;

use App\Exports\TestCaseResultsExport;
use App\Models\TestCase;
use App\Models\TestProject;
use App\Support\PeriodRange;
use App\Support\TestCaseFilters;
use App\Support\UatReportSummary;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class TestCaseExportController extends Controller
{
    public function index(Request $request): View
    {
        $period = $this->period($request);
        $date = $this->date($request);
        $range = PeriodRange::make($period, $date);
        $filters = TestCaseFilters::fromRequest($request);
        $filters['from'] = $range->start->toDateString();
        $filters['to'] = $range->end->toDateString();

        $query = TestCase::query()->filter($filters);

        return view('exports.index', [
            'period' => $period,
            'date' => $date,
            'range' => $range,
            'filters' => $filters,
            'previewCount' => (clone $query)->count(),
            'previewPassed' => (clone $query)->where('result', TestCase::RESULT_PASSED)->count(),
            'previewFailed' => (clone $query)->where('result', TestCase::RESULT_FAILED)->count(),
            'projects' => TestProject::orderBy('name')->get(),
            'modules' => TestCase::query()->whereNotNull('module')->distinct()->orderBy('module')->pluck('module'),
        ]);
    }

    public function download(Request $request)
    {
        [$cases, $range, $meta] = $this->report($request);

        $filename = 'hasil-test-case-'.$range->slug.'.xlsx';

        return Excel::download(new TestCaseResultsExport($cases, $meta), $filename);
    }

    public function downloadPdf(Request $request)
    {
        [$cases, $range, $meta] = $this->report($request);
        $signoff = $this->signoff($request);

        $pdf = Pdf::loadView('exports.pdf', [
            'cases' => $cases,
            'range' => $range,
            'meta' => $meta,
            'summary' => new UatReportSummary($cases),
            'signoff' => $signoff,
            'includeEvidence' => $request->boolean('include_evidence'),
        ])->setPaper('a4', 'landscape');

        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $dompdf->getCanvas()->page_text(
            700,
            560,
            'Halaman {PAGE_NUM} dari {PAGE_COUNT}',
            $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal'),
            7,
            [0.58, 0.64, 0.72],
        );

        $filename = 'laporan-uat-'.$range->slug.'.pdf';

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            $filename,
            ['Content-Type' => 'application/pdf'],
        );
    }

    /**
     * @return array<int, array{role: string, name: string, position: string}>|null
     */
    private function signoff(Request $request): ?array
    {
        if (! $request->boolean('include_signoff')) {
            return null;
        }

        return [
            [
                'role' => 'Disusun oleh',
                'name' => (string) ($request->input('signoff_prepared_by') ?: $request->user()->name),
                'position' => (string) $request->input('signoff_prepared_position', ''),
            ],
            [
                'role' => 'Diuji oleh',
                'name' => (string) $request->input('signoff_tested_by', ''),
                'position' => (string) $request->input('signoff_tested_position', ''),
            ],
            [
                'role' => 'Disetujui oleh',
                'name' => (string) $request->input('signoff_approved_by', ''),
                'position' => (string) $request->input('signoff_approved_position', ''),
            ],
        ];
    }

    /**
     * @return array{0: Collection<int, TestCase>, 1: PeriodRange, 2: array<string, string>}
     */
    private function report(Request $request): array
    {
        $period = $this->period($request);
        $date = $this->date($request);
        $range = PeriodRange::make($period, $date);
        $filters = TestCaseFilters::fromRequest($request);
        $filters['from'] = $range->start->toDateString();
        $filters['to'] = $range->end->toDateString();

        $cases = TestCase::query()
            ->with(['project', 'evidences'])
            ->filter($filters)
            ->orderBy('module')
            ->orderBy('no')
            ->get();

        $project = ! empty($filters['project_id'])
            ? TestProject::find($filters['project_id'])
            : TestProject::orderBy('id')->first();

        $meta = [
            'application' => $project?->application_name ?: ($project?->name ?? 'Semua Aplikasi'),
            'work_order' => $project?->work_order ?: '-',
            'environment' => $project?->environment ?: '-',
            'period_label' => $range->label,
            'exported_at' => Carbon::now()->format('d/m/Y H:i'),
            'exported_by' => $request->user()->name,
        ];

        return [$cases, $range, $meta];
    }

    private function period(Request $request): string
    {
        $period = (string) $request->query('period', 'daily');

        return array_key_exists($period, PeriodRange::PERIODS) ? $period : 'daily';
    }

    private function date(Request $request): Carbon
    {
        try {
            return $request->filled('date')
                ? Carbon::parse((string) $request->query('date'))
                : Carbon::today();
        } catch (\Throwable) {
            return Carbon::today();
        }
    }
}
