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
use App\Services\ChangeManagementNotifier;
use App\Services\TestCaseRunRecorder;
use App\Services\TestCaseVersionRecorder;
use App\Services\TestCaseWebhook;
use App\Support\TestCaseAuditLogger;
use App\Support\TestCaseFilters;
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
                'no' => (int) TestCase::max('no') + 1,
            ]),
            'projects' => TestProject::query()->visibleTo(request()->user())->orderBy('name')->get(),
            'suites' => \App\Models\TestSuite::query()->with('project')->whereIn('test_project_id', TestProject::query()->visibleTo(request()->user())->pluck('id'))->orderBy('name')->get(),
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

        return view('test-cases.form', [
            'testCase' => $copy,
            'projects' => TestProject::query()->visibleTo($request->user())->orderBy('name')->get(),
            'suites' => \App\Models\TestSuite::query()->with('project')->whereIn('test_project_id', TestProject::query()->visibleTo($request->user())->pluck('id'))->orderBy('name')->get(),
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
    public function quickUpdate(Request $request, TestCase $testCase): RedirectResponse
    {
        $this->authorize('update', $testCase);

        if ($testCase->isFrozenFor($request->user())) {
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
            return redirect()->route('test-cases.show', $testCase)
                ->with('status', 'Tidak ada perubahan pada hasil eksekusi.');
        }

        app(TestCaseRunRecorder::class)->recordIfChanged($testCase, $updates, $request->user());

        $testCase->update($updates + ['updated_by' => $request->user()->id]);
        TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_UPDATED, $changes);

        app(TestCaseWebhook::class)->notify($testCase->fresh(), 'test_case.updated');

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
