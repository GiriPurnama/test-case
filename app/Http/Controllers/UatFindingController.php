<?php

namespace App\Http\Controllers;

use App\Events\FindingActivity;
use App\Exports\FindingsExport;
use App\Http\Requests\StoreFindingRequest;
use App\Http\Requests\UpdateFindingRequest;
use App\Models\FindingRetest;
use App\Models\ProjectPhase;
use App\Models\Requirement;
use App\Models\SavedFindingView;
use App\Models\Tag;
use App\Models\TestCase;
use App\Models\TestCaseAudit;
use App\Models\TestProject;
use App\Models\UatCycle;
use App\Models\UatFinding;
use App\Models\UatFindingAudit;
use App\Models\User;
use App\Services\ChatNotifier;
use App\Services\FindingIssueTracker;
use App\Services\FindingStateService;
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
            'cycles' => UatCycle::query()->orderByDesc('id')->get(),
            'tags' => Tag::query()->orderBy('name')->get(),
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
            'testCases' => TestCase::query()->visibleTo($request->user())->orderBy('no')->limit(500)->get(['id', 'no', 'test_id', 'module']),
            'projects' => TestProject::query()->visibleTo($request->user())->orderBy('name')->get(),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(),
            'tags' => Tag::query()->orderBy('name')->get(),
            'cycles' => UatCycle::query()->orderByDesc('id')->get(),
            'requirements' => Requirement::query()->orderBy('code')->get(),
            'phases' => ProjectPhase::query()->orderBy('name')->get(),
            'allowedStatuses' => $request->user()->isDeveloper()
                ? ['terbuka']
                : ['terbuka', 'proses', 'siap_uji', 'perlu_diperbaiki', 'ditunda'],
        ]);
    }

    public function store(StoreFindingRequest $request, NotificationService $notifications, ChatNotifier $chat): RedirectResponse
    {
        $data = $request->validated();
        $this->ensureVisibleReferences($request, $data);

        if ($request->user()->isDeveloper()) {
            // Developer membuat temuan terbuka dan hanya boleh menugaskan dirinya sendiri.
            $data['status'] = 'terbuka';
            $data['assignee_id'] = $request->user()->id;
        }

        if (in_array($data['status'], UatFinding::CLOSED_STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => 'Temuan baru tidak dapat dibuat dengan status selesai/ditutup. Tutup temuan lewat uji ulang setelah status Siap Diuji.',
            ]);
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

        // Snapshot SLA saat temuan dibuat (target = batas timeline + durasi SLA).
        $data['sla_days'] = $this->slaDaysFor($data['severity'], $data['priority']);
        $data['sla_due_date'] = $data['due_date'];

        if (in_array($data['status'], UatFinding::CLOSED_STATUSES, true) && empty($data['closed_at'])) {
            $data['closed_at'] = now();
        }

        $finding = UatFinding::create($data);

        UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_CREATED, null, $request->user());

        $this->storeAttachments($request, $finding);
        $this->syncTagsAndWatchers($request, $finding);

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

        $finding->load(['testCase', 'assignee', 'retestAssignee', 'project.members', 'attachments.uploader', 'audits.user', 'comments.user', 'tags', 'watchers', 'retests.tester']);

        $duplicates = UatFinding::query()
            ->visibleTo(request()->user())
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
            'fieldDefinitions' => $finding->effectiveProject()?->findingFieldDefinitions() ?: [],
            'trackerReady' => app(FindingIssueTracker::class)->isConfigured(),
            'allowedStatuses' => FindingWorkflow::allowedStatuses(request()->user(), $finding),
            'allTags' => Tag::query()->orderBy('name')->get(),
            'allUsers' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Tugaskan temuan ke developer dengan beban paling ringan dan
     * pengalaman modul yang cocok.
     */
    public function autoAssign(Request $request, UatFinding $finding, NotificationService $notifications): RedirectResponse
    {
        $this->authorizeProject($finding);
        $this->authorizeFindingAccess($finding);
        abort_if($request->user()->cannot('update', $finding), 403);
        abort_if($request->user()->isDeveloper(), 403);

        $developer = app(\App\Services\FindingAutoAssignService::class)->pick($finding);

        if (! $developer) {
            return back()->withErrors(['assignee_id' => 'Tidak ada developer aktif yang tersedia untuk penugasan otomatis.']);
        }

        if ((int) $finding->assignee_id === (int) $developer->id) {
            return back()->with('status', 'Temuan sudah ditugaskan ke '.$developer->name.'.');
        }

        $oldAssignee = $finding->assignee?->name ?? ($finding->assignee_id ? '#'.$finding->assignee_id : '—');
        $finding->update([
            'assignee_id' => $developer->id,
            'updated_by' => $request->user()->id,
        ]);

        UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_UPDATED, [
            'PIC' => ['old' => $oldAssignee, 'new' => $developer->name],
        ], $request->user());

        $notifications->notify(
            $developer,
            'status',
            'Temuan ditugaskan kepada Anda: '.$finding->title,
            $finding->testCase?->module,
            route('findings.show', $finding),
        );

        return redirect()->route('findings.show', $finding)
            ->with('status', 'Temuan ditugaskan otomatis ke '.$developer->name.'.');
    }

    /**
     * Gabungkan temuan duplikat ke temuan utama.
     */
    public function merge(Request $request, UatFinding $finding, UatFinding $duplicate, NotificationService $notifications): RedirectResponse
    {
        $this->authorizeProject($finding);
        $this->authorizeProject($duplicate);
        $this->authorizeFindingAccess($finding);
        $this->authorizeFindingAccess($duplicate);
        abort_if($request->user()->cannot('update', $finding) || $request->user()->cannot('update', $duplicate), 403);

        abort_if($finding->id === $duplicate->id, 422);

        $duplicate->comments()->update(['uat_finding_id' => $finding->id]);
        $duplicate->attachments()->update(['uat_finding_id' => $finding->id]);
        $duplicate->audits()->update(['uat_finding_id' => $finding->id]);

        $duplicateTitle = $duplicate->title;
        $duplicate->delete();

        UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_UPDATED, [
            'Digabung' => ['old' => 'â€”', 'new' => $duplicateTitle],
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
    public function updateStatus(Request $request, UatFinding $finding, NotificationService $notifications, FindingStateService $states): JsonResponse|RedirectResponse
    {
        $this->authorizeProject($finding);
        $this->authorizeFindingAccess($finding);
        abort_if($request->user()->cannot('update', $finding), 403);

        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(UatFinding::STATUSES))],
            'rejection_reason' => ['nullable', 'string', 'max:2000'],
            'retest_date' => ['nullable', 'date'],
        ], [
            'rejection_reason.required' => 'Alasan penolakan wajib diisi saat temuan dikembalikan ke developer.',
        ]);

        FindingWorkflow::assertCanTransition($request->user(), $finding, $data['status']);

        if ($data['status'] === 'perlu_diperbaiki' && blank($data['rejection_reason'] ?? null)) {
            return back()->withErrors(['rejection_reason' => 'Alasan penolakan wajib diisi saat temuan dikembalikan ke developer.']);
        }

        if (in_array($data['status'], UatFinding::CLOSED_STATUSES, true) && $finding->status !== 'siap_uji') {
            $message = 'Temuan hanya dapat ditutup setelah status Siap Diuji dan uji ulang lulus.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 422);
            }

            return back()->withErrors(['status' => $message]);
        }

        $finding = $states->changeStatus($finding, $data['status'], $request->user(), [
            'rejection_reason' => $data['rejection_reason'] ?? null,
            'retest_date' => $data['retest_date'] ?? null,
        ]);

        FindingActivity::dispatch($finding, 'status');
        app(FindingWebhook::class)->notify($finding, 'finding.status');

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'status' => $finding->status]);
        }

        return back()->with('status', 'Status temuan diperbarui.');
    }

    /**
     * Triase temuan: tetapkan severity & prioritas beserta jejak auditnya.
     */
    public function triage(Request $request, UatFinding $finding, FindingStateService $states): RedirectResponse
    {
        $this->authorizeProject($finding);

        $user = $request->user();

        abort_if($user->isDeveloper(), 403, 'Triase hanya dapat dilakukan tester atau admin.');
        abort_if($user->cannot('update', $finding), 403);

        $data = $request->validate([
            'severity' => ['required', Rule::in(array_keys(UatFinding::SEVERITIES))],
            'priority' => ['required', Rule::in(array_keys(UatFinding::PRIORITIES))],
        ]);

        $states->triage($finding, $data['severity'], $data['priority'], $user);

        return redirect()->route('findings.show', $finding)
            ->with('status', 'Triase temuan berhasil disimpan.');
    }

    /**
     * Sinkronkan tag temuan.
     */
    public function syncTags(Request $request, UatFinding $finding): RedirectResponse
    {
        $this->authorizeProject($finding);
        $this->authorizeFindingAccess($finding);
        abort_if($request->user()->cannot('update', $finding), 403);

        $data = $request->validate([
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['integer', 'exists:tags,id'],
        ]);

        $finding->tags()->sync(array_map('intval', $data['tag_ids'] ?? []));

        return back()->with('status', 'Tag temuan berhasil diperbarui.');
    }

    /**
     * Sinkronkan pengamat (CC) temuan.
     */
    public function syncWatchers(Request $request, UatFinding $finding): RedirectResponse
    {
        $this->authorizeProject($finding);
        $this->authorizeFindingAccess($finding);
        abort_if($request->user()->cannot('update', $finding), 403);

        $data = $request->validate([
            'watcher_ids' => ['nullable', 'array'],
            'watcher_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $finding->watchers()->sync(array_map('intval', $data['watcher_ids'] ?? []));

        return back()->with('status', 'Pengamat temuan berhasil diperbarui.');
    }

    public function edit(UatFinding $finding): View
    {
        $this->authorizeProject($finding);
        $this->authorizeFindingAccess($finding);

        $definitions = $finding->effectiveProject()?->findingFieldDefinitions()
            ?: $this->allFieldDefinitions();

        return view('findings.form', [
            'fieldDefinitions' => $definitions,
            'finding' => $finding,
            'testCaseId' => $finding->test_case_id,
            'testCases' => TestCase::query()->visibleTo(request()->user())->orderBy('no')->limit(500)->get(['id', 'no', 'test_id', 'module']),
            'projects' => TestProject::query()->visibleTo(request()->user())->orderBy('name')->get(),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(),
            'tags' => Tag::query()->orderBy('name')->get(),
            'cycles' => UatCycle::query()->orderByDesc('id')->get(),
            'requirements' => Requirement::query()->orderBy('code')->get(),
            'phases' => ProjectPhase::query()->orderBy('name')->get(),
            'allowedStatuses' => FindingWorkflow::allowedStatuses(request()->user(), $finding),
        ]);
    }

    public function update(UpdateFindingRequest $request, UatFinding $finding, NotificationService $notifications, FindingStateService $states): RedirectResponse
    {
        $this->authorizeProject($finding);
        $this->authorizeFindingAccess($finding);
        abort_if($request->user()->cannot('update', $finding), 403);

        $data = $request->validated();
        $this->ensureVisibleReferences($request, $data);

        if ($request->user()->isDeveloper()) {
            $this->guardDeveloperFields($finding, $data);
        }

        $data['priority'] = $data['priority'] ?? $finding->priority;

        if (empty($data['due_date'])) {
            $data['due_date'] = $this->resolveDueDate($data, $finding)?->toDateString();
        }

        // Snapshot SLA: target yang disepakati saat dibuat tidak ikut berubah
        // bila prioritas diubah, tetapi tetap dicatat untuk audit.
        if (! $finding->sla_days) {
            $data['sla_days'] = $this->slaDaysFor($data['severity'], $data['priority']);
            $data['sla_due_date'] = $data['due_date'];
        }

        FindingWorkflow::assertCanTransition($request->user(), $finding, $data['status']);

        if (in_array($data['status'], UatFinding::CLOSED_STATUSES, true) && $finding->status !== 'siap_uji' && $finding->status !== $data['status']) {
            return back()->withInput()->withErrors(['status' => 'Temuan hanya dapat ditutup setelah status Siap Diuji dan uji ulang lulus.']);
        }

        $data['updated_by'] = $request->user()->id;

        $changes = UatFindingAuditLogger::diff($finding, $data);
        $statusChanged = (bool) ($changes['status'] ?? $changes['Status'] ?? false);

        // Status diurus service (efek samping: notifikasi, reopen, retest).
        $status = $data['status'];
        unset($data['status'], $data['closed_at'], $data['ready_at']);

        $finding->update($data);

        if ($changes !== []) {
            UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_UPDATED, $changes, $request->user());
        }

        if ($statusChanged) {
            $states->changeStatus($finding, $status, $request->user(), [
                'rejection_reason' => $request->input('rejection_reason'),
            ]);
        }

        $this->storeAttachments($request, $finding);
        $this->syncTagsAndWatchers($request, $finding);

        if ($changes !== []) {
            app(FindingWebhook::class)->notify($finding->fresh(), 'finding.updated');
        }

        if ($statusChanged) {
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
    public function retest(Request $request, UatFinding $finding, FindingStateService $states): RedirectResponse
    {
        $this->authorizeProject($finding);
        $this->authorizeFindingAccess($finding);
        abort_if($request->user()->cannot('update', $finding), 403);

        $data = $request->validate([
            'result' => ['required', Rule::in(TestCase::RESULTS)],
            'test_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'retest_build' => ['nullable', 'string', 'max:100'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => [
                'file',
                'max:35840',
                'mimes:jpg,jpeg,png,webp,gif,webm,mp4,pdf,doc,docx,xls,xlsx,txt,zip,log',
            ],
        ]);

        if (! $finding->isReadyForTest()) {
            return back()->withErrors([
                'retest' => 'Temuan hanya dapat diuji ulang setelah berstatus Siap Diuji.',
            ]);
        }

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

        FindingRetest::create([
            'uat_finding_id' => $finding->id,
            'test_case_id' => $testCase->id,
            'result' => $data['result'],
            'notes' => $data['notes'] ?? null,
            'retest_build' => $data['retest_build'] ?? null,
            'test_date' => $data['test_date'] ?? now()->toDateString(),
            'tester_id' => $request->user()->id,
        ]);

        if ($data['result'] === TestCase::RESULT_PASSED) {
            $finding->retest_build = $data['retest_build'] ?? $finding->retest_build;
            $finding->retest_outcome = 'lulus';
            $finding->retest_task_status = 'done';
            $finding->save();
            $states->changeStatus($finding, 'selesai', $request->user(), [
                'retest_date' => $data['test_date'] ?? null,
            ]);
        } else {
            // Hasil uji ulang gagal: kembalikan ke developer dengan alasan penolakan.
            $finding->retest_build = $data['retest_build'] ?? $finding->retest_build;
            $finding->retest_outcome = 'gagal';
            $finding->retest_task_status = 'done';
            $finding->save();
            $states->changeStatus($finding, 'perlu_diperbaiki', $request->user(), [
                'rejection_reason' => $data['notes'] ?? 'Uji ulang gagal.',
            ]);
        }

        $this->storeAttachments($request, $finding);

        app(FindingWebhook::class)->notify($finding->fresh(), 'finding.retested');

        return back()->with('status', 'Uji ulang tercatat untuk '.($testCase->test_id ?: 'test case #'.$testCase->id).'.');
    }

    public function destroy(Request $request, UatFinding $finding): RedirectResponse
    {
        $this->authorizeProject($finding);

        abort_if($request->user()->cannot('delete', $finding), 403);

        $this->authorizeFindingAccess($finding);

        $finding->delete();

        return redirect()->route('findings.index')
            ->with('status', 'Temuan berhasil dihapus dan dapat dikembalikan dari Recycle Bin.');
    }

    /**
     * Daftar tugas uji ulang untuk temuan berstatus Siap Diuji.
     */
    public function retestTasks(Request $request): View
    {
        $user = $request->user();

        $findings = UatFinding::query()
            ->visibleTo($user)
            ->where('status', 'siap_uji')
            ->when(! $user->isAdmin(), function ($query) use ($user) {
                $query->where(function ($inner) use ($user) {
                    $inner->where('retest_assignee_id', $user->id)
                        ->orWhereNull('retest_assignee_id');
                });
            })
            ->with(['testCase', 'assignee', 'retestAssignee', 'project'])
            ->orderBy('retest_date')
            ->orderBy('due_date')
            ->paginate(20);

        return view('findings.retest-tasks', ['findings' => $findings]);
    }

    /**
     * Daftar temuan terhapus (Recycle Bin).
     */
    public function deleted(Request $request): View
    {
        $findings = UatFinding::onlyTrashed()
            ->visibleTo($request->user())
            ->with(['testCase', 'project', 'assignee'])
            ->orderByDesc('deleted_at')
            ->paginate(20);

        return view('findings.deleted', ['findings' => $findings]);
    }

    /**
     * Kembalikan temuan dari Recycle Bin.
     */
    public function restore(Request $request, int $id): RedirectResponse
    {
        abort_if($request->user()->isDeveloper(), 403, 'Hanya tester atau admin yang dapat memulihkan temuan.');

        $finding = UatFinding::onlyTrashed()
            ->visibleTo($request->user())
            ->findOrFail($id);

        $this->authorizeProject($finding);
        abort_if($request->user()->cannot('delete', $finding), 403);

        $finding->restore();

        UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_UPDATED, [
            'Dikembalikan' => ['old' => 'Terhapus', 'new' => 'Aktif'],
        ], $request->user());

        return back()->with('status', 'Temuan berhasil dikembalikan.');
    }

    public function pushTracker(Request $request, UatFinding $finding, FindingIssueTracker $tracker): RedirectResponse
    {
        $this->authorizeProject($finding);
        $this->authorizeFindingAccess($finding);
        abort_if($request->user()->cannot('update', $finding), 403);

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
            'Issue Key' => ['old' => 'â€”', 'new' => $key ?: 'â€”'],
            'Issue URL' => ['old' => 'â€”', 'new' => $url ?: 'â€”'],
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

    private function authorizeProject(UatFinding $finding): void
    {
        $project = $finding->effectiveProject();

        abort_if($project && ! $project->isVisibleTo(request()->user()), 403);
    }

    /**
     * Pastikan proyek/test case yang dirujuk berada dalam jangkauan pengguna.
     *
     * @param  array<string, mixed>  $data
     */
    private function ensureVisibleReferences(Request $request, array $data): void
    {
        $user = $request->user();

        if (! empty($data['test_case_id'])) {
            $testCase = TestCase::find($data['test_case_id']);

            abort_if($testCase && ! $user->can('view', $testCase), 403, 'Test case tidak dapat diakses.');
        }

        if (! empty($data['test_project_id'])) {
            $project = TestProject::find($data['test_project_id']);

            abort_if($project && ! $project->isVisibleTo($user), 403, 'Proyek tidak dapat diakses.');
        }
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
     * Jumlah hari SLA berdasarkan prioritas (dipertahankan sebagai snapshot).
     */
    private function slaDaysFor(string $severity, string $priority): ?int
    {
        $days = (int) config('uat.priority_sla_days.'.$priority, 0);

        if ($days > 0) {
            return $days;
        }

        $days = (int) config('uat.sla_days.'.$severity, 0);

        return $days > 0 ? $days : null;
    }

    /**
     * Sinkronkan tag dan pengamat (CC) temuan.
     */
    private function syncTagsAndWatchers(Request $request, UatFinding $finding): void
    {
        if ($request->has('tag_ids')) {
            $tagIds = array_filter(array_map('intval', (array) $request->input('tag_ids', [])));

            $finding->tags()->sync($tagIds);
        }

        if ($request->has('watcher_ids')) {
            $watcherIds = array_filter(array_map('intval', (array) $request->input('watcher_ids', [])));

            $finding->watchers()->sync($watcherIds);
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
     * Urutan daftar temuan. Developer melihat urutan prioritas â†’ estimasi
     * waktu pengerjaan â†’ deadline.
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
            'priority' => in_array($request->query('priority'), array_keys(UatFinding::PRIORITIES), true) ? $request->query('priority') : null,
            'assignee_id' => $request->filled('assignee_id') ? (int) $request->query('assignee_id') : null,
            'project_id' => $request->filled('project_id') ? (int) $request->query('project_id') : null,
            'module' => $request->filled('module') ? trim((string) $request->query('module')) : null,
            'cycle_id' => $request->filled('cycle_id') ? (int) $request->query('cycle_id') : null,
            'overdue' => $request->boolean('overdue'),
            'from' => $request->filled('from') ? (string) $request->query('from') : null,
            'to' => $request->filled('to') ? (string) $request->query('to') : null,
            'q' => $request->filled('q') ? trim((string) $request->query('q')) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function query(array $filters): Builder
    {
        return UatFinding::query()
            ->visibleTo(auth()->user())
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['severity'] ?? null, fn ($query, $severity) => $query->where('severity', $severity))
            ->when($filters['priority'] ?? null, fn ($query, $priority) => $query->where('priority', $priority))
            ->when($filters['assignee_id'] ?? null, fn ($query, $id) => $query->where('assignee_id', $id))
            ->when($filters['project_id'] ?? null, fn ($query, $id) => $query->where('test_project_id', $id))
            ->when($filters['cycle_id'] ?? null, fn ($query, $id) => $query->where('uat_cycle_id', $id))
            ->when($filters['overdue'] ?? false, fn ($query) => $query->open()
                ->whereNotNull('uat_findings.due_date')
                ->whereDate('uat_findings.due_date', '<', now()))
            ->when($filters['module'] ?? null, fn ($query, $module) => $query->whereHas(
                'testCase',
                fn ($inner) => $inner->where('module', $module)
            ))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('uat_findings.created_at', '>=', $from.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('uat_findings.created_at', '<=', $to.' 23:59:59'))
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
            $labels[] = 'Dibuat: '.($filters['from'] ?: 'â€¦').' s.d. '.($filters['to'] ?: 'â€¦');
        }

        if ($filters['q']) {
            $labels[] = 'Pencarian: "'.$filters['q'].'"';
        }

        $stats = $this->stats($filters);

        return [$findings, [
            'filter_label' => $labels === [] ? 'Semua temuan' : implode(' Â· ', $labels),
            'exported_at' => Carbon::now()->format('d/m/Y H:i'),
            'exported_by' => $request->user()->name,
            'summary' => $stats['total'].' temuan Â· '.$stats['open'].' terbuka Â· '.$stats['ready'].' siap diuji Â· '.$stats['overdue'].' melewati target',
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
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'size' => $file->getSize(),
                'uploaded_by' => $request->user()->id,
            ]);

            UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_ATTACHMENT_ADDED, [
                'Lampiran' => ['old' => 'â€”', 'new' => $attachment->original_name],
            ], $request->user());
        }
    }
}
