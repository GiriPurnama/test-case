<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUatCycleRequest;
use App\Http\Requests\UpdateUatCycleRequest;
use App\Models\TestCase;
use App\Models\UatCycle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UatCycleController extends Controller
{
    public function index(): View
    {
        $cycles = UatCycle::query()
            ->withCount('testCases')
            ->orderByRaw("case status when 'aktif' then 0 when 'draft' then 1 else 2 end")
            ->orderByDesc('id')
            ->get()
            ->map(function (UatCycle $cycle) {
                $counts = TestCase::query()
                    ->whereHas('cycles', fn ($query) => $query->where('uat_cycles.id', $cycle->id))
                    ->selectRaw('count(*) as total')
                    ->selectRaw('sum(case when result = ? then 1 else 0 end) as passed', [TestCase::RESULT_PASSED])
                    ->selectRaw('sum(case when result = ? then 1 else 0 end) as failed', [TestCase::RESULT_FAILED])
                    ->selectRaw('sum(case when result = ? then 1 else 0 end) as blocked', [TestCase::RESULT_BLOCKED])
                    ->selectRaw('sum(case when result = ? then 1 else 0 end) as not_run', [TestCase::RESULT_NOT_RUN])
                    ->first();

                $total = (int) ($counts->total ?? 0);
                $done = (int) ($counts->passed ?? 0) + (int) ($counts->failed ?? 0) + (int) ($counts->blocked ?? 0);

                $cycle->progress = [
                    'total' => $total,
                    'passed' => (int) ($counts->passed ?? 0),
                    'failed' => (int) ($counts->failed ?? 0),
                    'blocked' => (int) ($counts->blocked ?? 0),
                    'not_run' => (int) ($counts->not_run ?? 0),
                    'percent' => $total > 0 ? round($done / $total * 100, 1) : 0.0,
                ];

                $cycle->gate = $cycle->gateStatus();

                return $cycle;
            });

        $assignedIds = TestCase::query()
            ->whereHas('cycles', fn ($query) => $query->where('uat_cycles.status', '!=', 'ditutup'))
            ->pluck('test_cases.id')
            ->all();

        $availableCases = TestCase::query()
            ->whereNotIn('id', $assignedIds)
            ->orderBy('module')
            ->orderBy('no')
            ->limit(200)
            ->get(['id', 'module', 'test_id', 'no']);

        return view('cycles.index', [
            'cycles' => $cycles,
            'availableCases' => $availableCases,
        ]);
    }

    public function create(): View
    {
        return view('cycles.form', [
            'cycle' => new UatCycle([
                'status' => 'aktif',
                'start_date' => now()->toDateString(),
            ]),
        ]);
    }

    public function store(StoreUatCycleRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['created_by'] = $request->user()->id;

        UatCycle::create($data);

        return redirect()->route('cycles.index')
            ->with('status', 'Ronde UAT berhasil dibuat.');
    }

    public function edit(UatCycle $cycle): View
    {
        return view('cycles.form', ['cycle' => $cycle]);
    }

    public function update(UpdateUatCycleRequest $request, UatCycle $cycle): RedirectResponse
    {
        $cycle->update($request->validated());

        return redirect()->route('cycles.index')
            ->with('status', 'Ronde UAT berhasil diperbarui.');
    }

    public function destroy(UatCycle $cycle): RedirectResponse
    {
        $cycle->delete();

        return redirect()->route('cycles.index')
            ->with('status', 'Ronde UAT berhasil dihapus.');
    }

    /**
     * Tutup ronde dengan gate: temuan terbuka & test case yang belum lulus harus nol.
     */
    public function close(Request $request, UatCycle $cycle): RedirectResponse
    {
        $gate = $cycle->gateStatus();

        if (! $gate['can_close'] && ! $request->boolean('force')) {
            return back()->withErrors([
                'gate' => 'Ronde belum bisa ditutup: '.implode(', ', $gate['blockers']).'.',
            ]);
        }

        $cycle->update([
            'status' => 'ditutup',
            'closed_at' => now(),
            'gate_notes' => $request->filled('gate_notes') ? (string) $request->input('gate_notes') : null,
        ]);

        return back()->with('status', 'Ronde UAT ditutup.'.($gate['can_close'] ? '' : ' (ditutup paksa)'));
    }

    /**
     * Lepaskan test case dari ronde.
     */
    public function remove(UatCycle $cycle, TestCase $testCase): RedirectResponse
    {
        $cycle->testCases()->detach($testCase->id);

        return back()->with('status', 'Test case dikeluarkan dari ronde '.$cycle->name.'.');
    }

    /**
     * Tambahkan test case ke ronde.
     */
    public function assign(Request $request, UatCycle $cycle): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer', 'exists:test_cases,id'],
        ]);

        $cycle->testCases()->syncWithoutDetaching($data['ids']);

        return back()->with('status', count($data['ids']).' test case ditambahkan ke ronde '.$cycle->name.'.');
    }
}
