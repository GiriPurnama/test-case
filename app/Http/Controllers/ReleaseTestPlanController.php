<?php

namespace App\Http\Controllers;

use App\Models\Release;
use App\Models\ReleaseTestPlan;
use App\Models\TestCase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReleaseTestPlanController extends Controller
{
    public function show(Request $request, Release $release): View
    {
        $this->authorizeRead($request, $release);

        $release->load(['project', 'testPlan.testCases']);
        $plan = $release->testPlan;

        $cases = TestCase::query()
            ->where('test_project_id', $release->test_project_id)
            ->orderBy('module')
            ->orderBy('no')
            ->orderBy('id')
            ->get(['id', 'no', 'test_id', 'module', 'function_name', 'result', 'approval_status']);

        $selectedIds = $plan ? $plan->testCases->pluck('id')->all() : [];
        $selectedCases = $plan ? $plan->testCases : collect();

        $stats = [
            'total' => $selectedCases->count(),
            'passed' => $selectedCases->where('result', TestCase::RESULT_PASSED)->count(),
            'failed' => $selectedCases->where('result', TestCase::RESULT_FAILED)->count(),
            'blocked' => $selectedCases->where('result', TestCase::RESULT_BLOCKED)->count(),
            'not_run' => $selectedCases->where('result', TestCase::RESULT_NOT_RUN)->count(),
        ];
        $stats['percent'] = $stats['total'] > 0 ? round($stats['passed'] / $stats['total'] * 100, 1) : 0.0;

        return view('releases.test-plan', [
            'release' => $release,
            'plan' => $plan,
            'cases' => $cases,
            'modules' => $cases->pluck('module')->filter()->unique()->sort()->values(),
            'selectedIds' => $selectedIds,
            'stats' => $stats,
            'canManage' => $this->canManage($request, $release),
        ]);
    }

    public function store(Request $request, Release $release): RedirectResponse
    {
        $this->authorizeManage($request, $release);

        $data = $request->validate([
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer'],
            'module' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $plan = $release->testPlan ?? ReleaseTestPlan::create([
            'release_id' => $release->id,
            'status' => 'draft',
            'notes' => $data['notes'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        if (! empty($data['notes']) && $plan->notes !== $data['notes']) {
            $plan->update(['notes' => $data['notes']]);
        }

        $ids = collect($data['ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->all();

        if (! empty($data['module'])) {
            $moduleIds = TestCase::query()
                ->where('test_project_id', $release->test_project_id)
                ->where('module', $data['module'])
                ->pluck('id')
                ->all();
            $ids = array_merge($ids, $moduleIds);
        }

        $validIds = TestCase::query()
            ->where('test_project_id', $release->test_project_id)
            ->whereIn('id', array_unique($ids))
            ->pluck('id')
            ->all();

        if ($validIds === []) {
            return back()->withErrors(['ids' => 'Pilih minimal satu test case dari proyek rilis ini.'])->withInput();
        }

        if ($request->boolean('replace')) {
            $plan->testCases()->sync($validIds);
        } else {
            $plan->testCases()->syncWithoutDetaching($validIds);
        }

        return redirect()->route('releases.test-plan.show', $release)
            ->with('status', 'Rencana uji disimpan ('.count($validIds).' test case ditambahkan/diperbarui).');
    }

    public function remove(Request $request, Release $release, TestCase $testCase): RedirectResponse
    {
        $this->authorizeManage($request, $release);

        $plan = $release->testPlan;

        if ($plan) {
            $plan->testCases()->detach($testCase->id);
        }

        return redirect()->route('releases.test-plan.show', $release)
            ->with('status', 'Test case dikeluarkan dari rencana uji.');
    }

    public function updateStatus(Request $request, Release $release): RedirectResponse
    {
        $this->authorizeManage($request, $release);

        $plan = $release->testPlan;

        if (! $plan) {
            return back()->withErrors(['plan' => 'Buat rencana uji terlebih dahulu.']);
        }

        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(ReleaseTestPlan::STATUSES))],
        ]);

        $updates = ['status' => $data['status']];

        if ($data['status'] === 'aktif' && ! $plan->activated_at) {
            $updates['activated_at'] = now();
        }
        if ($data['status'] === 'selesai') {
            $updates['completed_at'] = now();
        } elseif ($data['status'] !== 'selesai') {
            $updates['completed_at'] = null;
        }

        $plan->update($updates);

        return redirect()->route('releases.test-plan.show', $release)
            ->with('status', 'Status rencana uji diubah menjadi '.$plan->statusLabel().'.');
    }

    private function authorizeRead(Request $request, Release $release): void
    {
        $project = $release->project;
        abort_if(! $project || ! $project->isVisibleTo($request->user()), 403, 'Proyek tidak dapat diakses.');
    }

    private function authorizeManage(Request $request, Release $release): void
    {
        $this->authorizeRead($request, $release);

        $user = $request->user();
        abort_if($user->isDeveloper(), 403);
        abort_if(! $user->isAdmin() && $user->projectRole($release->test_project_id) === 'viewer', 403, 'Peran viewer hanya dapat membaca.');
    }

    private function canManage(Request $request, Release $release): bool
    {
        $user = $request->user();
        if ($user->isDeveloper()) {
            return false;
        }

        return $user->isAdmin() || $user->projectRole($release->test_project_id) !== 'viewer';
    }
}
