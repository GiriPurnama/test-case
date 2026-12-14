<?php

namespace App\Http\Controllers;

use App\Events\FindingActivity;
use App\Exports\FindingsExport;
use App\Models\SavedFindingView;
use App\Models\TestCase;
use App\Models\TestCaseAudit;
use App\Models\TestProject;
use App\Models\UatFinding;
use App\Models\UatFindingAudit;
use App\Models\User;
use App\Services\ChatNotifier;
use App\Services\FindingIssueTracker;
use App\Services\FindingReviewNotifier;
use App\Services\FindingWebhook;
use App\Services\NotificationService;
use App\Services\TestCaseRunRecorder;
use App\Services\TestCaseWebhook;
use App\Support\FindingWorkflow;
use App\Support\SlaCalculator;
use App\Support\TestCaseAuditLogger;
use App\Support\UatFindingAuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class UatFindingController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $findings = $this->ordered(
            $this->query($filters)->with(['testCase', 'assignee', 'project']),
            $request->user()
        )->paginate(15)->withQueryString();

        return view('findings.index', [
            'findings' => $findings,
            'filters' => $filters,
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(),
            'projects' => TestProject::query()->visibleTo($request->user())->orderBy('name')->get(),
            'modules' => TestCase::query()->whereNotNull('module')->distinct()->orderBy('module')->pluck('module'),
            'stats' => $this->stats($filters),
        ]);
    }

    public function exportExcel(Request $request)
    {
        [$findings, $meta] = $this->exportData($request);

        return Excel::download(
            new FindingsExport($findings, $meta),
            'temuan-uat-'.Carbon::now()->format('Y-m-d').'.xlsx',
        );
    }

    public function exportPdf(Request $request)
    {
        [$findings, $meta] = $this->exportData($request);

        $pdf = Pdf::loadView('findings.pdf', [
            'findings' => $findings,
            'meta' => $meta,
            'stats' => $this->stats($this->filters($request)),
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

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            'temuan-uat-'.Carbon::now()->format('Y-m-d').'.pdf',
            ['Content-Type' => 'application/pdf'],
        );
    }

    public function create(Request $request): View
    {
        $definitions = $this->allFieldDefinitions();

        return view('findings.form', [
            'fieldDefinitions' => $definitions,
            'finding' => new UatFinding([
                'severity' => 'sedang',
                'priority' => 'medium',
                'status' => 'terbuka',
            ]),
            'testCaseId' => $request->integer('test_case_id') ?: null,
            'testCases' => TestCase::query()->orderBy('no')->limit(500)->get(['id', 'no', 'test_id', 'module']),
            'projects' => TestProject::query()->visibleTo($request->user())->orderBy('name')->get(),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(),
            'allowedStatuses' => $request->user()->isDeveloper()
                ? ['terbuka']
                : array_keys(UatFinding::STATUSES),
        ]);
    }

    public function store(Request $request, NotificationService $notifications, ChatNotifier $chat): RedirectResponse
    {
        $data = $this->validated($request);

        if ($request->user()->isDeveloper()) {
            // Developer membuat temuan terbuka dan hanya boleh menugaskan dirinya sendiri.
            $data['status'] = 'terbuka';
            $data['assignee_id'] = $request->user()->id;
        }

        $data['priority'] = $data['priority'] ?? 'medium';
        $data['estimated_mandays'] = $data['estimated_mandays'] ?? null;

        $data['due_date'] = $this->resolveDueDate($data)?->toDateString();

        if (empty($data['due_date'])) {
            throw ValidationException::withMessages([
                'due_date' => 'Batas timeline wajib diisi. Isi manual atau lengkapi prioritas/estimasi mandays.',
            ]);
        }

        $data['created_by'] = $request->user()->id;
        $data['updated_by'] = $request->user()->id;

        if (in_array($data['status'], UatFinding::CLOSED_STATUSES, true) && empty($data['closed_at'])) {
            $data['closed_at'] = now();
        }

        $finding = UatFinding::create($data);

        UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_CREATED, null, $request->user());

        $this->storeAttachments($request, $finding);

        if (in_array($finding->severity, ['kritis', 'tinggi'], true)) {
            $finding->loadMissing(['assignee', 'testCase']);

            $recipients = User::query()
                ->where('role', User::ROLE_ADMIN)
                ->where('is_active', true)
                ->get()
                ->push($finding->assignee)
                ->filter();

            $notifications->notifyMany(
                $recipients,
                'critical',
                'Temuan '.$finding->severityLabel().' baru: '.$finding->title,
                $finding->testCase?->module,
                route('findings.show', $finding),
            );

            $chat->criticalFinding($finding);
        }

        FindingActivity::dispatch($finding, 'created');

        app(FindingWebhook::class)->notify($finding, 'finding.created');

        if ($request->input('return') === 'case' && $finding->test_case_id) {
            return redirect()->route('test-cases.show', $finding->test_case_id)
                ->with('status', 'Temuan berhasil dicatat.');
        }

        return redirect()->route('findings.show', $finding)
            ->with('status', 'Temuan berhasil dibuat.');
    }

    public function show(UatFinding $finding): View
    {
        $this->authorizeProject($finding);
        $this->authorizeFindingAccess($finding);

        $finding->load(['testCase', 'assignee', 'project.members', 'attachments.uploader', 'audits.user', 'comments.user']);

        $duplicates = UatFinding::query()
            ->whereKeyNot($finding->id)
            ->where(function ($query) use ($finding) {
                if ($finding->test_case_id) {
                    $query->where('test_case_id', $finding->test_case_id);
                }

                $query->orWhere('title', 'like', '%'.Str::limit($finding->title, 20, '').'%');
            })
            ->whereIn('status', UatFinding::OPEN_STATUSES)
            ->limit(5)
            ->get();

        return view('findings.show', [
            'finding' => $finding,
            'duplicates' => $duplicates,
            'fieldDefinitions' => $finding->project?->findingFieldDefinitions()
                ?: $finding->testCase?->project?->findingFieldDefinitions()
                ?: [],
            'trackerReady' => app(FindingIssueTracker::class)->isConfigured(),
            'allowedStatuses' => FindingWorkflow::allowedStatuses(request()->user(), $finding),
        ]);
    }

    /**
     * Gabungkan temuan duplikat ke temuan utama.
     */
    public function merge(Request $request, UatFinding $finding, UatFinding $duplicate, NotificationService $notifications): RedirectResponse
    {
        $this->authorizeProject($finding);
        $this->authorizeProject($duplicate);

        abort_if($finding->id === $duplicate->id, 422);

        $duplicate->comments()->update(['uat_finding_id' => $finding->id]);
        $duplicate->attachments()->update(['uat_finding_id' => $finding->id]);
        $duplicate->audits()->update(['uat_finding_id' => $finding->id]);

        $duplicateTitle = $duplicate->title;
        $duplicate->delete();

        UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_UPDATED, [
            'Digabung' => ['old' => '—', 'new' => $duplicateTitle],
        ], $request->user());

        FindingActivity::dispatch($finding, 'merged');

        return redirect()->route('findings.show', $finding)
            ->with('status', 'Temuan duplikat "'.$duplicateTitle.'" berhasil digabungkan.');
    }

    /**
     * Papan kanban temuan per status.
     */
    public function board(Request $request): View
    {
        $filters = $this->filters($request);

        $findings = $this->ordered(
            $this->query($filters)->with(['testCase', 'assignee', 'project']),
            $request->user()
        )->get();

        return view('findings.board', [
            'findings' => $findings,
            'filters' => $filters,
            'projects' => TestProject::query()->visibleTo($request->user())->orderBy('name')->get(),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(),
            'modules' => TestCase::query()->whereNotNull('module')->distinct()->orderBy('module')->pluck('module'),
            'allowedStatuses' => $findings->mapWithKeys(
                fn (UatFinding $finding) => [$finding->id => FindingWorkflow::allowedStatuses($request->user(), $finding)]
            ),
            'savedViews' => SavedFindingView::query()
                ->where('user_id', $request->user()->id)
                ->orderBy('name')
                ->get(),
        ]);
    }

    /**
     * Signature ringkas untuk auto-refresh papan.
     */
    public function boardState(Request $request): JsonResponse
    {
        $query = $this->query($this->filters($request));

        return response()->json([
            'count' => (clone $query)->count(),
            'latest' => (clone $query)->max('updated_at'),
        ]);
    }

    /**
     * Ubah status temuan dari papan kanban.
     */
    public function updateStatus(Request $request, UatFinding $finding, NotificationService $notifications): JsonResponse|RedirectResponse
    {
        $this->authorizeProject($finding);
        $this->authorizeFindingAccess($finding);

        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(UatFinding::STATUSES))],
        ]);

        FindingWorkflow::assertCanTransition($request->user(), $finding, $data['status']);

        $updates = [
            'status' => $data['status'],
            'closed_at' => in_array($data['status'], UatFinding::CLOSED_STATUSES, true) ? ($finding->closed_at ?? now()) : null,
            'ready_at' => $data['status'] === 'siap_uji' ? ($finding->ready_at ?? now()) : null,
            'updated_by' => $request->user()->id,
        ];

        $changes = UatFindingAuditLogger::diff($finding, $updates);
        $finding->update($updates);

        if ($changes !== []) {
            UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_UPDATED, $changes, $request->user());
            $this->notifyStatus($finding, $request->user()->id, $notifications);
            FindingActivity::dispatch($finding, 'status');
            app(FindingWebhook::class)->notify($finding, 'finding.status');
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'status' => $finding->status]);
        }

        return back()->with('status', 'Status temuan diperbarui.');
    }

    public function edit(UatFinding $finding): View
    {
        $this->authorizeProject($finding);
        $this->authorizeFindingAccess($finding);

        $definitions = $finding->project?->findingFieldDefinitions()
            ?: $finding->testCase?->project?->findingFieldDefinitions()
            ?: $this->allFieldDefinitions();

        return view('findings.form', [
            'fieldDefinitions' => $definitions,
            'finding' => $finding,
            'testCaseId' => $finding->test_case_id,
            'testCases' => TestCase::query()->orderBy('no')->limit(500)->get(['id', 'no', 'test_id', 'module']),
            'projects' => TestProject::query()->visibleTo(request()->user())->orderBy('name')->get(),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(),
            'allowedStatuses' => FindingWorkflow::allowedStatuses(request()->user(), $finding),
        ]);
    }

    public function update(Request $request, UatFinding $finding, NotificationService $notifications): RedirectResponse
    {
        $this->authorizeProject($finding);
        $this->authorizeFindingAccess($finding);

        $data = $this->validated($request);

        if ($request->user()->isDeveloper()) {
            $this->guardDeveloperFields($finding, $data);
        }

        $data['priority'] = $data['priority'] ?? $finding->priority;

        if (empty($data['due_date'])) {
            $data['due_date'] = $this->resolveDueDate($data, $finding)?->toDateString();
        }

        FindingWorkflow::assertCanTransition($request->user(), $finding, $data['status']);

        $data['updated_by'] = $request->user()->id;

        if (in_array($data['status'], UatFinding::CLOSED_STATUSES, true)) {
            $data['closed_at'] = $finding->closed_at ?? now();
        } else {
            $data['closed_at'] = null;
        }

        $data['ready_at'] = $data['status'] === 'siap_uji' ? ($finding->ready_at ?? now()) : null;

        $changes = UatFindingAuditLogger::diff($finding, $data);
        $statusChanged = (bool) ($changes['status'] ?? $changes['Status'] ?? false);

        $finding->update($data);

        if ($changes !== []) {
            UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_UPDATED, $changes, $request->user());
        }

        $this->storeAttachments($request, $finding);

        if ($changes !== []) {
            app(FindingWebhook::class)->notify($finding, 'finding.updated');
        }

        if ($statusChanged) {
            $this->notifyStatus($finding, $request->user()->id, $notifications);
            FindingActivity::dispatch($finding, 'status');
        }

        if ($request->input('return') === 'case' && $finding->test_case_id) {
            return redirect()->route('test-cases.show', $finding->test_case_id)
                ->with('status', 'Temuan berhasil diperbarui.');
        }

        return redirect()->route('findings.show', $finding)
            ->with('status', 'Temuan berhasil diperbarui.');
    }

    /**
     * Catat uji ulang langsung dari halaman temuan.
     */
    public function retest(Request $request, UatFinding $finding): RedirectResponse
    {
        $this->authorizeProject($finding);

        $data = $request->validate([
            'result' => ['required', Rule::in(TestCase::RESULTS)],
            'test_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $testCase = $finding->testCase;

        if (! $testCase) {
            return back()->withErrors(['retest' => 'Temuan ini tidak tertaut ke test case.']);
        }

        $updates = [
            'result' => $data['result'],
            'test_date' => $data['test_date'] ?? now()->toDateString(),
        ];

        app(TestCaseRunRecorder::class)->record($testCase, $updates + ['notes' => $data['notes'] ?? null], $request->user());

        $changes = TestCaseAuditLogger::diff($testCase, $updates);

        if ($changes !== []) {
            $testCase->update($updates + ['updated_by' => $request->user()->id]);
            TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_UPDATED, $changes);
        }

        app(TestCaseWebhook::class)->notify($testCase->fresh(), 'test_case.run');

        if ($data['result'] === TestCase::RESULT_PASSED && $finding->isOpen()) {
            $oldStatus = $finding->status;
            $finding->update([
                'status' => 'selesai',
                'closed_at' => $finding->closed_at ?? now(),
                'ready_at' => null,
                'updated_by' => $request->user()->id,
            ]);

            UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_UPDATED, [
                'Status' => ['old' => UatFinding::STATUSES[$oldStatus] ?? $oldStatus, 'new' => UatFinding::STATUSES['selesai']],
            ], $request->user());
        } elseif ($data['result'] !== TestCase::RESULT_PASSED && $finding->isReadyForTest()) {
            // Hasil uji ulang gagal, kembalikan ke developer untuk diperbaiki.
            $oldStatus = $finding->status;
            $finding->update([
                'status' => 'proses',
                'ready_at' => null,
                'updated_by' => $request->user()->id,
            ]);

            UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_UPDATED, [
                'Status' => ['old' => UatFinding::STATUSES[$oldStatus] ?? $oldStatus, 'new' => UatFinding::STATUSES['proses']],
            ], $request->user());
        }

        app(FindingWebhook::class)->notify($finding->fresh(), 'finding.retested');

        return back()->with('status', 'Uji ulang tercatat untuk '.($testCase->test_id ?: 'test case #'.$testCase->id).'.');
    }

    public function destroy(UatFinding $finding): RedirectResponse
    {
        $this->authorizeProject($finding);

        foreach ($finding->attachments as $attachment) {
            Storage::disk('local')->delete($attachment->path);
        }

        $finding->delete();

        return redirect()->route('findings.index')
            ->with('status', 'Temuan berhasil dihapus.');
    }

    public function pushTracker(Request $request, UatFinding $finding, FindingIssueTracker $tracker): RedirectResponse
    {
        $this->authorizeProject($finding);

        if ($finding->isSyncedToTracker()) {
            return redirect()->route('findings.show', $finding)
                ->with('status', 'Temuan ini sudah dikirim ke issue tracker.');
        }

        try {
            [$key, $url] = array_values($tracker->push($finding));
        } catch (\Throwable $exception) {
            return redirect()->route('findings.show', $finding)
                ->withErrors(['tracker' => 'Gagal mengirim ke issue tracker: '.$exception->getMessage()]);
        }

        $finding->update([
            'issue_key' => $key,
            'issue_url' => $url,
            'issue_pushed_at' => now(),
        ]);

        UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_TRACKER_PUSHED, [
            'Issue Key' => ['old' => '—', 'new' => $key ?: '—'],
            'Issue URL' => ['old' => '—', 'new' => $url ?: '—'],
        ], $request->user());

        return redirect()->route('findings.show', $finding)
            ->with('status', 'Temuan berhasil dikirim ke issue tracker.');
    }

    /**
     * @return array<int, array{key: string, label: string}>
     */
    private function allFieldDefinitions(): array
    {
        return TestProject::query()
            ->whereNotNull('finding_fields')
            ->get()
            ->flatMap(fn (TestProject $project) => $project->findingFieldDefinitions())
            ->unique('key')
            ->values()
            ->all();
    }

    private function notifyStatus(UatFinding $finding, int $actorId, NotificationService $notifications): void
    {
        if ($finding->isReadyForTest()) {
            $this->notifyReadyForTest($finding, $actorId, $notifications);

            return;
        }

        $recipients = User::query()
            ->whereIn('id', array_filter([$finding->assignee_id, $finding->created_by]))
            ->where('id', '!=', $actorId)
            ->get();

        $notifications->notifyMany(
            $recipients,
            'status',
            'Status temuan diperbarui: '.$finding->title,
            'Status baru: '.$finding->statusLabel(),
            route('findings.show', $finding),
        );
    }

    /**
     * Teruskan temuan berstatus "Siap Diuji" ke tester dan admin proyek
     * agar dilakukan pengecekan ulang.
     */
    private function notifyReadyForTest(UatFinding $finding, int $actorId, NotificationService $notifications): void
    {
        app(FindingReviewNotifier::class)->notifyReady($finding, $actorId);
    }

    private function authorizeProject(UatFinding $finding): void
    {
        $project = $finding->project ?: $finding->testCase?->project;

        abort_if($project && ! $project->isVisibleTo(request()->user()), 403);
    }

    /**
     * Developer hanya boleh membuka temuan yang ditugaskan kepadanya.
     */
    private function authorizeFindingAccess(UatFinding $finding): void
    {
        $user = request()->user();

        if (! $user->isDeveloper()) {
            return;
        }

        abort_if($finding->assignee_id !== $user->id, 403);
    }

    /**
     * Developer tidak boleh memindahkan penugasan atau mengubah klasifikasi temuan.
     */
    private function guardDeveloperFields(UatFinding $finding, array $data): void
    {
        $errors = [];

        if (array_key_exists('assignee_id', $data) && (int) $data['assignee_id'] !== (int) $finding->assignee_id) {
            $errors['assignee_id'] = 'Developer tidak dapat memindahkan penugasan temuan.';
        }

        if (($data['severity'] ?? null) !== null && $data['severity'] !== $finding->severity) {
            $errors['severity'] = 'Severity hanya dapat diubah oleh tester atau admin.';
        }

        if (($data['priority'] ?? null) !== null && $data['priority'] !== $finding->priority) {
            $errors['priority'] = 'Prioritas hanya dapat diubah oleh tester atau admin.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Batas timeline otomatis: urutan prioritas, estimasi mandays, lalu severity.
     */
    private function defaultDueDate(string $severity, string $priority): ?Carbon
    {
        $priorityDays = (int) config('uat.priority_sla_days.'.$priority, 0);

        if ($priorityDays > 0) {
            return SlaCalculator::dueDate($severity, null, $priorityDays);
        }

        return SlaCalculator::dueDate($severity);
    }

    /**
     * Tentukan batas timeline temuan: nilai manual, estimasi mandays, atau SLA prioritas.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveDueDate(array $data, ?UatFinding $finding = null): ?Carbon
    {
        if (! empty($data['due_date'])) {
            try {
                return Carbon::parse((string) $data['due_date']);
            } catch (\Throwable) {
                return null;
            }
        }

        $mandays = $data['estimated_mandays'] ?? $finding?->estimated_mandays;

        if ($mandays) {
            $fromMandays = SlaCalculator::dueDateFromMandays((float) $mandays);

            if ($fromMandays) {
                return $fromMandays;
            }
        }

        return $this->defaultDueDate(
            $data['severity'] ?? $finding?->severity ?? 'sedang',
            $data['priority'] ?? $finding?->priority ?? 'medium'
        );
    }

    /**
     * Urutan daftar temuan. Developer melihat urutan prioritas → estimasi
     * waktu pengerjaan → deadline.
     */
    private function ordered(Builder $query, User $user): Builder
    {
        if ($user->isDeveloper()) {
            return $query->developerOrder()->orderByDesc('id');
        }

        return $query
            ->orderByRaw("case status when 'terbuka' then 0 when 'proses' then 1 when 'siap_uji' then 2 else 3 end")
            ->orderByDesc('severity')
            ->orderByDesc('id');
    }

    /**
     * @return array{status: ?string, severity: ?string, assignee_id: ?int, project_id: ?int, module: ?string, from: ?string, to: ?string, q: ?string}
     */
    private function filters(Request $request): array
    {
        return [
            'status' => in_array($request->query('status'), array_keys(UatFinding::STATUSES), true) ? $request->query('status') : null,
            'severity' => in_array($request->query('severity'), array_keys(UatFinding::SEVERITIES), true) ? $request->query('severity') : null,
            'assignee_id' => $request->filled('assignee_id') ? (int) $request->query('assignee_id') : null,
            'project_id' => $request->filled('project_id') ? (int) $request->query('project_id') : null,
            'module' => $request->filled('module') ? trim((string) $request->query('module')) : null,
            'from' => $request->filled('from') ? (string) $request->query('from') : null,
            'to' => $request->filled('to') ? (string) $request->query('to') : null,
            'q' => $request->filled('q') ? trim((string) $request->query('q')) : null,
        ];
    }

    /**
     * @param  array{status: ?string, severity: ?string, assignee_id: ?int, project_id: ?int, module: ?string, from: ?string, to: ?string, q: ?string}  $filters
     */
    private function query(array $filters): Builder
    {
        return UatFinding::query()
            ->visibleTo(auth()->user())
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['severity'] ?? null, fn ($query, $severity) => $query->where('severity', $severity))
            ->when($filters['assignee_id'] ?? null, fn ($query, $id) => $query->where('assignee_id', $id))
            ->when($filters['project_id'] ?? null, fn ($query, $id) => $query->where('test_project_id', $id))
            ->when($filters['module'] ?? null, fn ($query, $module) => $query->whereHas(
                'testCase',
                fn ($inner) => $inner->where('module', $module)
            ))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->when($filters['q'] ?? null, function ($query, $term) {
                $operator = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $like = '%'.$term.'%';

                $query->where(function ($inner) use ($operator, $like) {
                    $inner->where('title', $operator, $like)
                        ->orWhere('description', $operator, $like);
                });
            });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{total: int, open: int, overdue: int, ready: int}
     */
    private function stats(array $filters): array
    {
        return [
            'total' => $this->query($filters)->count(),
            'open' => $this->query($filters)->open()->count(),
            'overdue' => $this->query($filters)->open()->whereNotNull('due_date')->whereDate('due_date', '<', now())->count(),
            'ready' => $this->query($filters)->where('status', 'siap_uji')->count(),
        ];
    }

    /**
     * @return array{0: Collection<int, UatFinding>, 1: array<string, string>}
     */
    private function exportData(Request $request): array
    {
        $filters = $this->filters($request);

        $findings = $this->ordered(
            $this->query($filters)->with(['testCase', 'assignee', 'project']),
            $request->user()
        )->get();

        $labels = [];

        if ($filters['status']) {
            $labels[] = 'Status: '.(UatFinding::STATUSES[$filters['status']] ?? $filters['status']);
        }

        if ($filters['severity']) {
            $labels[] = 'Severity: '.(UatFinding::SEVERITIES[$filters['severity']] ?? $filters['severity']);
        }

        if ($filters['assignee_id']) {
            $labels[] = 'PIC: '.(User::find($filters['assignee_id'])?->name ?? '#'.$filters['assignee_id']);
        }

        if ($filters['project_id']) {
            $labels[] = 'Proyek: '.(TestProject::find($filters['project_id'])?->name ?? '#'.$filters['project_id']);
        }

        if ($filters['module']) {
            $labels[] = 'Modul: '.$filters['module'];
        }

        if ($filters['from'] || $filters['to']) {
            $labels[] = 'Dibuat: '.($filters['from'] ?: '…').' s.d. '.($filters['to'] ?: '…');
        }

        if ($filters['q']) {
            $labels[] = 'Pencarian: "'.$filters['q'].'"';
        }

        $stats = $this->stats($filters);

        return [$findings, [
            'filter_label' => $labels === [] ? 'Semua temuan' : implode(' · ', $labels),
            'exported_at' => Carbon::now()->format('d/m/Y H:i'),
            'exported_by' => $request->user()->name,
            'summary' => $stats['total'].' temuan · '.$stats['open'].' terbuka · '.$stats['ready'].' siap diuji · '.$stats['overdue'].' melewati target',
        ]];
    }

    private function storeAttachments(Request $request, UatFinding $finding): void
    {
        $files = $request->file('attachments', []);

        if (empty($files)) {
            return;
        }

        foreach ($files as $file) {
            $path = $file->store('finding-attachments/'.$finding->id, 'local');

            $attachment = $finding->attachments()->create([
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
                'size' => $file->getSize(),
                'uploaded_by' => $request->user()->id,
            ]);

            UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_ATTACHMENT_ADDED, [
                'Lampiran' => ['old' => '—', 'new' => $attachment->original_name],
            ], $request->user());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'test_case_id' => ['nullable', 'integer', 'exists:test_cases,id'],
            'test_project_id' => ['nullable', 'integer', 'exists:test_projects,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'severity' => ['required', Rule::in(array_keys(UatFinding::SEVERITIES))],
            'priority' => ['nullable', Rule::in(array_keys(UatFinding::PRIORITIES))],
            'status' => ['required', Rule::in(array_keys(UatFinding::STATUSES))],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'due_date' => ['nullable', 'date'],
            'estimated_mandays' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'custom_fields' => ['nullable', 'array'],
            'custom_fields.*' => ['nullable', 'string', 'max:500'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => [
                'file',
                'max:35840',
                'mimes:jpg,jpeg,png,webp,gif,webm,mp4,pdf,doc,docx,xls,xlsx,txt,zip,log',
                function ($attribute, $value, $fail) {
                    $isVideo = in_array(strtolower($value->getClientOriginalExtension()), ['webm', 'mp4'], true);
                    $limit = ($isVideo ? 35840 : 5120) * 1024;

                    if ($value->getSize() > $limit) {
                        $fail($isVideo
                            ? 'Ukuran file rekaman layar maksimal 35 MB.'
                            : 'Ukuran setiap file bukti maksimal 5 MB.');
                    }
                },
            ],
        ], [
            'attachments.max' => 'Maksimal 10 file bukti dalam sekali simpan.',
            'attachments.*.mimes' => 'File bukti harus berupa gambar, rekaman layar (WebM/MP4), PDF, Word, Excel, teks, ZIP, atau log.',
        ]);

        unset($data['attachments']);

        $data['custom_fields'] = array_filter(
            $data['custom_fields'] ?? [],
            fn ($value) => $value !== null && trim((string) $value) !== ''
        );
        $data['custom_fields'] = $data['custom_fields'] === [] ? null : $data['custom_fields'];

        if (isset($data['estimated_mandays']) && $data['estimated_mandays'] !== '') {
            $data['estimated_mandays'] = (float) $data['estimated_mandays'];
        }

        return $data;
    }
}
