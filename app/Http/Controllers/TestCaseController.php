<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTestCaseRequest;
use App\Http\Requests\UpdateTestCaseRequest;
use App\Models\Requirement;
use App\Models\SavedFilter;
use App\Models\Tag;
use App\Models\TestCase;
use App\Models\TestCaseAudit;
use App\Models\TestProject;
use App\Models\UatCycle;
use App\Models\User;
use App\Services\AiClient;
use App\Services\ChangeManagementNotifier;
use App\Services\NotificationService;
use App\Services\TestCaseRunRecorder;
use App\Services\TestCaseVersionRecorder;
use App\Services\TestCaseWebhook;
use App\Support\TestCaseAuditLogger;
use App\Support\TestCaseFilters;
use App\Services\TestCaseRiskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TestCaseController extends Controller
{
    public function index(Request $request): View
    {
        $filters = TestCaseFilters::fromRequest($request);

        $testCases = TestCase::query()
            ->visibleTo($request->user())
            ->with('project')
            ->with('tags')
            ->filter($filters)
            ->ordered()
            ->paginate(15)
            ->withQueryString();

        return view('test-cases.index', [
            'testCases' => $testCases,
            'filters' => $filters,
            'projects' => TestProject::query()->visibleTo($request->user())->orderBy('name')->get(),
            'modules' => TestCase::query()->visibleTo($request->user())->whereNotNull('module')->distinct()->orderBy('module')->pluck('module'),
            'testers' => User::query()->where('is_active', true)->orderBy('name')->get(),
            'tags' => Tag::query()->orderBy('name')->get(),
            'cycles' => UatCycle::query()->orderByDesc('id')->get(),
            'requirements' => Requirement::query()->orderBy('code')->get(),
            'savedFilters' => SavedFilter::query()
                ->with('user:id,name')
                ->where(function ($query) use ($request) {
                    $query->where('user_id', $request->user()->id)
                        ->orWhere('is_shared', true);
                })
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function quickRun(Request $request): View
    {
        $user = $request->user();
        $filters = [
            'project_id' => $request->integer('project_id') ?: null,
            'module' => trim((string) $request->query('module', '')),
            'result' => trim((string) $request->query('result', '')),
        ];

        $cases = TestCase::query()
            ->visibleTo($user)
            ->with('project:id,name')
            ->when($filters['project_id'], fn ($query, $id) => $query->where('test_project_id', $id))
            ->when($filters['module'] !== '', fn ($query) => $query->where('module', $filters['module']))
            ->when($filters['result'] !== '', fn ($query) => $query->where('result', $filters['result']))
            ->orderBy('module')
            ->orderBy('no')
            ->orderBy('id')
            ->limit(200)
            ->get(['id', 'test_project_id', 'no', 'module', 'test_id', 'function_name', 'script_test', 'procedure_test', 'expected_result', 'result', 'actual_result', 'test_date', 'approval_status']);

        $payload = $cases->map(fn (TestCase $case) => [
            'id' => $case->id,
            'test_id' => $case->test_id ?: '#'.$case->id,
            'module' => $case->module ?: '—',
            'function_name' => $case->function_name ?: '—',
            'script_test' => $case->script_test ?: '',
            'procedure_test' => $case->procedure_test ?: '',
            'expected_result' => $case->expected_result ?: '',
            'result' => $case->result,
            'actual_result' => $case->actual_result ?: '',
            'project' => $case->project?->name,
            'url' => route('test-cases.show', $case),
        ])->values();

        return view('test-cases.quick-run', [
            'cases' => $payload,
            'filters' => $filters,
            'projects' => TestProject::query()->visibleTo($user)->orderBy('name')->get(),
            'modules' => TestCase::query()->visibleTo($user)->whereNotNull('module')->distinct()->orderBy('module')->pluck('module'),
        ]);
    }

    public function risk(Request $request): View
    {
        $projectId = $request->integer('project_id') ?: null;
        $rows = app(TestCaseRiskService::class)->scores($request->user(), $projectId);

        return view('test-cases.risk', [
            'rows' => $rows,
            'projectId' => $projectId,
            'projects' => TestProject::query()->visibleTo($request->user())->orderBy('name')->get(),
        ]);
    }

    public function deleted(Request $request): View
    {
        $cases = TestCase::onlyTrashed()
            ->visibleTo($request->user())
            ->with('project')
            ->orderByDesc('deleted_at')
            ->paginate(20);

        return view('test-cases.deleted', ['cases' => $cases]);
    }

    public function restore(Request $request, int $id): RedirectResponse
    {
        $case = TestCase::onlyTrashed()
            ->visibleTo($request->user())
            ->findOrFail($id);
        $this->authorize('delete', $case);

        $case->restore();

        return back()->with('status', 'Test case '.($case->test_id ?: '#'.$case->id).' dikembalikan.');
    }

    public function create(): View
    {
        return view('test-cases.form', [
            'testCase' => new TestCase([
                'test_date' => Carbon::today(),
                'type' => 'Positif',
                'result' => TestCase::RESULT_NOT_RUN,
                'approval_status' => TestCase::APPROVAL_DRAFT,
                'no' => (int) TestCase::max('no') + 1,
            ]),
            'projects' => TestProject::query()->visibleTo(request()->user())->orderBy('name')->get(),
            'suites' => \App\Models\TestSuite::query()->with('project')->whereIn('test_project_id', TestProject::query()->visibleTo(request()->user())->pluck('id'))->orderBy('name')->get(),
            'requirements' => Requirement::query()->orderBy('code')->get(['id', 'code', 'title', 'test_project_id']),
            'aiReady' => app(AiClient::class)->isConfigured(),
        ]);
    }

    public function store(StoreTestCaseRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['datasets'] = TestCase::parseDatasets($request->input('datasets_text'));
        unset($data['datasets_text']);
        $this->ensureVisibleProject($request, $data['test_project_id'] ?? null);
        $this->ensureSuiteBelongsToProject($data['test_suite_id'] ?? null, $data['test_project_id'] ?? null);
        $data['regression_flag'] = $request->boolean('regression_flag');
        $data['risk_level'] = $data['risk_level'] ?? 'medium';
        $data['approval_status'] = TestCase::APPROVAL_DRAFT;
        $data['created_by'] = $request->user()->id;
        $data['updated_by'] = $request->user()->id;

        $testCase = TestCase::create($data);

        TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_CREATED);

        return redirect()->route('test-cases.show', $testCase)
            ->with('status', 'Test case berhasil dibuat.');
    }

    public function copy(Request $request, TestCase $testCase): View
    {
        $this->authorize('view', $testCase);

        $copy = $testCase->replicate();
        $copy->no = (int) TestCase::max('no') + 1;
        $copy->test_id = $testCase->test_id ? $testCase->test_id.'-COPY' : null;
        $copy->result = TestCase::RESULT_NOT_RUN;
        $copy->actual_result = null;
        $copy->tester_name = null;
        $copy->test_date = Carbon::today();
        $copy->evidence = null;
        $copy->evidence_path = null;
        $copy->evidence_original_name = null;
        $copy->created_by = null;
        $copy->updated_by = null;
        $copy->approval_status = TestCase::APPROVAL_DRAFT;
        $copy->submitted_by = null;
        $copy->submitted_at = null;
        $copy->reviewed_by = null;
        $copy->reviewed_at = null;
        $copy->review_notes = null;

        return view('test-cases.form', [
            'testCase' => $copy,
            'projects' => TestProject::query()->visibleTo($request->user())->orderBy('name')->get(),
            'suites' => \App\Models\TestSuite::query()->with('project')->whereIn('test_project_id', TestProject::query()->visibleTo($request->user())->pluck('id'))->orderBy('name')->get(),
            'requirements' => Requirement::query()->orderBy('code')->get(['id', 'code', 'title', 'test_project_id']),
            'aiReady' => app(AiClient::class)->isConfigured(),
            'source' => $testCase,
        ]);
    }

    public function show(TestCase $testCase): View
    {
        $this->authorize('view', $testCase);

        $testCase->load([
            'project',
            'suite',
            'creator',
            'tester',
            'evidences.uploader',
            'runs.tester',
            'findings.assignee',
            'steps',
            'requirements',
            'tags',
            'cycles',
            'audits' => fn ($query) => $query->with('user')->latest()->limit(20),
        ]);

        return view('test-cases.show', [
            'testCase' => $testCase,
            'testers' => User::query()->where('is_active', true)->orderBy('name')->get(),
            'availableRequirements' => Requirement::query()->orderBy('code')->get(),
        ]);
    }

    public function edit(TestCase $testCase): View
    {
        $this->authorize('update', $testCase);

        return view('test-cases.form', [
            'testCase' => $testCase,
            'projects' => TestProject::query()->visibleTo(request()->user())->orderBy('name')->get(),
            'suites' => \App\Models\TestSuite::query()->with('project')->whereIn('test_project_id', TestProject::query()->visibleTo(request()->user())->pluck('id'))->orderBy('name')->get(),
            'requirements' => Requirement::query()->orderBy('code')->get(['id', 'code', 'title', 'test_project_id']),
            'aiReady' => app(AiClient::class)->isConfigured(),
        ]);
    }

    /**
     * Kartu test case siap cetak untuk eksekusi manual.
     */
    public function printable(TestCase $testCase): View
    {
        $this->authorize('view', $testCase);

        $testCase->load(['project', 'steps', 'requirements', 'tags']);

        return view('test-cases.print', ['testCase' => $testCase]);
    }

    public function update(UpdateTestCaseRequest $request, TestCase $testCase): RedirectResponse
    {
        $this->authorize('update', $testCase);

        if ($testCase->isFrozenFor($request->user())) {
            return back()->withErrors(['change' => 'Test case berada pada ronde UAT yang sudah ditutup. Perubahan hanya dapat dilakukan administrator.']);
        }

        $data = $request->validated();
        $data['datasets'] = TestCase::parseDatasets($request->input('datasets_text'));
        unset($data['datasets_text']);
        $this->ensureVisibleProject($request, $data['test_project_id'] ?? null);
        $this->ensureSuiteBelongsToProject($data['test_suite_id'] ?? null, $data['test_project_id'] ?? $testCase->test_project_id);
        $data['regression_flag'] = $request->boolean('regression_flag');
        $data['risk_level'] = $data['risk_level'] ?? $testCase->risk_level ?? 'medium';

        // Perubahan isi test case yang sudah Approved mengembalikannya ke Draft.
        if ($testCase->isApproved()) {
            $contentFields = ['module', 'function_name', 'test_id', 'type', 'script_test', 'procedure_test', 'expected_result'];
            $contentChanged = false;
            foreach ($contentFields as $field) {
                if (array_key_exists($field, $data) && (string) $data[$field] !== (string) $testCase->{$field}) {
                    $contentChanged = true;
                    break;
                }
            }
            if ($contentChanged) {
                $data['approval_status'] = TestCase::APPROVAL_DRAFT;
                $data['submitted_by'] = null;
                $data['submitted_at'] = null;
                $data['reviewed_by'] = null;
                $data['reviewed_at'] = null;
                $data['review_notes'] = null;
            }
        }

        $changes = TestCaseAuditLogger::diff($testCase, $data);
        $data['updated_by'] = $request->user()->id;

        app(TestCaseRunRecorder::class)->recordIfChanged(
            $testCase,
            array_intersect_key($data, array_flip(['result', 'test_date', 'actual_result', 'tester_name', 'build_version', 'environment'])),
            $request->user()
        );

        $testCase->update($data);

        if ($changes !== []) {
            TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_UPDATED, $changes);
        }

        app(TestCaseVersionRecorder::class)->recordIfChanged($testCase->fresh(), $request->user());

        app(TestCaseWebhook::class)->notify($testCase->fresh(), 'test_case.updated');

        if ($changes !== []) {
            app(ChangeManagementNotifier::class)->notifyTestCaseChange($testCase->fresh(), array_keys($changes));
        }

        return redirect()->route('test-cases.show', $testCase)
            ->with('status', 'Test case berhasil diperbarui.');
    }

    /**
     * Perbarui hasil eksekusi (status, tanggal uji & catatan) langsung dari halaman detail.
     */
    public function quickUpdate(Request $request, TestCase $testCase): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $testCase);

        if ($testCase->isFrozenFor($request->user())) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Test case berada pada ronde UAT yang sudah ditutup.'], 423);
            }

            return back()->withErrors(['change' => 'Test case berada pada ronde UAT yang sudah ditutup. Perubahan hanya dapat dilakukan administrator.']);
        }

        $data = $request->validate([
            'result' => ['required', Rule::in(TestCase::RESULTS)],
            'test_date' => ['nullable', 'date'],
            'actual_result' => ['nullable', 'string'],
            'tester_name' => ['nullable', 'string', 'max:100'],
        ]);

        $updates = [
            'result' => $data['result'],
            'test_date' => $data['test_date'] ?? null,
            'actual_result' => $data['actual_result'] ?? null,
            'tester_name' => $data['tester_name'] ?? null,
        ];

        $changes = TestCaseAuditLogger::diff($testCase, $updates);

        if ($changes === []) {
            if ($request->expectsJson()) {
                return response()->json(['status' => 'unchanged', 'result' => $testCase->result, 'actual_result' => $testCase->actual_result]);
            }

            return redirect()->route('test-cases.show', $testCase)
                ->with('status', 'Tidak ada perubahan pada hasil eksekusi.');
        }

        app(TestCaseRunRecorder::class)->recordIfChanged($testCase, $updates, $request->user());

        $testCase->update($updates + ['updated_by' => $request->user()->id]);
        TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_UPDATED, $changes);

        app(TestCaseWebhook::class)->notify($testCase->fresh(), 'test_case.updated');

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'updated',
                'result' => $testCase->fresh()->result,
                'actual_result' => $testCase->fresh()->actual_result,
            ]);
        }

        return redirect()->route('test-cases.show', $testCase)
            ->with('status', 'Hasil eksekusi berhasil diperbarui.');
    }

    public function destroy(TestCase $testCase): RedirectResponse
    {
        $this->authorize('delete', $testCase);

        // Hapus lunak: file evidence tetap disimpan agar dapat dipulihkan.
        TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_DELETED, [
            'Test Case' => ['old' => $testCase->test_id, 'new' => '—'],
        ]);

        $testCase->delete();

        return redirect()->route('test-cases.index')
            ->with('status', 'Test case berhasil dihapus (arsip, dapat dipulihkan admin).');
    }

    /**
     * Antrian test case yang menunggu review.
     */
    public function reviewQueue(Request $request): View
    {
        $cases = TestCase::query()
            ->visibleTo($request->user())
            ->with(['project', 'submitter', 'creator'])
            ->whereIn('approval_status', [TestCase::APPROVAL_REVIEW, TestCase::APPROVAL_REJECTED])
            ->orderByRaw("case when approval_status = 'review' then 0 else 1 end")
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(20);

        return view('test-cases.review', [
            'cases' => $cases,
            'canReview' => $request->user()->isAdmin() || in_array($request->user()->role, ['tester', 'admin'], true),
        ]);
    }

    /**
     * Ajukan test case untuk review/approval.
     */
    public function submitReview(Request $request, TestCase $testCase, NotificationService $notifications): RedirectResponse
    {
        $this->authorize('update', $testCase);

        if (! in_array($testCase->approval_status, [TestCase::APPROVAL_DRAFT, TestCase::APPROVAL_REJECTED], true)) {
            return back()->withErrors(['approval' => 'Test case ini sudah diajukan atau sudah disetujui.']);
        }

        $previous = $testCase->approval_status;
        $testCase->update([
            'approval_status' => TestCase::APPROVAL_REVIEW,
            'submitted_by' => $request->user()->id,
            'submitted_at' => now(),
            'reviewed_by' => null,
            'reviewed_at' => null,
            'updated_by' => $request->user()->id,
        ]);

        TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_UPDATED, [
            'Approval' => ['old' => TestCase::APPROVAL_STATUSES[$previous] ?? $previous, 'new' => TestCase::APPROVAL_STATUSES[TestCase::APPROVAL_REVIEW]],
        ]);

        $recipients = $this->reviewers($testCase)->reject(fn (User $user) => $user->id === $request->user()->id);

        $notifications->notifyMany(
            $recipients,
            'test_case_approval',
            'Test case menunggu review: '.($testCase->test_id ?: '#'.$testCase->id),
            ($testCase->module ?: '-').' · '.($testCase->function_name ?: $testCase->script_test),
            route('test-cases.show', $testCase),
        );

        return back()->with('status', 'Test case diajukan untuk review.');
    }

    /**
     * Setujui test case.
     */
    public function approve(Request $request, TestCase $testCase, NotificationService $notifications): RedirectResponse
    {
        $this->authorizeReviewer($request, $testCase);

        if ($testCase->approval_status !== TestCase::APPROVAL_REVIEW) {
            return back()->withErrors(['approval' => 'Hanya test case berstatus Menunggu Review yang dapat disetujui.']);
        }

        $data = $request->validate(['review_notes' => ['nullable', 'string', 'max:2000']]);

        $testCase->update([
            'approval_status' => TestCase::APPROVAL_APPROVED,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_notes' => $data['review_notes'] ?? null,
            'updated_by' => $request->user()->id,
        ]);

        TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_UPDATED, [
            'Approval' => ['old' => TestCase::APPROVAL_STATUSES[TestCase::APPROVAL_REVIEW], 'new' => TestCase::APPROVAL_STATUSES[TestCase::APPROVAL_APPROVED]],
        ]);

        $this->notifyApprovalResult($testCase, $request->user()->id, 'Test case disetujui: ', $notifications);

        return back()->with('status', 'Test case disetujui.');
    }

    /**
     * Tolak test case dan minta revisi.
     */
    public function reject(Request $request, TestCase $testCase, NotificationService $notifications): RedirectResponse
    {
        $this->authorizeReviewer($request, $testCase);

        if ($testCase->approval_status !== TestCase::APPROVAL_REVIEW) {
            return back()->withErrors(['approval' => 'Hanya test case berstatus Menunggu Review yang dapat diminta revisi.']);
        }

        $data = $request->validate(['review_notes' => ['required', 'string', 'max:2000']], [
            'review_notes.required' => 'Tuliskan catatan revisi untuk pembuat test case.',
        ]);

        $testCase->update([
            'approval_status' => TestCase::APPROVAL_REJECTED,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_notes' => $data['review_notes'],
            'updated_by' => $request->user()->id,
        ]);

        TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_UPDATED, [
            'Approval' => ['old' => TestCase::APPROVAL_STATUSES[TestCase::APPROVAL_REVIEW], 'new' => TestCase::APPROVAL_STATUSES[TestCase::APPROVAL_REJECTED]],
        ]);

        $this->notifyApprovalResult($testCase, $request->user()->id, 'Test case perlu revisi: ', $notifications);

        return back()->with('status', 'Test case dikembalikan untuk revisi.');
    }

    private function authorizeReviewer(Request $request, TestCase $testCase): void
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return;
        }

        $project = $testCase->project;

        if ($project) {
            abort_unless(in_array($user->projectRole($project->id), ['approver', 'admin'], true), 403, 'Hanya approver proyek atau admin yang dapat mereview test case.');

            return;
        }

        abort_unless(in_array($user->role, ['tester', 'admin'], true), 403, 'Hanya approver atau admin yang dapat mereview test case.');
    }

    /**
     * @return \Illuminate\Support\Collection<int, User>
     */
    private function reviewers(TestCase $testCase)
    {
        $users = User::query()->where('role', User::ROLE_ADMIN)->where('is_active', true)->get();

        if ($testCase->test_project_id) {
            $project = TestProject::find($testCase->test_project_id);
            if ($project) {
                $users = $users->merge(
                    $project->members()->wherePivotIn('role', ['approver', 'admin'])->where('users.is_active', true)->get()
                );
            }
        }

        return $users->filter()->unique('id')->values();
    }

    private function notifyApprovalResult(TestCase $testCase, int $actorId, string $prefix, NotificationService $notifications): void
    {
        $recipients = User::query()
            ->whereIn('id', array_filter([$testCase->submitted_by, $testCase->created_by]))
            ->where('id', '!=', $actorId)
            ->get();

        $notifications->notifyMany(
            $recipients,
            'test_case_approval',
            $prefix.($testCase->test_id ?: '#'.$testCase->id),
            $testCase->review_notes ?: ($testCase->module ?: '-'),
            route('test-cases.show', $testCase),
        );
    }

    private function ensureSuiteBelongsToProject(mixed $suiteId, mixed $projectId): void
    {
        if (! $suiteId) {
            return;
        }

        $suite = \App\Models\TestSuite::find($suiteId);

        abort_if($suite && (int) $suite->test_project_id !== (int) $projectId, 422, 'Suite harus berasal dari proyek yang dipilih.');
    }

    private function ensureVisibleProject(Request $request, mixed $projectId): void
    {
        if (! $projectId) {
            return;
        }

        $project = TestProject::find($projectId);

        abort_if($project && ! $project->isVisibleTo($request->user()), 403, 'Proyek tidak dapat diakses.');

        if ($project && ! $request->user()->isAdmin() && $request->user()->projectRole($project->id) === 'viewer') {
            abort(403, 'Peran viewer hanya dapat membaca.');
        }
    }
}
