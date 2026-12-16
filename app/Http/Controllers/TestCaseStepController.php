<?php

namespace App\Http\Controllers;

use App\Models\StepTemplate;
use App\Models\TestCase;
use App\Models\TestCaseStep;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TestCaseStepController extends Controller
{
    public function index(TestCase $testCase): View
    {
        $this->authorize('view', $testCase);

        $testCase->load('steps.tester');

        return view('test-cases.steps', [
            'testCase' => $testCase,
            'stepTemplates' => StepTemplate::query()
                ->where(function ($query) use ($testCase) {
                    $query->whereNull('test_project_id')
                        ->when($testCase->test_project_id, fn ($inner, $id) => $inner->orWhere('test_project_id', $id));
                })
                ->orderBy('module')
                ->orderBy('action')
                ->get(),
        ]);
    }

    /**
     * Tambahkan langkah dari pustaka (reusable step).
     */
    public function applyTemplate(Request $request, TestCase $testCase): RedirectResponse
    {
        $this->authorize('update', $testCase);

        if ($testCase->isFrozenFor($request->user())) {
            return back()->withErrors(['change' => 'Test case berada pada ronde UAT yang sudah ditutup. Perubahan hanya dapat dilakukan administrator.']);
        }

        $data = $request->validate([
            'step_template_id' => ['required', 'integer', 'exists:step_templates,id'],
        ]);

        $template = StepTemplate::findOrFail($data['step_template_id']);
        $position = (int) $testCase->steps()->max('position') + 1;

        $testCase->steps()->create([
            'position' => $position,
            'step' => $template->action,
            'expected' => $template->expected_result,
            'status' => 'pending',
            'tester_id' => $request->user()->id,
        ]);

        return back()->with('status', 'Langkah dari pustaka berhasil ditambahkan.');
    }

    public function store(Request $request, TestCase $testCase): RedirectResponse
    {
        $this->authorize('update', $testCase);

        if ($testCase->isFrozenFor($request->user())) {
            return back()->withErrors(['change' => 'Test case berada pada ronde UAT yang sudah ditutup. Perubahan hanya dapat dilakukan administrator.']);
        }

        $data = $request->validate([
            'step' => ['required', 'string', 'max:2000'],
            'expected' => ['nullable', 'string', 'max:2000'],
        ]);

        $position = (int) $testCase->steps()->max('position') + 1;

        $testCase->steps()->create([
            'position' => $position,
            'step' => $data['step'],
            'expected' => $data['expected'] ?? null,
            'status' => 'pending',
            'tester_id' => $request->user()->id,
        ]);

        return back()->with('status', 'Langkah eksekusi berhasil ditambahkan.');
    }

    public function update(Request $request, TestCaseStep $step): RedirectResponse
    {
        $testCase = $step->testCase;
        abort_unless($testCase, 404);
        $this->authorize('update', $testCase);

        if ($testCase->isFrozenFor($request->user())) {
            return back()->withErrors(['change' => 'Test case berada pada ronde UAT yang sudah ditutup. Perubahan hanya dapat dilakukan administrator.']);
        }

        $data = $request->validate([
            'step' => ['required', 'string', 'max:2000'],
            'expected' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in(array_keys(TestCaseStep::STATUSES))],
            'note' => ['nullable', 'string', 'max:2000'],
            'position' => ['nullable', 'integer', 'min:1', 'max:999'],
        ]);

        $step->update([
            'step' => $data['step'],
            'expected' => $data['expected'] ?? null,
            'status' => $data['status'],
            'note' => $data['note'] ?? null,
            'position' => $data['position'] ?? $step->position,
        ]);

        $this->renumber($step->test_case_id);

        return back()->with('status', 'Langkah eksekusi berhasil diperbarui.');
    }

    public function destroy(TestCaseStep $step): RedirectResponse
    {
        $testCase = $step->testCase;
        abort_unless($testCase, 404);
        $this->authorize('update', $testCase);

        if ($testCase->isFrozenFor(request()->user())) {
            return back()->withErrors(['change' => 'Test case berada pada ronde UAT yang sudah ditutup. Perubahan hanya dapat dilakukan administrator.']);
        }

        $testCaseId = $step->test_case_id;
        $step->delete();

        $this->renumber($testCaseId);

        return back()->with('status', 'Langkah eksekusi berhasil dihapus.');
    }

    /**
     * Normalisasi urutan langkah (1..n) tanpa bentrok unique index.
     */
    private function renumber(int $testCaseId): void
    {
        $steps = TestCaseStep::where('test_case_id', $testCaseId)
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        foreach ($steps as $step) {
            $step->updateQuietly(['position' => $step->position + 1000]);
        }

        $position = 1;

        foreach ($steps as $step) {
            $step->updateQuietly(['position' => $position++]);
        }
    }
}
