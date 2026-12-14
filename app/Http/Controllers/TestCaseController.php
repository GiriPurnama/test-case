<?php

namespace App\Http\Controllers;

use App\Models\Requirement;
use App\Models\SavedFilter;
use App\Models\Tag;
use App\Models\TestCase;
use App\Models\TestCaseAudit;
use App\Models\TestProject;
use App\Models\UatCycle;
use App\Models\User;
use App\Services\TestCaseRunRecorder;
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
            ->with('project')
            ->with('tags')
            ->filter($filters)
            ->ordered()
            ->paginate(15)
            ->withQueryString();

        return view('test-cases.index', [
            'testCases' => $testCases,
            'filters' => $filters,
            'projects' => TestProject::orderBy('name')->get(),
            'modules' => TestCase::query()->whereNotNull('module')->distinct()->orderBy('module')->pluck('module'),
            'testers' => User::query()->where('is_active', true)->orderBy('name')->get(),
            'tags' => Tag::query()->orderBy('name')->get(),
            'cycles' => UatCycle::query()->orderByDesc('id')->get(),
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

    public function create(): View
    {
        return view('test-cases.form', [
            'testCase' => new TestCase([
                'test_date' => Carbon::today(),
                'type' => 'Positif',
                'result' => TestCase::RESULT_NOT_RUN,
                'no' => (int) TestCase::max('no') + 1,
            ]),
            'projects' => TestProject::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['created_by'] = $request->user()->id;
        $data['updated_by'] = $request->user()->id;

        $testCase = TestCase::create($data);

        TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_CREATED);

        return redirect()->route('test-cases.show', $testCase)
            ->with('status', 'Test case berhasil dibuat.');
    }

    public function copy(TestCase $testCase): View
    {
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
            'projects' => TestProject::orderBy('name')->get(),
            'source' => $testCase,
        ]);
    }

    public function show(TestCase $testCase): View
    {
        $testCase->load([
            'project',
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
        return view('test-cases.form', [
            'testCase' => $testCase,
            'projects' => TestProject::orderBy('name')->get(),
        ]);
    }

    /**
     * Kartu test case siap cetak untuk eksekusi manual.
     */
    public function printable(TestCase $testCase): View
    {
        $testCase->load(['project', 'steps', 'requirements', 'tags']);

        return view('test-cases.print', ['testCase' => $testCase]);
    }

    public function update(Request $request, TestCase $testCase): RedirectResponse
    {
        $data = $this->validated($request);
        $changes = TestCaseAuditLogger::diff($testCase, $data);
        $data['updated_by'] = $request->user()->id;

        app(TestCaseRunRecorder::class)->recordIfChanged(
            $testCase,
            array_intersect_key($data, array_flip(['result', 'test_date', 'actual_result', 'tester_name'])),
            $request->user()
        );

        $testCase->update($data);

        if ($changes !== []) {
            TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_UPDATED, $changes);
        }

        app(TestCaseWebhook::class)->notify($testCase->fresh(), 'test_case.updated');

        return redirect()->route('test-cases.show', $testCase)
            ->with('status', 'Test case berhasil diperbarui.');
    }

    /**
     * Perbarui hasil eksekusi (status, tanggal uji & catatan) langsung dari halaman detail.
     */
    public function quickUpdate(Request $request, TestCase $testCase): RedirectResponse
    {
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
        foreach ($testCase->evidences as $evidence) {
            Storage::disk('local')->delete($evidence->path);
        }

        $testCase->delete();

        return redirect()->route('test-cases.index')
            ->with('status', 'Test case berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'test_project_id' => ['nullable', 'integer', 'exists:test_projects,id'],
            'no' => ['nullable', 'integer', 'min:1'],
            'module' => ['required', 'string', 'max:150'],
            'feature_code' => ['nullable', 'string', 'max:50'],
            'function_name' => ['nullable', 'string', 'max:200'],
            'test_id' => ['required', 'string', 'max:50'],
            'reference' => ['nullable', 'string', 'max:100'],
            'type' => ['required', Rule::in(TestCase::TYPES)],
            'script_test' => ['required', 'string'],
            'procedure_test' => ['nullable', 'string'],
            'expected_result' => ['nullable', 'string'],
            'result' => ['required', Rule::in(TestCase::RESULTS)],
            'actual_result' => ['nullable', 'string'],
            'tester_name' => ['nullable', 'string', 'max:100'],
            'test_date' => ['nullable', 'date'],
            'evidence' => ['nullable', 'string'],
        ]);

        if (empty($data['test_date']) && $data['result'] !== TestCase::RESULT_NOT_RUN) {
            $data['test_date'] = Carbon::today()->toDateString();
        }

        return $data;
    }
}
