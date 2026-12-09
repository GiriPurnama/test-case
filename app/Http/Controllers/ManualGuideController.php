<?php

namespace App\Http\Controllers;

use App\Exports\ManualGuidePptx;
use App\Models\TestCase;
use App\Models\TestCaseEvidence;
use App\Models\TestProject;
use App\Services\MiniMaxClient;
use App\Support\TestCaseFilters;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ManualGuideController extends Controller
{
    public function index(Request $request, MiniMaxClient $minimax): View
    {
        $filters = TestCaseFilters::fromRequest($request);

        if (! $request->has('result')) {
            $filters['result'] = TestCase::RESULT_PASSED;
        }

        return view('manual-guide.index', [
            'cases' => $this->eligibleCases($filters),
            'filters' => $filters,
            'result' => (string) $request->query('result', TestCase::RESULT_PASSED),
            'projects' => TestProject::orderBy('name')->get(),
            'modules' => TestCase::query()->whereNotNull('module')->distinct()->orderBy('module')->pluck('module'),
            'aiReady' => $minimax->isConfigured(),
        ]);
    }

    public function download(Request $request, ManualGuidePptx $pptx, MiniMaxClient $minimax)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:300'],
            'ids.*' => ['integer', 'exists:test_cases,id'],
            'format' => ['required', Rule::in(['pdf', 'pptx'])],
            'narration' => ['nullable', Rule::in(['standard', 'ai'])],
            'title' => ['nullable', 'string', 'max:150'],
            'subtitle' => ['nullable', 'string', 'max:200'],
            'project_id' => ['nullable', 'integer', 'exists:test_projects,id'],
        ], [
            'ids.required' => 'Pilih minimal satu test case yang memiliki screenshot.',
            'ids.min' => 'Pilih minimal satu test case yang memiliki screenshot.',
        ]);

        $cases = TestCase::query()
            ->with(['project', 'evidences', 'steps'])
            ->whereIn('id', $data['ids'])
            ->orderBy('module')
            ->orderBy('no')
            ->get()
            ->map(function (TestCase $case) {
                $case->setRelation(
                    'evidences',
                    $case->evidences->filter(fn (TestCaseEvidence $evidence) => $evidence->isImage())->values(),
                );

                return $case;
            })
            ->filter(fn (TestCase $case) => $case->evidences->isNotEmpty())
            ->values();

        if ($cases->isEmpty()) {
            return back()->withInput()->withErrors([
                'ids' => 'Test case yang dipilih belum memiliki screenshot (file gambar evidence).',
            ]);
        }

        $useAi = ($data['narration'] ?? 'standard') === 'ai';
        $aiSteps = [];

        if ($useAi) {
            if (! $minimax->isConfigured()) {
                return back()->withInput()->withErrors([
                    'ai' => 'Narasi AI memerlukan MINIMAX_API_KEY pada .env. Isi key terlebih dahulu atau pilih narasi standar.',
                ]);
            }

            foreach ($cases as $case) {
                try {
                    $aiSteps[$case->id] = $minimax->manualSteps($case);
                } catch (\Throwable $exception) {
                    return back()->withInput()->withErrors([
                        'ai' => 'Gagal membuat narasi AI untuk '.$case->test_id.': '.$exception->getMessage(),
                    ]);
                }
            }
        }

        $meta = $this->meta($request, $cases, $data);

        if ($data['format'] === 'pptx') {
            $path = tempnam(sys_get_temp_dir(), 'manual-guide-').'.pptx';

            $pptx->save($cases, $meta, $path, $aiSteps);

            return response()
                ->download($path, Str::slug($meta['title']).'.pptx', [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                ])
                ->deleteFileAfterSend(true);
        }

        [$steps, $toc] = $this->steps($cases);

        $pdf = Pdf::loadView('manual-guide.pdf', [
            'cases' => $cases,
            'steps' => $steps,
            'toc' => $toc,
            'meta' => $meta,
            'aiSteps' => $aiSteps,
            'useAi' => $useAi,
        ])->setPaper('a4', 'portrait');

        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $dompdf->getCanvas()->page_text(
            430,
            805,
            'Halaman {PAGE_NUM} dari {PAGE_COUNT}',
            $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal'),
            7,
            [0.58, 0.64, 0.72],
        );

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            Str::slug($meta['title']).'.pdf',
            ['Content-Type' => 'application/pdf'],
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, TestCase>
     */
    private function eligibleCases(array $filters): Collection
    {
        return TestCase::query()
            ->with(['project', 'evidences', 'steps'])
            ->filter($filters)
            ->orderBy('module')
            ->orderBy('no')
            ->get()
            ->filter(fn (TestCase $case) => $case->evidences->contains(fn (TestCaseEvidence $evidence) => $evidence->isImage()))
            ->values();
    }

    /**
     * @param  Collection<int, TestCase>  $cases
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function meta(Request $request, Collection $cases, array $data): array
    {
        $project = ! empty($data['project_id'])
            ? TestProject::find($data['project_id'])
            : $cases->first()?->project;

        $dates = $cases->pluck('test_date')->filter()->sort();

        $period = $dates->isEmpty()
            ? '-'
            : $dates->first()->format('d/m/Y').' - '.$dates->last()->format('d/m/Y');

        $application = $project?->application_name ?: ($project?->name ?? 'Semua Aplikasi');

        return [
            'title' => trim((string) ($data['title'] ?? '')) ?: 'Manual Guide - '.$application,
            'subtitle' => trim((string) ($data['subtitle'] ?? '')) ?: 'Panduan langkah demi langkah berdasarkan hasil UAT',
            'application' => $application,
            'work_order' => $project?->work_order ?: '-',
            'environment' => $project?->environment ?: '-',
            'period_label' => $period,
            'generated_at' => Carbon::now()->format('d/m/Y H:i'),
            'generated_by' => $request->user()->name,
            'cover_color' => $project?->coverColor() ?? '#1E3A5F',
            'logo_src' => $project?->logo_path
                ? str_replace('\\', '/', Storage::disk('local')->path($project->logo_path))
                : null,
            'logo_path' => $project?->logo_path
                ? Storage::disk('local')->path($project->logo_path)
                : null,
        ];
    }

    /**
     * @param  Collection<int, TestCase>  $cases
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>}
     */
    private function steps(Collection $cases): array
    {
        $steps = [];
        $toc = [];
        $number = 0;

        foreach ($cases as $case) {
            $images = $case->evidences;
            $imageCount = $images->count();

            foreach ($images as $index => $evidence) {
                $number++;
                $absolutePath = Storage::disk('local')->path($evidence->path);
                [$width, $height] = @getimagesize($absolutePath) ?: [16, 9];

                $scale = min(640 / max(1, $width), 430 / max(1, $height), 1);

                $steps[] = [
                    'number' => $number,
                    'case' => $case,
                    'case_steps' => $case->steps->map(fn ($caseStep) => [
                        'position' => $caseStep->position,
                        'step' => $caseStep->step,
                        'expected' => $caseStep->expected,
                        'status' => $caseStep->status,
                        'status_label' => $caseStep->statusLabel(),
                    ])->all(),
                    'evidence' => $evidence,
                    'path' => $absolutePath,
                    'src' => str_replace('\\', '/', $absolutePath),
                    'width' => (int) round($width * $scale),
                    'height' => (int) round($height * $scale),
                    'image_index' => $index + 1,
                    'image_count' => count($images),
                ];

                $module = $case->module ?: 'Tanpa Modul';

                if (! isset($toc[$module])) {
                    $toc[$module] = [
                        'module' => $module,
                        'cases' => 0,
                        'steps' => 0,
                        'first_step' => $number,
                    ];
                }

                $toc[$module]['steps']++;
            }

            $module = $case->module ?: 'Tanpa Modul';
            $toc[$module]['cases'] = ($toc[$module]['cases'] ?? 0) + 1;
        }

        return [$steps, array_values($toc)];
    }
}
