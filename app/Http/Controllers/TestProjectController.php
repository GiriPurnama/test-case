<?php

namespace App\Http\Controllers;

use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\UatFinding;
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

    public function show(TestProject $project): View
    {
        abort_if(! $project->isVisibleTo(request()->user()), 403);

        $project->load(['members', 'phases']);

        $findings = UatFinding::query()
            ->visibleTo(request()->user())
            ->where(function ($query) use ($project) {
                $query->where('test_project_id', $project->id)
                    ->orWhereHas('testCase', fn ($inner) => $inner->where('test_project_id', $project->id));
            })
            ->get();

        $testCases = TestCase::query()->where('test_project_id', $project->id)->get(['id', 'result', 'tester_id']);

        $requirements = Requirement::query()->where('test_project_id', $project->id)->get(['id', 'title', 'code']);

        $coveredRequirements = $requirements->filter(
            fn (Requirement $requirement) => $requirement->testCases()->exists()
        )->count();

        $openFindings = $findings->filter(fn (UatFinding $finding) => $finding->isOpen());
        $overdue = $openFindings->filter(fn (UatFinding $finding) => $finding->due_date?->isPast())->count();
        $blockers = $openFindings->filter(fn (UatFinding $finding) => $finding->priority === 'blocker')->count();
        $passed = $testCases->filter(fn (TestCase $case) => $case->result === TestCase::RESULT_PASSED)->count();

        return view('projects.show', [
            'project' => $project,
            'findings' => $findings,
            'testCases' => $testCases,
            'requirements' => $requirements,
            'stats' => [
                'test_cases' => $testCases->count(),
                'passed' => $passed,
                'pass_rate' => $testCases->count() > 0 ? round($passed / $testCases->count() * 100, 1) : 0.0,
                'findings' => $findings->count(),
                'open_findings' => $openFindings->count(),
                'overdue' => $overdue,
                'blockers' => $blockers,
                'ready' => $findings->filter(fn (UatFinding $finding) => $finding->isReadyForTest())->count(),
                'requirements' => $requirements->count(),
                'covered_requirements' => $coveredRequirements,
                'coverage' => $requirements->count() > 0 ? round($coveredRequirements / $requirements->count() * 100, 1) : 0.0,
                'phases' => $project->phases->count(),
                'completed_phases' => $project->phases->where('status', 'selesai')->count(),
                'mandays' => (float) $project->phases->sum('mandays'),
            ],
            'health' => $this->healthScore([
                'open_findings' => $openFindings->count(),
                'overdue' => $overdue,
                'blockers' => $blockers,
                'pass_rate' => $testCases->count() > 0 ? round($passed / $testCases->count() * 100, 1) : 0.0,
                'coverage' => $requirements->count() > 0 ? round($coveredRequirements / $requirements->count() * 100, 1) : 0.0,
                'phase_progress' => $project->phases->count() > 0
                    ? round($project->phases->where('status', 'selesai')->count() / $project->phases->count() * 100, 1)
                    : 0.0,
            ]),
        ]);
    }

    /**
     * Skor kesehatan proyek (0-100) dari empat komponen: hasil uji, SLA, coverage, progres fase.
     *
     * @param  array<string, float|int>  $metrics
     * @return array{score: float, label: string, tone: string, components: array<string, array{label: string, score: float, weight: float}>}
     */
    private function healthScore(array $metrics): array
    {
        $components = [
            'pass_rate' => [
                'label' => 'Tingkat Lulus',
                'score' => min(100, max(0, (float) $metrics['pass_rate'])),
                'weight' => 0.35,
            ],
            'sla' => [
                'label' => 'Kepatuhan SLA',
                'score' => $metrics['open_findings'] > 0
                    ? max(0, 100 - ($metrics['overdue'] / $metrics['open_findings']) * 100)
                    : 100.0,
                'weight' => 0.25,
            ],
            'coverage' => [
                'label' => 'Coverage Requirement',
                'score' => min(100, max(0, (float) $metrics['coverage'])),
                'weight' => 0.25,
            ],
            'progress' => [
                'label' => 'Progres Fase',
                'score' => min(100, max(0, (float) $metrics['phase_progress'])),
                'weight' => 0.15,
            ],
        ];

        $score = 0.0;

        foreach ($components as $component) {
            $score += $component['score'] * $component['weight'];
        }

        $score = round($score, 1);

        [$label, $tone] = match (true) {
            $score >= 85 => ['Sehat', 'passed'],
            $score >= 65 => ['Perlu perhatian', 'blocked'],
            default => ['Kritis', 'failed'],
        };

        return [
            'score' => $score,
            'label' => $label,
            'tone' => $tone,
            'components' => $components,
        ];
    }

    public function edit(TestProject $project): View
    {
        abort_if(! $project->isVisibleTo(request()->user()), 403);

        return view('projects.form', [
            'project' => $project,
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, TestProject $project): RedirectResponse
    {
        abort_if(! $project->isVisibleTo($request->user()), 403);

        $project->update($this->validated($request, $project));
        $this->syncMembers($request, $project);

        return redirect()->route('projects.index')->with('status', "Proyek {$project->name} berhasil diperbarui.");
    }

    public function destroy(TestProject $project): RedirectResponse
    {
        abort_if(! $project->isVisibleTo(request()->user()), 403);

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
