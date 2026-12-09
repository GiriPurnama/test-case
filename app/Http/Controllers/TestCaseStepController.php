<?php

namespace App\Http\Controllers;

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
        $testCase->load('steps.tester');

        return view('test-cases.steps', ['testCase' => $testCase]);
    }

    public function store(Request $request, TestCase $testCase): RedirectResponse
    {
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
