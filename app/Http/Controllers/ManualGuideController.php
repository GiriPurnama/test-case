<?php

namespace App\Http\Controllers;

use App\Exports\ManualGuidePptx;
use App\Jobs\GenerateManualGuide;
use App\Models\ManualGuideExport;
use App\Models\ManualGuideExportLog;
use App\Models\TestCase;
use App\Models\TestCaseEvidence;
use App\Models\TestProject;
use App\Models\UatFinding;
use App\Models\User;
use App\Services\ChatNotifier;
use App\Services\MiniMaxClient;
use App\Services\NotificationService;
use App\Support\TestCaseFilters;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ManualGuideController extends Controller
{
    public function index(Request $request, MiniMaxClient $minimax): View
    {
        $filters = TestCaseFilters::fromRequest($request);

        if (! $request->has('result')) {
            $filters['result'] = TestCase::RESULT_PASSED;
        }

        $project = ! empty($filters['project_id']) ? TestProject::find($filters['project_id']) : null;

        return view('manual-guide.index', [
            'cases' => $this->eligibleCases($filters, $request),
            'filters' => $filters,
            'result' => (string) $request->query('result', TestCase::RESULT_PASSED),
            'projects' => TestProject::query()->visibleTo($request->user())->orderBy('name')->get(),
            'modules' => TestCase::query()->visibleTo($request->user())->whereNotNull('module')->distinct()->orderBy('module')->pluck('module'),
            'aiReady' => $minimax->isConfigured(),
            'guideDefaults' => [
                'title' => $project?->guide_title,
                'subtitle' => $project?->guide_subtitle,
                'format' => $project?->guideOption('format', 'pdf') ?? 'pdf',
                'narration' => $project?->guideOption('narration', 'standard') ?? 'standard',
                'include_checklist' => (bool) ($project?->guideOption('include_checklist', true) ?? true),
                'include_notes' => (bool) ($project?->guideOption('include_notes', true) ?? true),
                'include_findings' => (bool) ($project?->guideOption('include_findings', true) ?? true),
            ],
        ]);
    }

    public function history(Request $request): View
    {
        $exportsQuery = ManualGuideExport::query()
            ->with(['user', 'approver', 'logs.user'])
            ->when(! $request->user()->isAdmin(), fn ($query) => $query->where('user_id', $request->user()->id))
            ->latest();

        return view('manual-guide.history', [
            'exports' => $exportsQuery->paginate(15),
            'allExports' => ManualGuideExport::query()
                ->when(! $request->user()->isAdmin(), fn ($query) => $query->where('user_id', $request->user()->id))
                ->orderByDesc('id')
                ->limit(100)
                ->get(['id', 'title', 'version', 'created_at']),
        ]);
    }

    public function downloadHistory(Request $request, ManualGuideExport $export)
    {
        $this->authorizeExport($request, $export);
        abort_unless(Storage::disk('local')->exists($export->file_path), 404);

        $this->logExport($export, ManualGuideExportLog::ACTION_DOWNLOAD, $request->user(), $request->ip());

        return Storage::disk('local')->download($export->file_path, $export->file_name);
    }

    public function destroyHistory(Request $request, ManualGuideExport $export): RedirectResponse
    {
        $this->authorizeExport($request, $export);

        Storage::disk('local')->delete($export->file_path);
        $export->delete();

        return redirect()->route('manual-guide.history')
            ->with('status', 'Riwayat export dihapus.');
    }

    public function updateHistory(Request $request, ManualGuideExport $export): RedirectResponse
    {
        $this->authorizeExport($request, $export);

        $data = $request->validate([
            'version' => ['nullable', 'string', 'max:30'],
            'status' => ['required', Rule::in(['draft', 'final'])],
            'change_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $export->update($data);

        return redirect()->route('manual-guide.history')
            ->with('status', 'Versi dan status export diperbarui.');
    }

    public function approveHistory(Request $request, ManualGuideExport $export, NotificationService $notifications, ChatNotifier $chat): RedirectResponse
    {
        $projectId = (int) ($export->filters['project_id'] ?? 0);
        $role = $projectId > 0 ? $request->user()->projectRole($projectId) : null;

        abort_unless($request->user()->isAdmin() || in_array($role, ['admin', 'approver'], true), 403);

        $project = $export->filters['project_id'] ?? null
            ? TestProject::find($export->filters['project_id'])
            : null;

        $export->update([
            'status' => 'final',
            'approved_by' => $request->user()->id,
            'approved_name' => $project?->signoffPerson('approved', 'name') ?: $request->user()->name,
            'approved_at' => now(),
        ]);

        $this->logExport($export, ManualGuideExportLog::ACTION_APPROVE, $request->user(), $request->ip());

        if ($export->user && $export->user_id !== $request->user()->id) {
            $notifications->notify(
                $export->user,
                'approval',
                'Manual guide disetujui: '.$export->title,
                'Status final oleh '.$export->approved_name,
                route('manual-guide.history'),
            );
        }

        $chat->guideApproved($export);

        return redirect()->route('manual-guide.history')
            ->with('status', 'Manual guide disetujui dan ditandai final.');
    }

    public function shareHistory(Request $request, ManualGuideExport $export): RedirectResponse
    {
        $this->authorizeExport($request, $export);

        $data = $request->validate([
            'expires_days' => ['required', 'integer', 'min:1', 'max:365'],
        ]);

        $export->update([
            'share_token' => $export->share_token ?: Str::random(48),
            'share_expires_at' => now()->addDays((int) $data['expires_days']),
            'share_expiry_notified_at' => null,
        ]);

        $this->logExport($export, ManualGuideExportLog::ACTION_SHARE, $request->user(), $request->ip());

        return redirect()->route('manual-guide.history')
            ->with('status', 'Link publik dibuat. Berlaku sampai '.$export->share_expires_at->format('d/m/Y H:i').'.');
    }

    public function unshareHistory(Request $request, ManualGuideExport $export): RedirectResponse
    {
        $this->authorizeExport($request, $export);

        $export->update([
            'share_token' => null,
            'share_expires_at' => null,
        ]);

        $this->logExport($export, ManualGuideExportLog::ACTION_UNSHARE, $request->user(), $request->ip());

        return redirect()->route('manual-guide.history')
            ->with('status', 'Link publik dicabut.');
    }

    public function reexport(Request $request, ManualGuideExport $export): RedirectResponse
    {
        $this->authorizeExport($request, $export);

        $filters = $export->filters ?? [];

        $this->logExport($export, ManualGuideExportLog::ACTION_REEXPORT, $request->user(), $request->ip());

        return redirect()->route('manual-guide.download', array_filter([
            'ids' => $filters['ids'] ?? null,
            'title' => $filters['title'] ?? $export->title,
            'subtitle' => $filters['subtitle'] ?? null,
            'project_id' => $filters['project_id'] ?? null,
            'format' => $filters['format'] ?? $export->format,
            'narration' => $filters['narration'] ?? $export->narration,
            'evidence' => $filters['evidence'] ?? null,
            'include_checklist' => $filters['include_checklist'] ?? 1,
            'include_notes' => $filters['include_notes'] ?? 1,
            'include_findings' => $filters['include_findings'] ?? 1,
            'split' => $filters['split'] ?? null,
            'with_qr' => $filters['with_qr'] ?? null,
            'version' => $export->version,
            'status' => $export->status,
            'change_note' => $export->change_note,
        ], fn ($value) => $value !== null && $value !== ''));
    }

    public function shared(string $token)
    {
        $export = ManualGuideExport::query()->where('share_token', $token)->firstOrFail();

        if (! $export->share_expires_at || $export->share_expires_at->isPast()) {
            abort(410, 'Link manual guide sudah kedaluwarsa.');
        }

        abort_unless(Storage::disk('local')->exists($export->file_path), 404);

        $export->increment('share_views');
        $this->logExport($export, ManualGuideExportLog::ACTION_SHARE_VIEW, null, request()->ip());

        $path = Storage::disk('local')->path($export->file_path);
        $mime = match ($export->format) {
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'zip' => 'application/zip',
            default => 'application/pdf',
        };

        return response()->file($path, ['Content-Type' => $mime]);
    }

    public function preview(Request $request): View
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:300'],
            'ids.*' => ['integer', 'exists:test_cases,id'],
            'format' => ['required', Rule::in(['pdf', 'pptx'])],
            'title' => ['nullable', 'string', 'max:150'],
            'subtitle' => ['nullable', 'string', 'max:200'],
            'project_id' => ['nullable', 'integer', 'exists:test_projects,id'],
            'evidence' => ['nullable', 'array'],
            'evidence.*' => ['array'],
            'evidence.*.*' => ['integer'],
            'export_modules' => ['nullable', 'array'],
            'export_modules.*' => ['string'],
        ]);

        $selectedEvidence = collect($data['evidence'] ?? [])->map(fn ($ids) => array_map('intval', (array) $ids));
        $cases = $this->casesForExport($request, $data['ids'], $selectedEvidence);

        if (! empty($data['export_modules'])) {
            $cases = $cases->filter(fn (TestCase $case) => in_array($case->module ?: 'Tanpa Modul', $data['export_modules'], true))->values();
        }

        $options = $this->options($request);
        $meta = $this->meta($request, $cases, $data);
        [$steps, $toc] = $this->steps($cases);
        $findingSummary = $options['include_findings'] ? $this->findingSummary($cases) : [];

        return view('manual-guide.preview', [
            'cases' => $cases,
            'meta' => $meta,
            'steps' => $steps,
            'toc' => $toc,
            'findingSummary' => $findingSummary,
            'format' => $data['format'],
            'options' => $options,
            'estimatedPages' => 2 + count($steps) + ($findingSummary !== [] ? 1 : 0),
            'estimatedSlides' => 2 + count($toc) + count($steps) + ($findingSummary !== [] ? 1 : 0),
        ]);
    }

    public function compare(Request $request): View
    {
        $data = $request->validate([
            'left' => ['required', 'integer', 'exists:manual_guide_exports,id'],
            'right' => ['required', 'integer', 'exists:manual_guide_exports,id'],
        ]);

        $left = ManualGuideExport::with('user')->findOrFail($data['left']);
        $right = ManualGuideExport::with('user')->findOrFail($data['right']);

        $this->authorizeExport($request, $left);
        $this->authorizeExport($request, $right);

        $leftIds = collect($left->filters['ids'] ?? [])->map(fn ($id) => (int) $id);
        $rightIds = collect($right->filters['ids'] ?? [])->map(fn ($id) => (int) $id);

        $cases = TestCase::query()
            ->whereIn('id', $leftIds->merge($rightIds)->unique())
            ->get()
            ->keyBy('id');

        return view('manual-guide.compare', [
            'left' => $left,
            'right' => $right,
            'leftCases' => $leftIds->map(fn ($id) => $cases->get($id))->filter(),
            'rightCases' => $rightIds->map(fn ($id) => $cases->get($id))->filter(),
            'added' => $rightIds->diff($leftIds)->map(fn ($id) => $cases->get($id))->filter(),
            'removed' => $leftIds->diff($rightIds)->map(fn ($id) => $cases->get($id))->filter(),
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
            'evidence' => ['nullable', 'array'],
            'evidence.*' => ['array'],
            'evidence.*.*' => ['integer'],
            'version' => ['nullable', 'string', 'max:30'],
            'status' => ['nullable', Rule::in(['draft', 'final'])],
            'change_note' => ['nullable', 'string', 'max:1000'],
            'export_modules' => ['nullable', 'array'],
            'export_modules.*' => ['string'],
        ], [
            'ids.required' => 'Pilih minimal satu test case yang memiliki screenshot.',
            'ids.min' => 'Pilih minimal satu test case yang memiliki screenshot.',
        ]);

        $selectedEvidence = collect($data['evidence'] ?? [])
            ->map(fn ($ids) => array_map('intval', (array) $ids));

        $cases = $this->casesForExport($request, $data['ids'], $selectedEvidence);

        if ($cases->isEmpty()) {
            return back()->withInput()->withErrors([
                'ids' => 'Test case yang dipilih belum memiliki screenshot (file gambar evidence).',
            ]);
        }

        if (! empty($data['export_modules'])) {
            $cases = $cases
                ->filter(fn (TestCase $case) => in_array($case->module ?: 'Tanpa Modul', $data['export_modules'], true))
                ->values();

            if ($cases->isEmpty()) {
                return back()->withInput()->withErrors(['ids' => 'Tidak ada test case pada modul yang dipilih.']);
            }
        }

        if ($request->boolean('background')) {
            return $this->queueExport($request, $data, $cases);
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

        $options = $this->options($request);
        $meta = $this->meta($request, $cases, $data);

        $shareToken = null;
        $shareExpiresAt = null;

        if ($options['with_qr']) {
            $shareToken = Str::random(48);
            $shareExpiresAt = now()->addDays(30);
            $meta['share_url'] = route('manual-guide.shared', $shareToken);
            $meta['qr_matrix'] = $this->qrMatrix($meta['share_url']);
        }

        $findingSummary = $options['include_findings'] ? $this->findingSummary($cases) : [];

        if ($options['split']) {
            return $this->downloadSplit(
                $request,
                $pptx,
                $cases,
                $meta,
                $aiSteps,
                $useAi,
                $findingSummary,
                $options,
                $shareToken,
                $shareExpiresAt,
            );
        }

        $extension = $data['format'];
        $fileName = Str::slug($meta['title']).'.'.$extension;
        $storagePath = 'manual-guides/'.Str::uuid().'.'.$extension;
        $stepCount = $data['format'] === 'pdf'
            ? count($this->steps($cases)[0])
            : $cases->sum(fn (TestCase $case) => $case->evidences->count());

        $contents = $data['format'] === 'pdf'
            ? $this->pdfContents($cases, $meta, $aiSteps, $useAi, $findingSummary, $options)
            : $this->pptxContents($pptx, $cases, $meta, $aiSteps, $findingSummary, $options);

        Storage::disk('local')->put($storagePath, $contents);

        $this->recordExport($request, $meta, $data, $storagePath, $fileName, $cases->count(), $stepCount, $shareToken, $shareExpiresAt);

        if ($data['format'] === 'pdf') {
            return response()->streamDownload(
                fn () => print (Storage::disk('local')->get($storagePath)),
                $fileName,
                ['Content-Type' => 'application/pdf'],
            );
        }

        return response()
            ->download(Storage::disk('local')->path($storagePath), $fileName, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            ]);
    }

    /**
     * Buat satu file per modul lalu bungkus dalam ZIP.
     *
     * @param  Collection<int, TestCase>  $cases
     * @param  array<string, mixed>  $meta
     * @param  array<int, string>  $aiSteps
     * @param  array<int, array<string, mixed>>  $findingSummary
     * @param  array<string, bool>  $options
     */
    private function downloadSplit(
        Request $request,
        ManualGuidePptx $pptx,
        Collection $cases,
        array $meta,
        array $aiSteps,
        bool $useAi,
        array $findingSummary,
        array $options,
        ?string $shareToken,
        ?Carbon $shareExpiresAt,
    ): BinaryFileResponse {
        $tempZip = tempnam(sys_get_temp_dir(), 'manual-guide-').'.zip';
        $zip = new \ZipArchive;
        $zip->open($tempZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);

        $stepCount = 0;

        foreach ($cases->groupBy(fn (TestCase $case) => $case->module ?: 'Tanpa Modul') as $module => $moduleCases) {
            $moduleCases = $moduleCases->values();
            $moduleMeta = $meta;
            $moduleMeta['title'] = $meta['title'].' - '.$module;

            $moduleSummary = $options['include_findings'] ? $this->findingSummary($moduleCases) : [];
            $extension = $request->input('format', 'pdf');

            $contents = $extension === 'pdf'
                ? $this->pdfContents($moduleCases, $moduleMeta, $aiSteps, $useAi, $moduleSummary, $options)
                : $this->pptxContents($pptx, $moduleCases, $moduleMeta, $aiSteps, $moduleSummary, $options);

            $zip->addFromString(Str::slug((string) $module).'.'.$extension, $contents);

            $stepCount += $extension === 'pdf'
                ? count($this->steps($moduleCases)[0])
                : $moduleCases->sum(fn (TestCase $case) => $case->evidences->count());
        }

        $zip->close();

        $fileName = Str::slug($meta['title']).'-per-modul.zip';
        $storagePath = 'manual-guides/'.Str::uuid().'.zip';

        Storage::disk('local')->put($storagePath, (string) file_get_contents($tempZip));
        @unlink($tempZip);

        $this->recordExport($request, $meta, $request->only(['format', 'narration', 'version', 'status', 'change_note', 'title', 'subtitle', 'project_id', 'ids', 'evidence']), $storagePath, $fileName, $cases->count(), $stepCount, $shareToken, $shareExpiresAt, 'zip');

        return response()->download(Storage::disk('local')->path($storagePath), $fileName, [
            'Content-Type' => 'application/zip',
        ]);
    }

    /**
     * @return array<string, bool>
     */
    private function options(Request $request): array
    {
        return [
            'include_checklist' => $request->has('include_checklist') ? $request->boolean('include_checklist') : true,
            'include_notes' => $request->has('include_notes') ? $request->boolean('include_notes') : true,
            'include_findings' => $request->has('include_findings') ? $request->boolean('include_findings') : true,
            'split' => $request->boolean('split'),
            'with_qr' => $request->boolean('with_qr'),
        ];
    }

    /**
     * @return Collection<int, TestCase>
     */
    private function casesForExport(Request $request, array $ids, Collection $selectedEvidence): Collection
    {
        return TestCase::query()
            ->with(['project', 'evidences', 'steps', 'findings.assignee'])
            ->whereIn('id', $ids)
            ->where(function ($query) use ($request) {
                $query->whereNull('test_project_id')
                    ->orWhereHas('project', fn ($project) => $project->visibleTo($request->user()));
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
    }

    /**
     * @param  Collection<int, TestCase>  $cases
     * @param  array<string, mixed>  $meta
     * @param  array<int, string>  $aiSteps
     * @param  array<int, array<string, mixed>>  $findingSummary
     * @param  array<string, bool>  $options
     */
    private function pdfContents(Collection $cases, array $meta, array $aiSteps, bool $useAi, array $findingSummary, array $options): string
    {
        [$steps, $toc] = $this->steps($cases);

        $pdf = Pdf::loadView('manual-guide.pdf', [
            'cases' => $cases,
            'steps' => $steps,
            'toc' => $toc,
            'meta' => $meta,
            'aiSteps' => $aiSteps,
            'useAi' => $useAi,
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
     * @param  array<int, array<string, mixed>>  $findingSummary
     * @param  array<string, bool>  $options
     */
    private function pptxContents(ManualGuidePptx $pptx, Collection $cases, array $meta, array $aiSteps, array $findingSummary, array $options): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'manual-guide-').'.pptx';
        $pptx->save($cases, $meta, $tempPath, $aiSteps, $findingSummary, $options);

        $contents = (string) file_get_contents($tempPath);
        @unlink($tempPath);

        return $contents;
    }

    /**
     * Matriks QR (1 = hitam) untuk dicetak sebagai tabel HTML di PDF.
     *
     * @return array<int, array<int, bool>>
     */
    private function qrMatrix(string $text): array
    {
        $qr = Encoder::encode($text, ErrorCorrectionLevel::L());
        $matrix = $qr->getMatrix();
        $size = $matrix->getWidth();
        $rows = [];

        for ($y = 0; $y < $size; $y++) {
            $row = [];

            for ($x = 0; $x < $size; $x++) {
                $row[] = $matrix->get($x, $y) === 1;
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>  $data
     */
    private function recordExport(
        Request $request,
        array $meta,
        array $data,
        string $path,
        string $fileName,
        int $caseCount,
        int $stepCount,
        ?string $shareToken = null,
        ?Carbon $shareExpiresAt = null,
        ?string $format = null,
    ): ManualGuideExport {
        $export = ManualGuideExport::create([
            'user_id' => $request->user()->id,
            'title' => $meta['title'],
            'version' => $data['version'] ?? null,
            'status' => $data['status'] ?? 'draft',
            'change_note' => $data['change_note'] ?? null,
            'format' => $format ?? ($data['format'] ?? 'pdf'),
            'narration' => $data['narration'] ?? 'standard',
            'case_count' => $caseCount,
            'step_count' => $stepCount,
            'file_path' => $path,
            'file_name' => $fileName,
            'share_token' => $shareToken,
            'share_expires_at' => $shareExpiresAt,
            'filters' => [
                'ids' => $data['ids'] ?? [],
                'title' => $meta['title'],
                'subtitle' => $meta['subtitle'],
                'project_id' => $data['project_id'] ?? null,
                'format' => $data['format'] ?? 'pdf',
                'narration' => $data['narration'] ?? 'standard',
                'evidence' => $data['evidence'] ?? [],
                'include_checklist' => $request->boolean('include_checklist', true),
                'include_notes' => $request->boolean('include_notes', true),
                'include_findings' => $request->boolean('include_findings', true),
                'split' => $request->boolean('split'),
                'with_qr' => $request->boolean('with_qr'),
            ],
        ]);

        if ($shareToken) {
            $this->logExport($export, ManualGuideExportLog::ACTION_SHARE, $request->user(), $request->ip());
        }

        return $export;
    }

    private function queueExport(Request $request, array $data, Collection $cases): RedirectResponse
    {
        GenerateManualGuide::dispatch(
            $request->user()->id,
            array_merge($data, [
                'evidence' => collect($data['evidence'] ?? [])->map(fn ($ids) => array_map('intval', (array) $ids))->all(),
                'include_checklist' => $request->boolean('include_checklist', true),
                'include_notes' => $request->boolean('include_notes', true),
                'include_findings' => $request->boolean('include_findings', true),
                'split' => $request->boolean('split'),
                'with_qr' => $request->boolean('with_qr'),
            ]),
        );

        app(NotificationService::class)->notify(
            $request->user(),
            'digest',
            'Manual guide sedang dibuat',
            count($data['ids']).' test case diproses di background. Anda akan diberi tahu setelah selesai.',
            route('manual-guide.history'),
        );

        return redirect()->route('manual-guide.history')
            ->with('status', 'Pembuatan manual guide dimasukkan ke antrean. File akan muncul di riwayat setelah selesai.');
    }

    private function logExport(ManualGuideExport $export, string $action, ?User $user = null, ?string $ip = null): void
    {
        ManualGuideExportLog::create([
            'manual_guide_export_id' => $export->id,
            'user_id' => $user?->id,
            'action' => $action,
            'ip_address' => $ip,
        ]);
    }

    private function authorizeExport(Request $request, ManualGuideExport $export): void
    {
        abort_unless($request->user()->isAdmin() || (int) $export->user_id === (int) $request->user()->id, 403);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, TestCase>
     */
    private function eligibleCases(array $filters, Request $request): Collection
    {
        return TestCase::query()
            ->with(['project', 'evidences', 'steps', 'findings'])
            ->filter($filters)
            ->where(function ($query) use ($request) {
                $query->whereNull('test_project_id')
                    ->orWhereHas('project', fn ($project) => $project->visibleTo($request->user()));
            })
            ->orderBy('module')
            ->orderBy('no')
            ->get()
            ->filter(fn (TestCase $case) => $case->evidences->contains(fn (TestCaseEvidence $evidence) => $evidence->isImage()))
            ->values();
    }

    /**
     * @param  Collection<int, TestCase>  $cases
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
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
     * Ringkasan temuan per modul untuk lampiran manual guide.
     *
     * @param  Collection<int, TestCase>  $cases
     * @return array<int, array<string, mixed>>
     */
    private function findingSummary(Collection $cases): array
    {
        $modules = $cases->mapWithKeys(fn (TestCase $case) => [$case->id => $case->module ?: 'Tanpa Modul']);

        return UatFinding::query()
            ->with(['assignee', 'testCase'])
            ->whereIn('test_case_id', $cases->pluck('id'))
            ->orderByRaw("case severity when 'kritis' then 0 when 'tinggi' then 1 when 'sedang' then 2 else 3 end")
            ->orderBy('title')
            ->get()
            ->groupBy(fn (UatFinding $finding) => $modules[$finding->test_case_id] ?? 'Tanpa Modul')
            ->map(fn (Collection $group, string $module) => [
                'module' => $module,
                'total' => $group->count(),
                'open' => $group->filter->isOpen()->count(),
                'selesai' => $group->reject->isOpen()->count(),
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
