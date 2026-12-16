<?php

namespace App\Http\Controllers;

use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\TestSuite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TestSuiteController extends Controller
{
    public function store(Request $request, TestProject $project): RedirectResponse
    {
        $this->authorizeManage($request, $project);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'parent_id' => ['nullable', 'integer', 'exists:test_suites,id'],
            'description' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        if (! empty($data['parent_id'])) {
            $parent = TestSuite::findOrFail($data['parent_id']);
            abort_if((int) $parent->test_project_id !== (int) $project->id, 422, 'Induk suite harus berasal dari proyek yang sama.');
        }

        $project->suites()->create([
            'parent_id' => $data['parent_id'] ?? null,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
        ]);

        return redirect()->route('projects.show', $project)->with('status', 'Suite berhasil ditambahkan.');
    }

    public function destroy(Request $request, TestProject $project, TestSuite $suite): RedirectResponse
    {
        $this->authorizeManage($request, $project);
        abort_if((int) $suite->test_project_id !== (int) $project->id, 404);

        TestCase::query()->where('test_suite_id', $suite->id)->update(['test_suite_id' => null]);
        TestSuite::query()->where('parent_id', $suite->id)->update(['parent_id' => $suite->parent_id]);
        $suite->delete();

        return redirect()->route('projects.show', $project)->with('status', 'Suite dihapus. Test case terkait menjadi tanpa suite.');
    }

    private function authorizeManage(Request $request, TestProject $project): void
    {
        $user = $request->user();
        abort_if($user->isDeveloper(), 403);
        abort_if(! $project->isVisibleTo($user), 403, 'Proyek tidak dapat diakses.');

        if (! $user->isAdmin() && $user->projectRole($project->id) === 'viewer') {
            abort(403, 'Peran viewer hanya dapat membaca.');
        }
    }
}
