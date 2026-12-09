<?php

namespace App\Http\Controllers;

use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UatFindingController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'status' => in_array($request->query('status'), array_keys(UatFinding::STATUSES), true) ? $request->query('status') : null,
            'severity' => in_array($request->query('severity'), array_keys(UatFinding::SEVERITIES), true) ? $request->query('severity') : null,
            'assignee_id' => $request->filled('assignee_id') ? (int) $request->query('assignee_id') : null,
            'q' => $request->filled('q') ? trim((string) $request->query('q')) : null,
        ];

        $findings = UatFinding::query()
            ->with(['testCase', 'assignee', 'project'])
            ->when($filters['status'], fn ($query, $status) => $query->where('status', $status))
            ->when($filters['severity'], fn ($query, $severity) => $query->where('severity', $severity))
            ->when($filters['assignee_id'], fn ($query, $id) => $query->where('assignee_id', $id))
            ->when($filters['q'], function ($query, $term) {
                $operator = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $like = '%'.$term.'%';

                $query->where(function ($inner) use ($operator, $like) {
                    $inner->where('title', $operator, $like)
                        ->orWhere('description', $operator, $like);
                });
            })
            ->orderByRaw("case status when 'terbuka' then 0 when 'proses' then 1 else 2 end")
            ->orderByDesc('severity')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('findings.index', [
            'findings' => $findings,
            'filters' => $filters,
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(),
            'projects' => TestProject::orderBy('name')->get(),
            'stats' => [
                'open' => UatFinding::query()->open()->count(),
                'overdue' => UatFinding::query()->open()->whereNotNull('due_date')->whereDate('due_date', '<', now())->count(),
                'total' => UatFinding::query()->count(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        return view('findings.form', [
            'finding' => new UatFinding([
                'severity' => 'sedang',
                'status' => 'terbuka',
            ]),
            'testCaseId' => $request->integer('test_case_id') ?: null,
            'testCases' => TestCase::query()->orderBy('no')->limit(500)->get(['id', 'no', 'test_id', 'module']),
            'projects' => TestProject::orderBy('name')->get(),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $data['created_by'] = $request->user()->id;
        $data['updated_by'] = $request->user()->id;

        if (in_array($data['status'], ['selesai', 'ditutup'], true) && empty($data['closed_at'])) {
            $data['closed_at'] = now();
        }

        $finding = UatFinding::create($data);

        return redirect()->route('findings.show', $finding)
            ->with('status', 'Temuan berhasil dibuat.');
    }

    public function show(UatFinding $finding): View
    {
        $finding->load(['testCase', 'assignee', 'project']);

        return view('findings.show', ['finding' => $finding]);
    }

    public function edit(UatFinding $finding): View
    {
        return view('findings.form', [
            'finding' => $finding,
            'testCaseId' => $finding->test_case_id,
            'testCases' => TestCase::query()->orderBy('no')->limit(500)->get(['id', 'no', 'test_id', 'module']),
            'projects' => TestProject::orderBy('name')->get(),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, UatFinding $finding): RedirectResponse
    {
        $data = $this->validated($request);

        $data['updated_by'] = $request->user()->id;

        if (in_array($data['status'], ['selesai', 'ditutup'], true)) {
            $data['closed_at'] = $finding->closed_at ?? now();
        } else {
            $data['closed_at'] = null;
        }

        $finding->update($data);

        return redirect()->route('findings.show', $finding)
            ->with('status', 'Temuan berhasil diperbarui.');
    }

    public function destroy(UatFinding $finding): RedirectResponse
    {
        $finding->delete();

        return redirect()->route('findings.index')
            ->with('status', 'Temuan berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'test_case_id' => ['nullable', 'integer', 'exists:test_cases,id'],
            'test_project_id' => ['nullable', 'integer', 'exists:test_projects,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'severity' => ['required', Rule::in(array_keys(UatFinding::SEVERITIES))],
            'status' => ['required', Rule::in(array_keys(UatFinding::STATUSES))],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'due_date' => ['nullable', 'date'],
        ]);

        return $data;
    }
}
