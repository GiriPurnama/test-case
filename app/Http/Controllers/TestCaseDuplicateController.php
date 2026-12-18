<?php

namespace App\Http\Controllers;

use App\Models\TestCase;
use App\Models\TestCaseAudit;
use App\Models\TestCaseDuplicateIgnore;
use App\Models\TestProject;
use App\Models\UatFinding;
use App\Services\TestCaseDuplicateService;
use App\Support\TestCaseAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TestCaseDuplicateController extends Controller
{
    public function index(Request $request, TestCaseDuplicateService $service): View
    {
        $projectId = $request->integer('project_id') ?: null;
        $pairs = $service->pairs($request->user(), $projectId);

        return view('test-cases.duplicates', [
            'pairs' => $pairs,
            'projectId' => $projectId,
            'projects' => TestProject::query()->visibleTo($request->user())->orderBy('name')->get(),
        ]);
    }

    public function merge(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'keep_id' => ['required', 'integer', 'exists:test_cases,id'],
            'duplicate_id' => ['required', 'integer', 'exists:test_cases,id', 'different:keep_id'],
        ]);

        $keep = TestCase::findOrFail($data['keep_id']);
        $duplicate = TestCase::findOrFail($data['duplicate_id']);
        $this->authorize('update', $keep);
        $this->authorize('update', $duplicate);

        if ((int) $keep->test_project_id !== (int) $duplicate->test_project_id) {
            return back()->withErrors(['duplicate' => 'Hanya test case dalam proyek yang sama yang dapat digabung.']);
        }

        $duplicateLabel = $duplicate->test_id ?: '#'.$duplicate->id;

        DB::transaction(function () use ($keep, $duplicate, $duplicateLabel) {
            UatFinding::withTrashed()
                ->where('test_case_id', $duplicate->id)
                ->update(['test_case_id' => $keep->id]);

            $keep->requirements()->syncWithoutDetaching($duplicate->requirements()->pluck('requirements.id')->all());
            $keep->cycles()->syncWithoutDetaching($duplicate->cycles()->pluck('uat_cycles.id')->all());
            $keep->tags()->syncWithoutDetaching($duplicate->tags()->pluck('tags.id')->all());

            TestCaseAuditLogger::log($keep, TestCaseAudit::ACTION_UPDATED, [
                'Digabung dari' => ['old' => '—', 'new' => $duplicateLabel],
            ]);

            TestCaseAuditLogger::log($duplicate, TestCaseAudit::ACTION_DELETED, [
                'Test Case' => ['old' => $duplicateLabel, 'new' => 'Digabung ke '.($keep->test_id ?: '#'.$keep->id)],
            ]);

            $duplicate->delete();
        });

        return redirect()->route('test-cases.duplicates', array_filter(['project_id' => $keep->test_project_id]))
            ->with('status', 'Test case '.$duplicateLabel.' digabung ke '.($keep->test_id ?: '#'.$keep->id).'.');
    }

    public function ignore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'a_id' => ['required', 'integer', 'exists:test_cases,id'],
            'b_id' => ['required', 'integer', 'exists:test_cases,id', 'different:a_id'],
        ]);

        $a = min((int) $data['a_id'], (int) $data['b_id']);
        $b = max((int) $data['a_id'], (int) $data['b_id']);

        TestCaseDuplicateIgnore::updateOrCreate(
            ['test_case_a_id' => $a, 'test_case_b_id' => $b],
            ['ignored_by' => $request->user()->id],
        );

        return back()->with('status', 'Pasangan test case ditandai bukan duplikat dan disembunyikan.');
    }
}
