<?php

namespace App\Services;

use App\Exports\ManualGuidePptx;
use App\Models\ManualGuideExport;
use App\Models\TestCase;
use App\Models\TestCaseEvidence;
use App\Models\TestProject;
use App\Models\UatFinding;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ManualGuideGenerator
{
    public function __construct(
        private readonly ManualGuidePptx $pptx,
        private readonly MiniMaxClient $minimax,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function generate(User $user, array $data): ManualGuideExport
    {
        $selectedEvidence = collect($data['evidence'] ?? [])->map(fn ($ids) => array_map('intval', (array) $ids));

        $cases = TestCase::query()
            ->with(['project', 'evidences', 'steps', 'findings.assignee'])
            ->whereIn('id', $data['ids'] ?? [])
            ->where(function ($query) use ($user) {
                $query->whereNull('test_project_id')
                    ->orWhereHas('project', fn ($project) => $project->visibleTo($user));
            })
            ->orderBy('module')
            ->orderBy('no')
            ->get()
            ->map(function (TestCase $case) use ($selectedEvidence) {
                $chosen = $selectedEvidence->get($case->id);

                $case->setRelation(
                    'evidences',
                    $case->evidences
                        ->filter(fn (TestCaseEvidence $evidence) => $evidence->isImage())
                        ->when($chosen !== null, fn (Collection $evidences) => $evidences->whereIn('id', $chosen))
                        ->values(),
                );

                return $case;
            })
            ->filter(fn (TestCase $case) => $case->evidences->isNotEmpty())
            ->values();

        if (! empty($data['export_modules']) && is_array($data['export_modules'])) {
            $cases = $cases->filter(fn (TestCase $case) => in_array($case->module ?: 'Tanpa Modul', $data['export_modules'], true))->values();
        }

        if ($cases->isEmpty()) {
            throw new \RuntimeException('Tidak ada test case dengan screenshot pada permintaan ini.');
        }

        $options = [
            'include_checklist' => (bool) ($data['include_checklist'] ?? true),
            'include_notes' => (bool) ($data['include_notes'] ?? true),
            'include_findings' => (bool) ($data['include_findings'] ?? true),
            'split' => (bool) ($data['split'] ?? false),
            'with_qr' => (bool) ($data['with_qr'] ?? false),
        ];

        $meta = $this->meta($cases, $data, $user);
        $aiSteps = [];

        if (($data['narration'] ?? 'standard') === 'ai' && $this->minimax->isConfigured()) {
            foreach ($cases as $case) {
                $aiSteps[$case->id] = $this->minimax->manualSteps($case);
            }
        }

        $shareToken = null;
        $shareExpiresAt = null;

        if ($options['with_qr']) {
            $shareToken = Str::random(48);
            $shareExpiresAt = now()->addDays(30);
            $meta['share_url'] = route('manual-guide.shared', $shareToken);
        }

        $findingSummary = $options['include_findings'] ? $this->findingSummary($cases) : [];
        $format = $data['format'] ?? 'pdf';

        if ($options['split']) {
            $contents = $this->splitContents($cases, $meta, $aiSteps, $findingSummary, $options + ['format' => $format]);
            $extension = 'zip';
            $fileName = Str::slug($meta['title']).'-per-modul.zip';
        } else {
            $contents = $format === 'pdf'
                ? $this->pdfContents($cases, $meta, $aiSteps, $findingSummary, $options)
                : $this->pptxContents($cases, $meta, $aiSteps, $findingSummary, $options);
            $extension = $format;
            $fileName = Str::slug($meta['title']).'.'.$format;
        }

        $storagePath = 'manual-guides/'.Str::uuid().'.'.$extension;
        Storage::disk('local')->put($storagePath, $contents);

        $stepCount = $format === 'pdf'
            ? count($this->steps($cases)[0])
            : $cases->sum(fn (TestCase $case) => $case->evidences->count());

        return ManualGuideExport::create([
            'user_id' => $user->id,
            'title' => $meta['title'],
            'version' => $data['version'] ?? null,
            'status' => $data['status'] ?? 'draft',
            'change_note' => $data['change_note'] ?? null,
            'format' => $extension,
            'narration' => $data['narration'] ?? 'standard',
            'case_count' => $cases->count(),
            'step_count' => $stepCount,
            'file_path' => $storagePath,
            'file_name' => $fileName,
            'share_token' => $shareToken,
            'share_expires_at' => $shareExpiresAt,
            'filters' => [
                'ids' => $data['ids'] ?? [],
                'title' => $meta['title'],
                'subtitle' => $meta['subtitle'],
                'project_id' => $data['project_id'] ?? null,
                'format' => $format,
                'narration' => $data['narration'] ?? 'standard',
                'evidence' => $data['evidence'] ?? [],
                'include_checklist' => $options['include_checklist'],
                'include_notes' => $options['include_notes'],
                'include_findings' => $options['include_findings'],
                'split' => $options['split'],
                'with_qr' => $options['with_qr'],
            ],
        ]);
    }

    /**
     * @param  Collection<int, TestCase>  $cases
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function meta(Collection $cases, array $data, User $user): array
    {
        $project = ! empty($data['project_id'])
            ? TestProject::find($data['project_id'])
            : $cases->first()?->project;

        $dates = $cases->pluck('test_date')->filter()->sort();
        $application = $project?->application_name ?: ($project?->name ?? 'Semua Aplikasi');

        return [
            'title' => trim((string) ($data['title'] ?? '')) ?: 'Manual Guide - '.$application,
            'subtitle' => trim((string) ($data['subtitle'] ?? '')) ?: 'Panduan langkah demi langkah berdasarkan hasil UAT',
            'application' => $application,
            'work_order' => $project?->work_order ?: '-',
            'environment' => $project?->environment ?: '-',
            'period_label' => $dates->isEmpty() ? '-' : $dates->first()->format('d/m/Y').' - '.$dates->last()->format('d/m/Y'),
            'generated_at' => Carbon::now()->format('d/m/Y H:i'),
            'generated_by' => $user->name,
            'cover_color' => $project?->coverColor() ?? '#1E3A5F',
            'logo_src' => $project?->logo_path ? str_replace('\\', '/', Storage::disk('local')->path($project->logo_path)) : null,
            'logo_path' => $project?->logo_path ? Storage::disk('local')->path($project->logo_path) : null,
        ];
    }

    /**
     * @param  Collection<int, TestCase>  $cases
     * @param  array<string, mixed>  $meta
     * @param  array<int, string>  $aiSteps
     * @param  array<string, bool>  $options
     */
    private function pdfContents(Collection $cases, array $meta, array $aiSteps, array $findingSummary, array $options): string
    {
        [$steps, $toc] = $this->steps($cases);

        $pdf = Pdf::loadView('manual-guide.pdf', [
            'cases' => $cases,
            'steps' => $steps,
            'toc' => $toc,
            'meta' => $meta,
            'aiSteps' => $aiSteps,
            'useAi' => ! empty($aiSteps),
            'findingSummary' => $findingSummary,
            'options' => $options,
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

        return $pdf->output();
    }

    /**
     * @param  Collection<int, TestCase>  $cases
     * @param  array<string, mixed>  $meta
     * @param  array<int, string>  $aiSteps
     * @param  array<string, bool>  $options
     */
    private function pptxContents(Collection $cases, array $meta, array $aiSteps, array $findingSummary, array $options): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'manual-guide-').'.pptx';
        $this->pptx->save($cases, $meta, $tempPath, $aiSteps, $findingSummary, $options);
        $contents = (string) file_get_contents($tempPath);
        @unlink($tempPath);

        return $contents;
    }

    /**
     * @param  Collection<int, TestCase>  $cases
     * @param  array<string, mixed>  $meta
     * @param  array<int, string>  $aiSteps
     * @param  array<string, bool>  $options
     */
    private function splitContents(Collection $cases, array $meta, array $aiSteps, array $findingSummary, array $options): string
    {
        $tempZip = tempnam(sys_get_temp_dir(), 'manual-guide-').'.zip';
        $zip = new \ZipArchive;
        $zip->open($tempZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);

        $format = $options['format'] ?? 'pdf';

        foreach ($cases->groupBy(fn (TestCase $case) => $case->module ?: 'Tanpa Modul') as $module => $moduleCases) {
            $moduleCases = $moduleCases->values();
            $moduleMeta = $meta;
            $moduleMeta['title'] = $meta['title'].' - '.$module;
            $summary = $options['include_findings'] ? $this->findingSummary($moduleCases) : [];

            $contents = $format === 'pdf'
                ? $this->pdfContents($moduleCases, $moduleMeta, $aiSteps, $summary, $options)
                : $this->pptxContents($moduleCases, $moduleMeta, $aiSteps, $summary, $options);

            $zip->addFromString(Str::slug((string) $module).'.'.$format, $contents);
        }

        $zip->close();
        $contents = (string) file_get_contents($tempZip);
        @unlink($tempZip);

        return $contents;
    }

    /**
     * @param  Collection<int, TestCase>  $cases
     * @return array<int, array<string, mixed>>
     */
    private function findingSummary(Collection $cases): array
    {
        $modules = $cases->mapWithKeys(fn (TestCase $case) => [$case->id => $case->module ?: 'Tanpa Modul']);

        return UatFinding::query()
            ->with(['assignee'])
            ->whereIn('test_case_id', $cases->pluck('id'))
            ->get()
            ->groupBy(fn (UatFinding $finding) => $modules[$finding->test_case_id] ?? 'Tanpa Modul')
            ->map(fn (Collection $group, string $module) => [
                'module' => $module,
                'total' => $group->count(),
                'open' => $group->filter->isOpen()->count(),
                'selesai' => $group->reject(fn (UatFinding $finding) => $finding->isOpen())->count(),
                'items' => $group->map(fn (UatFinding $finding) => [
                    'title' => $finding->title,
                    'severity' => $finding->severityLabel(),
                    'status' => $finding->statusLabel(),
                    'assignee' => $finding->assignee?->name ?? '—',
                    'due_date' => $finding->due_date?->format('d/m/Y'),
                    'is_open' => $finding->isOpen(),
                ])->values()->all(),
            ])
            ->values()
            ->all();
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
            foreach ($case->evidences as $index => $evidence) {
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
                    'image_count' => $case->evidences->count(),
                ];

                $module = $case->module ?: 'Tanpa Modul';

                if (! isset($toc[$module])) {
                    $toc[$module] = ['module' => $module, 'cases' => 0, 'steps' => 0, 'first_step' => $number];
                }

                $toc[$module]['steps']++;
            }

            $module = $case->module ?: 'Tanpa Modul';
            $toc[$module]['cases'] = ($toc[$module]['cases'] ?? 0) + 1;
        }

        return [$steps, array_values($toc)];
    }
}
