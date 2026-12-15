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

        StepTemplate::create($data + ['created_by' => $request->user()->id]);

        return back()->with('status', 'Pustaka langkah berhasil disimpan.');
    }

    public function destroy(StepTemplate $stepTemplate): RedirectResponse
    {
        $stepTemplate->delete();

        return back()->with('status', 'Pustaka langkah berhasil dihapus.');
    }
}
