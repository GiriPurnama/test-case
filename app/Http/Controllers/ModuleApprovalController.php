<?php

namespace App\Http\Controllers;

use App\Models\ModuleApproval;
use App\Models\TestCase;
use App\Models\TestProject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ModuleApprovalController extends Controller
{
    public function index(Request $request): View
    {
        $projectId = $request->filled('project_id') ? (int) $request->query('project_id') : null;

        $user = $request->user();

        $approvals = ModuleApproval::query()
            ->with(['project', 'approver'])
            ->where(function ($query) use ($user) {
                $query->whereNull('test_project_id')
                    ->orWhereHas('project', fn ($project) => $project->visibleTo($user));
            })
            ->when($projectId, fn ($query, $id) => $query->where('test_project_id', $id))
            ->orderBy('module')
            ->paginate(20)
            ->withQueryString();

        return view('approvals.index', [
            'approvals' => $approvals,
            'projects' => TestProject::query()->visibleTo($user)->orderBy('name')->get(),
            'projectId' => $projectId,
            'modules' => TestCase::query()
                ->visibleTo($user)
                ->whereNotNull('module')
                ->distinct()
                ->orderBy('module')
                ->pluck('module'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'test_project_id' => ['nullable', 'integer', 'exists:test_projects,id'],
            'module' => ['required', 'string', 'max:150'],
            'approver_name' => ['nullable', 'string', 'max:150'],
            'approver_position' => ['nullable', 'string', 'max:150'],
            'status' => ['required', Rule::in(array_keys(ModuleApproval::STATUSES))],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        if (! empty($data['test_project_id'])) {
            $project = TestProject::find($data['test_project_id']);
            abort_if($project && ! $project->isVisibleTo($request->user()), 403, 'Proyek tidak dapat diakses.');
        }

        $data['approved_at'] = $data['status'] === 'disetujui' ? now() : null;
        $data['approved_by'] = $data['status'] !== 'menunggu' ? $request->user()->id : null;
        $data['created_by'] = $request->user()->id;

        ModuleApproval::updateOrCreate(
            ['test_project_id' => $data['test_project_id'] ?? null, 'module' => $data['module']],
            $data
        );

        return back()->with('status', 'Persetujuan modul berhasil disimpan.');
    }

    public function destroy(ModuleApproval $approval): RedirectResponse
    {
        $project = $approval->project;
        abort_if($project && ! $project->isVisibleTo(request()->user()), 403, 'Proyek tidak dapat diakses.');

        $approval->delete();

        return back()->with('status', 'Persetujuan modul berhasil dihapus.');
    }
}
