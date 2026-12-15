<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProjectPhaseRequest;
use App\Http\Requests\UpdateProjectPhaseRequest;
use App\Models\ProjectPhase;
use App\Models\TestProject;
use App\Services\ChangeManagementNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProjectPhaseController extends Controller
{
    public function store(StoreProjectPhaseRequest $request, TestProject $project): RedirectResponse
    {
        $this->authorizeManagement($request, $project);

        $data = $request->validated();
        $data['sort_order'] = ($project->phases()->max('sort_order') ?? 0) + 1;

        $project->phases()->create($data);

        return redirect()->route('projects.gantt', $project)
            ->with('status', 'Fase "'.$data['name'].'" berhasil ditambahkan.');
    }

    public function update(UpdateProjectPhaseRequest $request, TestProject $project, ProjectPhase $phase): RedirectResponse
    {
        $this->authorizeManagement($request, $project);

        abort_if($phase->test_project_id !== $project->id, 404);

        $phase->update($request->validated());

        $changedFields = array_values(array_diff(array_keys($phase->getChanges()), ['updated_at']));

        app(ChangeManagementNotifier::class)->notifyPhaseChange($phase, $changedFields);

        return redirect()->route('projects.gantt', $project)
            ->with('status', 'Fase "'.$phase->name.'" berhasil diperbarui.');
    }

    public function destroy(Request $request, TestProject $project, ProjectPhase $phase): RedirectResponse
    {
        $this->authorizeManagement($request, $project);

        abort_if($phase->test_project_id !== $project->id, 404);

        $name = $phase->name;
        $phase->delete();

        return redirect()->route('projects.gantt', $project)
            ->with('status', 'Fase "'.$name.'" berhasil dihapus.');
    }

    /**
     * Hanya admin dan anggota proyek yang boleh mengelola timeline proyek.
     */
    private function authorizeManagement(Request $request, TestProject $project): void
    {
        $user = $request->user();

        abort_if($user->isDeveloper(), 403, 'Developer tidak dapat mengelola timeline proyek.');

        if ($user->isAdmin() || $project->isMember($user)) {
            return;
        }

        // Proyek tanpa anggota dikelola bersama oleh seluruh tester/admin.
        abort_if($project->members()->exists(), 403, 'Hanya anggota proyek yang dapat mengelola timeline proyek.');
    }
}
