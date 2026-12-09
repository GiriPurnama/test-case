<?php

namespace App\Http\Controllers;

use App\Models\Requirement;
use App\Models\TestProject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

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
