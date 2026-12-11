<?php

namespace App\Http\Controllers;

use App\Models\TestProject;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TestProjectController extends Controller
{
    public function index(Request $request): View
    {
        $projects = TestProject::query()
            ->visibleTo($request->user())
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
        return view('projects.form', [
            'project' => new TestProject,
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $project = TestProject::create($this->validated($request));
        $this->syncMembers($request, $project);

        return redirect()->route('projects.index')->with('status', "Proyek {$project->name} berhasil dibuat.");
    }

    public function edit(TestProject $project): View
    {
        return view('projects.form', [
            'project' => $project,
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, TestProject $project): RedirectResponse
    {
        $project->update($this->validated($request, $project));
        $this->syncMembers($request, $project);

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
    private function syncMembers(Request $request, TestProject $project): void
    {
        $roles = (array) $request->input('member_roles', []);
        $members = [];

        foreach ((array) $request->input('members', []) as $id) {
            $role = $roles[$id] ?? 'tester';
            $members[(int) $id] = ['role' => array_key_exists($role, TestProject::PROJECT_ROLES) ? $role : 'tester'];
        }

        $project->members()->sync($members);
    }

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
            'guide_title' => ['nullable', 'string', 'max:150'],
            'guide_subtitle' => ['nullable', 'string', 'max:200'],
            'guide_format' => ['nullable', Rule::in(['pdf', 'pptx'])],
            'guide_narration' => ['nullable', Rule::in(['standard', 'ai'])],
            'tracker_project_key' => ['nullable', 'string', 'max:100'],
            'tracker_issue_type' => ['nullable', 'string', 'max:100'],
            'tracker_priority_rendah' => ['nullable', 'string', 'max:50'],
            'tracker_priority_sedang' => ['nullable', 'string', 'max:50'],
            'tracker_priority_tinggi' => ['nullable', 'string', 'max:50'],
            'tracker_priority_kritis' => ['nullable', 'string', 'max:50'],
            'members' => ['nullable', 'array'],
            'members.*' => ['integer', 'exists:users,id'],
            'member_roles' => ['nullable', 'array'],
            'member_roles.*' => ['string', Rule::in(array_keys(TestProject::PROJECT_ROLES))],
            'finding_fields_text' => ['nullable', 'string', 'max:2000'],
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

        if ($request->hasAny(['guide_title', 'guide_subtitle', 'guide_format', 'guide_narration', 'guide_include_checklist', 'guide_include_notes', 'guide_include_findings'])) {
            $data['guide_options'] = [
                'format' => $data['guide_format'] ?? 'pdf',
                'narration' => $data['guide_narration'] ?? 'standard',
                'include_checklist' => $request->boolean('guide_include_checklist'),
                'include_notes' => $request->boolean('guide_include_notes'),
                'include_findings' => $request->boolean('guide_include_findings'),
            ];
        }

        unset($data['guide_format'], $data['guide_narration']);

        $severityMap = [];
        foreach (['rendah', 'sedang', 'tinggi', 'kritis'] as $severity) {
            $priority = $data['tracker_priority_'.$severity] ?? null;
            unset($data['tracker_priority_'.$severity]);

            if (filled($priority)) {
                $severityMap[$severity] = $priority;
            }
        }

        if ($request->hasAny(['tracker_project_key', 'tracker_issue_type', 'tracker_priority_rendah', 'tracker_priority_sedang', 'tracker_priority_tinggi', 'tracker_priority_kritis'])) {
            $data['tracker_severity_map'] = $severityMap === [] ? null : $severityMap;
        }

        if ($request->has('finding_fields_text')) {
            $fields = collect(explode("\n", (string) $data['finding_fields_text']))
                ->map(function ($line) {
                    [$key, $label] = array_pad(array_map('trim', explode('|', $line, 2)), 2, null);

                    return $key ? ['key' => Str::slug($key, '_'), 'label' => $label ?: $key] : null;
                })
                ->filter()
                ->unique('key')
                ->values()
                ->all();

            $data['finding_fields'] = $fields === [] ? null : $fields;
        }

        unset($data['finding_fields_text']);
        $memberIds = $data['members'] ?? [];
        unset($data['members'], $data['member_roles']);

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
