<?php

namespace App\Http\Controllers;

use App\Exports\TestCaseResultsExport;
use App\Models\ModuleApproval;
use App\Models\TestCase;
use App\Models\TestProject;
use App\Support\PeriodRange;
use App\Support\TestCaseFilters;
use App\Support\UatReportSummary;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class TestCaseExportController extends Controller
{
    public function index(Request $request): View
    {
        $period = $this->period($request);
        $date = $this->date($request);
        $range = PeriodRange::make($period, $date);
        $filters = $this->filters($request, $range);

        $query = TestCase::query()->visibleTo($request->user())->filter($filters);

        return view('exports.index', [
            'period' => $period,
            'date' => $date,
            'range' => $range,
            'filters' => $filters,
            'previewCount' => (clone $query)->count(),
            'previewPassed' => (clone $query)->where('result', TestCase::RESULT_PASSED)->count(),
            'previewFailed' => (clone $query)->where('result', TestCase::RESULT_FAILED)->count(),
            'previewCases' => (clone $query)->ordered()->limit(25)->get(),
            'projects' => TestProject::query()->visibleTo($request->user())->orderBy('name')->get(),
            'modules' => TestCase::query()->visibleTo($request->user())->whereNotNull('module')->distinct()->orderBy('module')->pluck('module'),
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
        [$cases, $range, $meta, $project] = $this->report($request);
        $signoff = $this->signoff($request, $project);

        $pdf = Pdf::loadView('exports.pdf', [
            'cases' => $cases,
            'range' => $range,
            'meta' => $meta,
            'summary' => new UatReportSummary($cases),
            'signoff' => $signoff,
            'approvals' => ModuleApproval::query()
                ->with('project')
                ->when($project, fn ($query) => $query->where('test_project_id', $project->id))
                ->orderBy('module')
                ->get(),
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

        if ($request->boolean('inline')) {
            return response()->stream(fn () => print ($pdf->output()), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
            ]);
        }

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            $filename,
            ['Content-Type' => 'application/pdf'],
        );
    }

    /**
     * @return array<int, array{role: string, name: string, position: string}>|null
     */
    private function signoff(Request $request, ?TestProject $project): ?array
    {
        if (! $request->boolean('include_signoff')) {
            return null;
        }

        return [
            [
                'role' => 'Disusun oleh',
                'name' => (string) ($request->input('signoff_prepared_by') ?: $project?->signoffPerson('prepared', 'name') ?: $request->user()->name),
                'position' => (string) ($request->input('signoff_prepared_position') ?: $project?->signoffPerson('prepared', 'position') ?: ''),
            ],
            [
                'role' => 'Diuji oleh',
                'name' => (string) ($request->input('signoff_tested_by') ?: $project?->signoffPerson('tested', 'name') ?: ''),
                'position' => (string) ($request->input('signoff_tested_position') ?: $project?->signoffPerson('tested', 'position') ?: ''),
            ],
            [
                'role' => 'Disetujui oleh',
                'name' => (string) ($request->input('signoff_approved_by') ?: $project?->signoffPerson('approved', 'name') ?: ''),
                'position' => (string) ($request->input('signoff_approved_position') ?: $project?->signoffPerson('approved', 'position') ?: ''),
            ],
        ];
    }

    /**
     * Filter laporan. Rentang tanggal ditentukan oleh periode laporan,
     * kecuali periode "Semua Periode" yang tidak membatasi tanggal.
     *
     * @return array<string, mixed>
     */
    private function filters(Request $request, PeriodRange $range): array
    {
        $filters = TestCaseFilters::fromRequest($request);

        if ($range->hasRange()) {
            $filters['from'] = $range->start->toDateString();
            $filters['to'] = $range->end->toDateString();
        } else {
            $filters['from'] = null;
            $filters['to'] = null;
        }

        return $filters;
    }

    /**
     * @return array{0: Collection<int, TestCase>, 1: PeriodRange, 2: array<string, string>, 3: ?TestProject}
     */
    private function report(Request $request): array
    {
        $period = $this->period($request);
        $date = $this->date($request);
        $range = PeriodRange::make($period, $date);
        $filters = $this->filters($request, $range);

        $cases = TestCase::query()
            ->visibleTo($request->user())
            ->with(['project', 'evidences'])
            ->filter($filters)
            ->orderBy('module')
            ->orderBy('no')
            ->get();

        $project = ! empty($filters['project_id'])
            ? TestProject::query()->visibleTo($request->user())->find($filters['project_id'])
            : TestProject::query()->visibleTo($request->user())->orderBy('id')->first();

        $meta = [
            'application' => $project?->application_name ?: ($project?->name ?? 'Semua Aplikasi'),
            'work_order' => $project?->work_order ?: '-',
            'environment' => $project?->environment ?: '-',
            'period_label' => $range->label,
            'exported_at' => Carbon::now()->format('d/m/Y H:i'),
            'exported_by' => $request->user()->name,
            'cover_color' => $project?->coverColor() ?? '#1E3A5F',
            'logo_src' => $project?->logo_path
                ? str_replace('\\', '/', Storage::disk('local')->path($project->logo_path))
                : null,
        ];

        return [$cases, $range, $meta, $project];
    }

    private function period(Request $request): string
    {
        $period = (string) $request->query('period', 'all');

        return array_key_exists($period, PeriodRange::PERIODS) ? $period : 'all';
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
