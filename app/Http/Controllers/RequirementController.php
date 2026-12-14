<?php

namespace App\Http\Controllers;

use App\Imports\RequirementsImport;
use App\Models\Requirement;
use App\Models\TestProject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class RequirementController extends Controller
{
    public function index(Request $request): View
    {
        $projectId = $request->filled('project_id') ? (int) $request->query('project_id') : null;
        $q = $request->filled('q') ? trim((string) $request->query('q')) : null;

        $requirements = Requirement::query()
            ->withCount('testCases')
            ->with(['project'])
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

        $totalRequirements = Requirement::query()->count();
        $covered = Requirement::query()->has('testCases')->count();

        return view('requirements.index', [
            'requirements' => $requirements,
            'projects' => TestProject::orderBy('name')->get(),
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

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['created_by'] = $request->user()->id;

        Requirement::create($data);

        return redirect()->route('requirements.index')
            ->with('status', 'Requirement berhasil ditambahkan.');
    }

    public function update(Request $request, Requirement $requirement): RedirectResponse
    {
        $requirement->update($this->validated($request));

        return redirect()->route('requirements.index')
            ->with('status', 'Requirement berhasil diperbarui.');
    }

    public function importForm(): View
    {
        return view('requirements.import', [
            'projects' => TestProject::orderBy('name')->get(),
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

            $requirement = Requirement::firstOrNew(['code' => $code]);
            $requirement->fill([
                'test_project_id' => $data['test_project_id'] ?? null,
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

    public function exportCoverage()
    {
        $requirements = Requirement::query()
            ->with(['project', 'testCases:id,test_id,module,result'])
            ->orderBy('code')
            ->get();

        $filename = 'requirement-coverage-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($requirements) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, ['Kode', 'Judul', 'Sumber', 'Proyek', 'Jumlah Test Case', 'Test ID', 'Status Uji']);

            foreach ($requirements as $requirement) {
                fputcsv($handle, [
                    $requirement->code,
                    $requirement->title,
                    $requirement->source,
                    $requirement->project?->name,
                    $requirement->testCases->count(),
                    $requirement->testCases->pluck('test_id')->filter()->implode(', '),
                    $requirement->testCases->pluck('result')->filter()->unique()->implode(', '),
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function destroy(Requirement $requirement): RedirectResponse
    {
        $requirement->delete();

        return redirect()->route('requirements.index')
            ->with('status', 'Requirement berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'test_project_id' => ['nullable', 'integer', 'exists:test_projects,id'],
            'code' => ['required', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'source' => ['nullable', 'string', 'max:100'],
        ]);
    }
}
