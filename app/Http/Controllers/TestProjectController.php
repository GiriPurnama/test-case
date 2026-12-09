<?php

namespace App\Http\Controllers;

use App\Models\TestProject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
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

        if ($project->logo_path) {
            Storage::disk('local')->delete($project->logo_path);
        }

        $project->delete();

        return redirect()->route('projects.index')->with('status', "Proyek {$project->name} berhasil dihapus.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?TestProject $project = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('test_projects', 'name')->ignore($project?->id)],
            'application_name' => ['nullable', 'string', 'max:150'],
            'work_order' => ['nullable', 'string', 'max:100'],
            'brd_reference' => ['nullable', 'string', 'max:150'],
            'environment' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'cover_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'logo_file' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'signoff_prepared_name' => ['nullable', 'string', 'max:100'],
            'signoff_prepared_position' => ['nullable', 'string', 'max:100'],
            'signoff_tested_name' => ['nullable', 'string', 'max:100'],
            'signoff_tested_position' => ['nullable', 'string', 'max:100'],
            'signoff_approved_name' => ['nullable', 'string', 'max:100'],
            'signoff_approved_position' => ['nullable', 'string', 'max:100'],
        ], [
            'cover_color.regex' => 'Warna sampul harus berupa kode hex, contoh #1E3A5F.',
            'logo_file.image' => 'Logo harus berupa gambar.',
            'logo_file.max' => 'Ukuran logo maksimal 2 MB.',
        ]);

        $data['cover_color'] = ($data['cover_color'] ?? null) ?: '#1E3A5F';

        $signoff = [];
        foreach (['prepared', 'tested', 'approved'] as $role) {
            $name = $data['signoff_'.$role.'_name'] ?? null;
            $position = $data['signoff_'.$role.'_position'] ?? null;

            if (filled($name) || filled($position)) {
                $signoff[$role] = ['name' => $name, 'position' => $position];
            }

            unset($data['signoff_'.$role.'_name'], $data['signoff_'.$role.'_position']);
        }

        $data['signoff'] = $signoff === [] ? null : $signoff;

        if ($request->hasFile('logo_file')) {
            $path = $request->file('logo_file')->store('project-logos', 'local');

            if ($project?->logo_path) {
                Storage::disk('local')->delete($project->logo_path);
            }

            $data['logo_path'] = $path;
        }

        unset($data['logo_file']);

        return $data;
    }
}
