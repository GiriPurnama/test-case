<?php

namespace App\Http\Controllers;

use App\Mail\TestCaseAssigned;
use App\Models\TestCase;
use App\Models\User;
use App\Support\TestCaseAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class TestCaseAssignmentController extends Controller
{
    /**
     * Assign test case ke seorang tester (pengguna aktif).
     */
    public function update(Request $request, TestCase $testCase): RedirectResponse
    {
        $this->authorize('update', $testCase);

        if ($testCase->isFrozenFor($request->user())) {
            return back()->withErrors(['change' => 'Test case berada pada ronde UAT yang sudah ditutup. Perubahan hanya dapat dilakukan administrator.']);
        }

        $data = $request->validate([
            'tester_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $tester = $data['tester_id'] ? User::find($data['tester_id']) : null;

        $updates = [
            'tester_id' => $tester?->id,
            'tester_name' => $tester?->name,
            'assigned_at' => $tester ? now() : null,
        ];

        $changes = TestCaseAuditLogger::diff($testCase, $updates);

        $testCase->update($updates + ['updated_by' => $request->user()->id]);

        if ($changes !== []) {
            TestCaseAuditLogger::log($testCase, 'assigned', $changes);
        }

        if ($tester) {
            Mail::to($tester->email)->queue(new TestCaseAssigned($testCase->fresh(), $tester));
        }

        return back()->with('status', $tester
            ? 'Test case ditugaskan ke '.$tester->name.'.'
            : 'Penugasan test case dilepas.');
    }
}
