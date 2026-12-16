<?php

namespace App\Http\Controllers;

use App\Models\StepTemplate;
use App\Models\TestProject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StepTemplateController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'test_project_id' => ['nullable', 'integer', 'exists:test_projects,id'],
            'module' => ['nullable', 'string', 'max:150'],
            'action' => ['required', 'string', 'max:2000'],
            'expected_result' => ['nullable', 'string', 'max:2000'],
        ]);

        if (! empty($data['test_project_id'])) {
            $project = TestProject::find($data['test_project_id']);
            abort_if($project && ! $project->isVisibleTo($request->user()), 403, 'Proyek tidak dapat diakses.');
        }

        StepTemplate::create($data + ['created_by' => $request->user()->id]);

        return back()->with('status', 'Pustaka langkah berhasil disimpan.');
    }

    public function destroy(Request $request, StepTemplate $stepTemplate): RedirectResponse
    {
        abort_if(
            ! $request->user()->isAdmin() && (int) $stepTemplate->created_by !== (int) $request->user()->id,
            403,
            'Pustaka langkah hanya dapat dihapus oleh pembuatnya atau admin.'
        );

        $stepTemplate->delete();

        return back()->with('status', 'Pustaka langkah berhasil dihapus.');
    }
}
