<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRequirementRequest;
use App\Http\Requests\UpdateRequirementRequest;
use App\Imports\RequirementsImport;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\UatCycle;
use App\Services\ChangeManagementNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class RequirementController extends Controller
{
    public function index(Request $request): View
    {
        $projectId = $request->filled('project_id') ? (int) $request->query('project_id') : null;
        $q = $request->filled('q') ? trim((string) $request->query('q')) : null;

        $requirements = $this->visibleRequirements($request)
            ->withCount('testCases')
            ->with(['project', 'parent:id,code'])
            ->when($projectId, fn ($query, $id) => $query->where('test_project_id', $id))
            ->when($q, function ($query, $term) {
                $operator = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $like = '%'.$term.'%';

                $query->where(function ($inner) use ($operator, $like) {
                    $inner->where('code', $operator, $like)
                        ->orWhere('title', $operator, $like);
                });
            })
            ->orderBy('code')
            ->paginate(20)
            ->withQueryString();

        $totalRequirements = $this->visibleRequirements($request)->count();
        $covered = $this->visibleRequirements($request)->has('testCases')->count();

        return view('requirements.index', [
            'requirements' => $requirements,
            'projects' => TestProject::query()->visibleTo($request->user())->orderBy('name')->get(),
            'parents' => $this->visibleRequirements($request)->orderBy('code')->get(['id', 'code', 'title']),
            'projectId' => $projectId,
            'q' => $q,
            'coverage' => [
                'total' => $totalRequirements,
                'covered' => $covered,
                'uncovered' => $totalRequirements - $covered,
                'percent' => $totalRequirements > 0 ? round($covered / $totalRequirements * 100, 1) : 0.0,
            ],
        ]);
    }

    public function store(StoreRequirementRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $this->ensureVisibleProject($request, $data['test_project_id'] ?? null);
        $data['acceptance_criteria'] = $this->parseCriteria($data['acceptance_criteria'] ?? null);
        $data['created_by'] = $request->user()->id;

        Requirement::create($data);

        return redirect()->route('requirements.index')
            ->with('status', 'Requirement berhasil ditambahkan.');
    }

    public function update(UpdateRequirementRequest $request, Requirement $requirement): RedirectResponse
    {
        $this->ensureRequirementVisible($request, $requirement);
        $data = $request->validated();
        $this->ensureVisibleProject($request, $data['test_project_id'] ?? null);
        $data['acceptance_criteria'] = $this->parseCriteria($data['acceptance_criteria'] ?? null);
        $data['version'] = (int) $requirement->version + 1;

        $requirement->update($data);

        $changedFields = array_values(array_diff(array_keys($requirement->getChanges()), ['updated_at']));

        app(ChangeManagementNotifier::class)->notifyRequirementChange($requirement, $changedFields);

        return redirect()->route('requirements.index')
            ->with('status', 'Requirement berhasil diperbarui (versi '.$data['version'].').');
    }

    public function edit(Request $request, Requirement $requirement): View
    {
        $this->ensureRequirementVisible($request, $requirement);

        return view('requirements.form', [
            'requirement' => $requirement,
            'projects' => TestProject::query()->visibleTo($request->user())->orderBy('name')->get(),
            'parents' => $this->visibleRequirements($request)
                ->where('id', '!=', $requirement->id)
                ->orderBy('code')
                ->get(),
        ]);
    }

    /**
     * Halaman celah cakupan: requirement tanpa test case atau yang belum
     * memiliki test case berstatus Passed.
     */
    public function gaps(Request $request): View
    {
        $projectId = $request->filled('project_id') ? (int) $request->query('project_id') : null;

        $requirements = $this->visibleRequirements($request)
            ->with([
                'project:id,name',
                'testCases' => fn ($query) => $query->select('test_cases.id', 'test_cases.test_id', 'test_cases.module', 'test_cases.function_name', 'test_cases.result'),
            ])
            ->when($projectId, fn ($query, $id) => $query->where('test_project_id', $id))
            ->orderBy('code')
            ->get();

        $gaps = $requirements->map(function (Requirement $requirement) {
            $cases = $requirement->testCases;

            if ($cases->isEmpty()) {
                return ['requirement' => $requirement, 'type' => 'belum_ada', 'cases' => $cases];
            }

            if (! $cases->contains(fn (TestCase $case) => $case->result === TestCase::RESULT_PASSED)) {
                return ['requirement' => $requirement, 'type' => 'belum_lulus', 'cases' => $cases];
            }

            return null;
        })->filter()->values();

        return view('requirements.gaps', [
            'projects' => TestProject::query()->visibleTo($request->user())->orderBy('name')->get(),
            'projectId' => $projectId,
            'gaps' => $gaps,
            'counts' => [
                'belum_ada' => $gaps->where('type', 'belum_ada')->count(),
                'belum_lulus' => $gaps->where('type', 'belum_lulus')->count(),
                'total' => $gaps->count(),
            ],
        ]);
    }

    /**
     * Buat draft test case otomatis dari requirement yang belum tercover.
     */
    public function createDraftTestCase(Request $request, Requirement $requirement): RedirectResponse
    {
        $this->ensureRequirementVisible($request, $requirement);

        if (! $requirement->test_project_id) {
            return back()->withErrors(['requirement' => 'Hubungkan requirement ke proyek UAT terlebih dahulu sebelum membuat test case.']);
        }

        $project = $requirement->project;
        abort_if(! $project || ! $project->isVisibleTo($request->user()), 403, 'Proyek tidak dapat diakses.');

        $user = $request->user();
        abort_if($user->isDeveloper(), 403);
        abort_if(! $user->isAdmin() && $user->projectRole($project->id) === 'viewer', 403, 'Peran viewer hanya dapat membaca.');

        $baseId = 'REQ-'.Str::upper(Str::slug((string) $requirement->code, '-'));
        $testId = $baseId;
        $suffix = 1;
        while (TestCase::withTrashed()->where('test_project_id', $project->id)->where('test_id', $testId)->exists()) {
            $suffix++;
            $testId = $baseId.'-'.$suffix;
        }

        $criteria = implode("\n", array_map('strval', (array) ($requirement->acceptance_criteria ?? [])));
        $script = 'Verifikasi requirement '.$requirement->code.': '.$requirement->title;
        if (filled($requirement->description)) {
            $script .= "\n\n".Str::limit((string) $requirement->description, 1500);
        }

        $case = TestCase::create([
            'test_project_id' => $project->id,
            'no' => (int) TestCase::withTrashed()->max('no') + 1,
            'module' => Str::limit((string) $requirement->code, 150, ''),
            'function_name' => Str::limit((string) $requirement->title, 200, ''),
            'test_id' => $testId,
            'type' => 'Positif',
            'script_test' => $script,
            'procedure_test' => $criteria !== '' ? $criteria : null,
            'expected_result' => $criteria !== '' ? $criteria : 'Hasil sesuai requirement '.$requirement->code.'.',
            'result' => TestCase::RESULT_NOT_RUN,
            'approval_status' => TestCase::APPROVAL_DRAFT,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $case->requirements()->syncWithoutDetaching([$requirement->id]);

        return redirect()->route('test-cases.show', $case)
            ->with('status', 'Draft test case '.$testId.' dibuat dan ditautkan ke requirement '.$requirement->code.'.');
    }

    /**
     * Requirement Traceability Matrix: requirement → test case → temuan.
     */
    /**
     * Ubah teks kriteria (satu baris satu kriteria) menjadi daftar.
     *
     * @return array<int, string>
     */
    private function parseCriteria(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $raw) ?: []), fn ($line) => $line !== ''));
    }

    public function traceability(Request $request): View
    {
        [$requirements, $coverage, $projectId, $cycleId] = $this->rtmData($request);

        return view('requirements.rtm', [
            'requirements' => $requirements,
            'projects' => TestProject::query()->visibleTo($request->user())->orderBy('name')->get(),
            'cycles' => UatCycle::query()->orderByDesc('id')->get(['id', 'name', 'status']),
            'projectId' => $projectId,
            'cycleId' => $cycleId,
            'coverage' => $coverage,
        ]);
    }

    /**
     * Ekspor matriks keterlacakan ke PDF.
     */
    public function traceabilityPdf(Request $request)
    {
        [$requirements, $coverage, $projectId, $cycleId] = $this->rtmData($request);

        $project = $projectId ? TestProject::find($projectId) : null;
        $cycle = $cycleId ? UatCycle::find($cycleId) : null;

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('requirements.rtm-pdf', [
            'requirements' => $requirements,
            'coverage' => $coverage,
            'project' => $project,
            'cycle' => $cycle,
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape');

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            'requirement-traceability-'.now()->format('Ymd-His').'.pdf',
            ['Content-Type' => 'application/pdf'],
        );
    }

    /**
     * @return array{0: \Illuminate\Support\Collection<int, Requirement>, 1: array<string, mixed>, 2: ?int, 3: ?int}
     */
    private function rtmData(Request $request): array
    {
        $projectId = $request->filled('project_id') ? (int) $request->query('project_id') : null;
        $cycleId = $request->filled('cycle_id') ? (int) $request->query('cycle_id') : null;

        $requirements = $this->visibleRequirements($request)
            ->with([
                'project:id,name',
                'parent:id,code,title',
                'testCases' => fn ($query) => $query
                    ->withTrashed()
                    ->select('test_cases.id', 'test_cases.test_id', 'test_cases.module', 'test_cases.result')
                    ->when($cycleId, fn ($case) => $case->whereHas('cycles', fn ($c) => $c->where('uat_cycles.id', $cycleId))),
                'findings' => fn ($query) => $query
                    ->select('id', 'requirement_id', 'title', 'severity', 'status', 'uat_cycle_id')
                    ->when($cycleId, fn ($finding) => $finding->where('uat_cycle_id', $cycleId)),
            ])
            ->when($projectId, fn ($query, $id) => $query->where('test_project_id', $id))
            ->orderBy('code')
            ->get();

        $covered = $requirements->filter(fn (Requirement $requirement) => $requirement->testCases->isNotEmpty())->count();
        $executed = $requirements->filter(fn (Requirement $requirement) => $requirement->testCases->contains(fn ($case) => $case->result !== TestCase::RESULT_NOT_RUN))->count();
        $passed = $requirements->filter(fn (Requirement $requirement) => $requirement->testCases->isNotEmpty() && $requirement->testCases->every(fn ($case) => $case->result === TestCase::RESULT_PASSED))->count();
        $total = $requirements->count();

        return [
            $requirements,
            [
                'total' => $total,
                'linked' => $covered,
                'executed' => $executed,
                'passed' => $passed,
                'percent_linked' => $total > 0 ? round($covered / $total * 100, 1) : 0.0,
                'percent_executed' => $total > 0 ? round($executed / $total * 100, 1) : 0.0,
                'percent_passed' => $total > 0 ? round($passed / $total * 100, 1) : 0.0,
            ],
            $projectId,
            $cycleId,
        ];
    }

    public function importForm(Request $request): View
    {
        return view('requirements.import', [
            'projects' => TestProject::query()->visibleTo($request->user())->orderBy('name')->get(),
        ]);
    }

    public function importStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:10240'],
            'test_project_id' => ['nullable', 'integer', 'exists:test_projects,id'],
        ], [
            'file.mimes' => 'File harus berupa CSV, XLS, atau XLSX.',
        ]);

        $this->ensureVisibleProject($request, $data['test_project_id'] ?? null);

        $sheets = Excel::toArray(new RequirementsImport, $request->file('file'));
        $rows = $sheets[0] ?? [];
        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($rows as $row) {
            $code = trim((string) ($row['kode'] ?? $row['code'] ?? ''));
            $title = trim((string) ($row['judul'] ?? $row['title'] ?? ''));

            if ($code === '' || $title === '') {
                $skipped++;

                continue;
            }

            // Requirement dicocokkan per proyek agar import tidak memindahkan
            // requirement (beserta link test case) antar proyek.
            $projectId = $data['test_project_id'] ?? null;

            $requirement = Requirement::query()
                ->where('code', $code)
                ->when(
                    $projectId,
                    fn ($query) => $query->where('test_project_id', $projectId),
                    fn ($query) => $query->whereNull('test_project_id')
                )
                ->first() ?? new Requirement(['code' => $code, 'test_project_id' => $projectId]);

            $requirement->fill([
                'title' => $title,
                'description' => $row['deskripsi'] ?? $row['description'] ?? null,
                'source' => $row['sumber'] ?? $row['source'] ?? null,
                'created_by' => $requirement->exists ? $requirement->created_by : $request->user()->id,
            ]);

            $requirement->exists ? $updated++ : $created++;
            $requirement->save();
        }

        return redirect()->route('requirements.index')
            ->with('status', "Import selesai: {$created} baru, {$updated} diperbarui, {$skipped} baris dilewati.");
    }

    public function exportCoverage(Request $request)
    {
        $projectId = $request->filled('project_id') ? (int) $request->query('project_id') : null;
        $cycleId = $request->filled('cycle_id') ? (int) $request->query('cycle_id') : null;

        $requirements = $this->visibleRequirements($request)
            ->with([
                'project',
                'testCases' => fn ($query) => $query
                    ->select('test_cases.id', 'test_cases.test_id', 'test_cases.module', 'test_cases.result')
                    ->with('findings:id,test_case_id,title,status,issue_key,severity')
                    ->when($cycleId, fn ($case) => $case->whereHas('cycles', fn ($c) => $c->where('uat_cycles.id', $cycleId))),
            ])
            ->when($projectId, fn ($query, $id) => $query->where('test_project_id', $id))
            ->orderBy('code')
            ->get();

        $filename = 'requirement-coverage-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($requirements) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, ['Kode', 'Judul', 'Sumber', 'Proyek', 'Jumlah Test Case', 'Test ID', 'Status Uji', 'Jumlah Temuan', 'Temuan Terbuka', 'Kunci Temuan', 'Judul Temuan']);

            foreach ($requirements as $requirement) {
                $findings = $requirement->testCases->flatMap->findings;
                $openFindings = $findings->whereIn('status', \App\Models\UatFinding::OPEN_STATUSES);

                fputcsv($handle, [
                    $this->csvCell($requirement->code),
                    $this->csvCell($requirement->title),
                    $this->csvCell($requirement->source),
                    $this->csvCell($requirement->project?->name),
                    $requirement->testCases->count(),
                    $this->csvCell($requirement->testCases->pluck('test_id')->filter()->implode(', ')),
                    $this->csvCell($requirement->testCases->pluck('result')->filter()->unique()->implode(', ')),
                    $findings->count(),
                    $openFindings->count(),
                    $this->csvCell($findings->pluck('issue_key')->filter()->implode(', ')),
                    $this->csvCell($findings->pluck('title')->implode(' | ')),
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function destroy(Request $request, Requirement $requirement): RedirectResponse
    {
        $this->ensureRequirementVisible($request, $requirement);
        $requirement->delete();

        return redirect()->route('requirements.index')
            ->with('status', 'Requirement berhasil dihapus.');
    }

    private function visibleRequirements(Request $request)
    {
        $user = $request->user();

        return Requirement::query()->where(function ($query) use ($user) {
            $query->whereNull('test_project_id')
                ->orWhereHas('project', fn ($project) => $project->visibleTo($user));
        });
    }

    private function ensureVisibleProject(Request $request, mixed $projectId): void
    {
        if (! $projectId) {
            return;
        }

        $project = TestProject::find($projectId);

        abort_if($project && ! $project->isVisibleTo($request->user()), 403, 'Proyek tidak dapat diakses.');
    }

    private function ensureRequirementVisible(Request $request, Requirement $requirement): void
    {
        if (! $requirement->test_project_id) {
            return;
        }

        $project = $requirement->project;

        abort_if($project && ! $project->isVisibleTo($request->user()), 403, 'Requirement tidak dapat diakses.');
    }

    /**
     * Cegah formula injection pada file CSV yang dibuka di spreadsheet.
     */
    private function csvCell(mixed $value): string
    {
        $text = (string) $value;

        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }
}
