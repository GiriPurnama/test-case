<?php

namespace App\Http\Controllers;

use App\Models\TestProject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TestProjectController extends Controller
{
    public function index(Request $request): View
    {
        $projects = TestProject::query()
            ->withCount('testCases')
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.trim((string) $request->query('q')).'%';
                $query->where(fn ($inner) => $inner
                    ->where('name', 'ilike', $term)
                    ->orWhere('work_order', 'ilike', $term)
                    ->orWhere('application_name', 'ilike', $term));
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('projects.index', ['projects' => $projects, 'q' => $request->query('q')]);
    }

    public function create(): View
    {
        return view('projects.form', ['project' => new TestProject]);
    }

    public function store(Request $request): RedirectResponse
    {
        $project = TestProject::create($this->validated($request));

        return redirect()->route('projects.index')->with('status', "Proyek {$project->name} berhasil dibuat.");
    }

    public function edit(TestProject $project): View
    {
        return view('projects.form', ['project' => $project]);
    }

    public function update(Request $request, TestProject $project): RedirectResponse
    {
        $project->update($this->validated($request, $project));

        return redirect()->route('projects.index')->with('status', "Proyek {$project->name} berhasil diperbarui.");
    }

    public function destroy(TestProject $project): RedirectResponse
    {
        if ($project->testCases()->exists()) {
            return back()->withErrors([
                'project' => 'Proyek tidak dapat dihapus karena masih memiliki test case. Pindahkan atau hapus test case terlebih dahulu.',
            ]);
        }

        $project->delete();

        return redirect()->route('projects.index')->with('status', "Proyek {$project->name} berhasil dihapus.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?TestProject $project = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('test_projects', 'name')->ignore($project?->id)],
            'application_name' => ['nullable', 'string', 'max:150'],
            'work_order' => ['nullable', 'string', 'max:100'],
            'brd_reference' => ['nullable', 'string', 'max:150'],
            'environment' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
        ]);
    }
}
