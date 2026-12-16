<?php

namespace App\Http\Controllers;

use App\Models\Release;
use App\Models\TestProject;
use App\Services\ReleaseGateService;
use App\Services\ReleaseWebhook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReleaseController extends Controller
{
    public function index(Request $request, ReleaseGateService $gate): View
    {
        $user = $request->user();
        $projectId = $request->integer('project_id') ?: null;

        $projects = TestProject::query()->visibleTo($user)->orderBy('name')->get();
        $releases = Release::query()
            ->with(['project', 'creator', 'releaser'])
            ->whereIn('test_project_id', $projects->pluck('id'))
            ->when($projectId, fn ($query, $id) => $query->where('test_project_id', $id))
            ->orderByDesc('id')
            ->get();

        $gates = $releases->mapWithKeys(fn (Release $release) => [$release->id => $gate->evaluate($release)]);

        return view('releases.index', [
            'projects' => $projects,
            'releases' => $releases,
            'gates' => $gates,
            'projectId' => $projectId,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'test_project_id' => ['required', 'integer', 'exists:test_projects,id'],
            'name' => ['required', 'string', 'max:150'],
            'version' => ['nullable', 'string', 'max:100'],
            'environment' => ['nullable', 'string', 'max:100'],
            'start_date' => ['nullable', 'date'],
            'target_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $project = TestProject::findOrFail($data['test_project_id']);
        $this->authorizeManage($request, $project);

        $release = Release::create($data + [
            'status' => 'draft',
            'created_by' => $request->user()->id,
        ]);

        app(ReleaseWebhook::class)->notify($release, 'release.created');

        return redirect()->route('releases.index', ['project_id' => $project->id])
            ->with('status', 'Rilis berhasil dibuat.');
    }

    public function update(Request $request, Release $release): RedirectResponse
    {
        $this->authorizeManage($request, $release->project);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'version' => ['nullable', 'string', 'max:100'],
            'environment' => ['nullable', 'string', 'max:100'],
            'status' => ['required', Rule::in(array_keys(Release::STATUSES))],
            'start_date' => ['nullable', 'date'],
            'target_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if (in_array($release->status, ['dirilis', 'ditutup'], true) && $data['status'] !== $release->status) {
            return back()->withErrors(['status' => 'Rilis yang sudah dirilis hanya dapat ditutup.']);
        }

        if ($data['status'] === 'dirilis' && ! $release->isReleased()) {
            return back()->withErrors(['status' => 'Gunakan tombol Rilis agar gate kesiapan diperiksa.']);
        }

        $release->update($data);
        app(ReleaseWebhook::class)->notify($release, 'release.updated');

        return redirect()->route('releases.index', ['project_id' => $release->test_project_id])
            ->with('status', 'Rilis berhasil diperbarui.');
    }

    public function release(Request $request, Release $release, ReleaseGateService $gate): RedirectResponse
    {
        $this->authorizeManage($request, $release->project);

        if ($release->isReleased()) {
            return back()->withErrors(['release' => 'Rilis ini sudah dirilis atau ditutup.']);
        }

        $evaluation = $gate->evaluate($release);
        $user = $request->user();

        if (! $evaluation['ready'] && ! $user->isAdmin()) {
            abort(403, 'Gate rilis belum terpenuhi: '.implode(' ', $evaluation['blockers']));
        }

        $release->update([
            'status' => 'dirilis',
            'released_at' => now(),
            'released_by' => $user->id,
            'gate_snapshot' => $evaluation + [
                'forced_by_admin' => ! $evaluation['ready'],
                'evaluated_at' => now()->toIso8601String(),
            ],
        ]);

        app(ReleaseWebhook::class)->notify($release->fresh(), 'release.released');

        return redirect()->route('releases.index', ['project_id' => $release->test_project_id])
            ->with('status', $evaluation['ready']
                ? 'Rilis berhasil dirilis. Semua gate terpenuhi.'
                : 'Rilis dirilis oleh admin dengan override gate. Snapshot gate tersimpan.');
    }

    public function close(Request $request, Release $release): RedirectResponse
    {
        $this->authorizeManage($request, $release->project);

        if ($release->status !== 'dirilis') {
            return back()->withErrors(['release' => 'Hanya rilis berstatus Dirilis yang dapat ditutup.']);
        }

        $release->update(['status' => 'ditutup']);
        app(ReleaseWebhook::class)->notify($release, 'release.closed');

        return redirect()->route('releases.index', ['project_id' => $release->test_project_id])
            ->with('status', 'Rilis ditutup.');
    }

    public function destroy(Request $request, Release $release): RedirectResponse
    {
        $this->authorizeManage($request, $release->project);

        if ($release->isReleased()) {
            return back()->withErrors(['release' => 'Rilis yang sudah dirilis tidak dapat dihapus.']);
        }

        $projectId = $release->test_project_id;
        $release->delete();

        return redirect()->route('releases.index', ['project_id' => $projectId])
            ->with('status', 'Rilis berhasil dihapus.');
    }

    private function authorizeManage(Request $request, ?TestProject $project): void
    {
        $user = $request->user();
        abort_if(! $project || ! $project->isVisibleTo($user), 403, 'Proyek tidak dapat diakses.');
        abort_if($user->isDeveloper(), 403);
        abort_if(! $user->isAdmin() && $user->projectRole($project->id) === 'viewer', 403, 'Peran viewer hanya dapat membaca.');
    }
}
