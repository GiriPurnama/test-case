<?php

namespace App\Http\Controllers;

use App\Models\TestCase;
use App\Models\TestCaseAudit;
use App\Services\TestCaseRunRecorder;
use App\Services\TestCaseWebhook;
use App\Support\TestCaseAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TestCaseRunController extends Controller
{
    /**
     * Catat hasil uji ulang (run) baru untuk sebuah test case.
     */
    public function store(Request $request, TestCase $testCase): RedirectResponse
    {
        $this->authorize('update', $testCase);

        if ($testCase->isFrozenFor($request->user())) {
            return back()->withErrors(['change' => 'Test case berada pada ronde UAT yang sudah ditutup. Perubahan hanya dapat dilakukan administrator.']);
        }

        $data = $request->validate([
            'result' => ['required', Rule::in(TestCase::RESULTS)],
            'test_date' => ['nullable', 'date'],
            'actual_result' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);

        $updates = [
            'result' => $data['result'],
            'test_date' => $data['test_date'] ?? $testCase->test_date?->toDateString(),
            'actual_result' => $data['actual_result'] ?? $testCase->actual_result,
        ];

        app(TestCaseRunRecorder::class)->record($testCase, $updates + ['notes' => $data['notes'] ?? null], $request->user());

        $changes = TestCaseAuditLogger::diff($testCase, $updates);

        if ($changes !== []) {
            $testCase->update($updates + ['updated_by' => $request->user()->id]);
            TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_UPDATED, $changes);
        }

        app(TestCaseWebhook::class)->notify($testCase->fresh(), 'test_case.run');

        return back()->with('status', 'Riwayat uji ulang berhasil dicatat.');
    }
}
