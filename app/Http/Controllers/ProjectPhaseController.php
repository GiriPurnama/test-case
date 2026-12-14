<?php

namespace App\Http\Controllers;

use App\Models\ProjectPhase;
use App\Models\TestProject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProjectPhaseController extends Controller
{
    public function store(Request $request, TestProject $project): RedirectResponse
    {
        $this->authorizeManagement($request);

        $data = $this->validated($request);
        $data['sort_order'] = ($project->phases()->max('sort_order') ?? 0) + 1;

        $project->phases()->create($data);

        return redirect()->route('projects.gantt', $project)
            ->with('status', 'Fase "'.$data['name'].'" berhasil ditambahkan.');
    }

    public function update(Request $request, TestProject $project, ProjectPhase $phase): RedirectResponse
    {
        $this->authorizeManagement($request);

        abort_if($phase->test_project_id !== $project->id, 404);

        $phase->update($this->validated($request));

        return redirect()->route('projects.gantt', $project)
            ->with('status', 'Fase "'.$phase->name.'" berhasil diperbarui.');
    }

    public function destroy(Request $request, TestProject $project, ProjectPhase $phase): RedirectResponse
    {
        $this->authorizeManagement($request);

        abort_if($phase->test_project_id !== $project->id, 404);

        $name = $phase->name;
        $phase->delete();

        return redirect()->route('projects.gantt', $project)
            ->with('status', 'Fase "'.$name.'" berhasil dihapus.');
    }

    /**
     * Hanya admin dan tester yang boleh mengelola timeline proyek.
     */
    private function authorizeManagement(Request $request): void
    {
        $user = $request->user();

        abort_if($user->isDeveloper(), 403, 'Developer tidak dapat mengelola timeline proyek.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'mandays' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'status' => ['required', Rule::in(array_keys(ProjectPhase::STATUSES))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'end_date.after_or_equal' => 'Tanggal akhir fase tidak boleh lebih awal dari tanggal mulai.',
        ]);
    }
}
