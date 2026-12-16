<?php

namespace App\Http\Controllers;

use App\Models\ProjectEnvironment;
use App\Models\TestProject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EnvironmentController extends Controller
{
    public function index(): View
    {
        return view('settings.environments', [
            'projects' => TestProject::query()->orderBy('name')->get(),
            'environments' => ProjectEnvironment::query()->with('project')->orderBy('test_project_id')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'test_project_id' => ['required', 'integer', 'exists:test_projects,id'],
            'name' => ['required', 'string', 'max:100'],
            'base_url' => ['nullable', 'url', 'max:2048'],
        ]);

        if ($request->boolean('is_default')) {
            ProjectEnvironment::query()->where('test_project_id', $data['test_project_id'])->update(['is_default' => false]);
        }

        ProjectEnvironment::query()->updateOrCreate(
            ['test_project_id' => $data['test_project_id'], 'name' => $data['name']],
            ['base_url' => $data['base_url'] ?? null, 'is_default' => $request->boolean('is_default')]
        );

        return back()->with('status', 'Environment disimpan.');
    }

    public function destroy(ProjectEnvironment $environment): RedirectResponse
    {
        $environment->delete();

        return back()->with('status', 'Environment dihapus.');
    }
}
