<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUatCycleRequest;
use App\Http\Requests\UpdateUatCycleRequest;
use App\Models\TestCase;
use App\Models\UatCycle;
use App\Models\UatFinding;
use App\Models\ChangeLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UatCycleController extends Controller
{
    public function index(): View
    {
        $cycles = UatCycle::query()
            ->withCount('testCases')
            ->orderByRaw("case status when 'aktif' then 0 when 'draft' then 1 else 2 end")
            ->orderByDesc('id')
            ->get();

        $cycleIds = $cycles->pluck('id')->all();

        $countsByCycle = \Illuminate\Support\Facades\DB::table('cycle_test_case')
            ->join('test_cases', 'test_cases.id', '=', 'cycle_test_case.test_case_id')
            ->whereIn('cycle_test_case.uat_cycle_id', $cycleIds)
            ->selectRaw('cycle_test_case.uat_cycle_id as cycle_id, count(*) as total')
            ->selectRaw('sum(case when test_cases.result = ? then 1 else 0 end) as passed', [TestCase::RESULT_PASSED])
            ->selectRaw('sum(case when test_cases.result = ? then 1 else 0 end) as failed', [TestCase::RESULT_FAILED])
            ->selectRaw('sum(case when test_cases.result = ? then 1 else 0 end) as blocked', [TestCase::RESULT_BLOCKED])
            ->selectRaw('sum(case when test_cases.result = ? then 1 else 0 end) as not_run', [TestCase::RESULT_NOT_RUN])
            ->groupBy('cycle_test_case.uat_cycle_id')
            ->get()
            ->keyBy('cycle_id');

        $openFindingsByCycle = UatFinding::query()
            ->whereIn('uat_cycle_id', $cycleIds)
            ->whereIn('status', UatFinding::OPEN_STATUSES)
            ->selectRaw('uat_cycle_id, count(*) as total')
            ->groupBy('uat_cycle_id')
            ->pluck('total', 'uat_cycle_id');

        foreach ($cycles as $cycle) {
            $counts = $countsByCycle->get($cycle->id);
            $total = (int) ($counts->total ?? 0);
            $passed = (int) ($counts->passed ?? 0);
            $failed = (int) ($counts->failed ?? 0);
            $blocked = (int) ($counts->blocked ?? 0);
            $notRun = (int) ($counts->not_run ?? 0);
            $done = $passed + $failed + $blocked;

            $cycle->progress = [
                'total' => $total,
                'passed' => $passed,
                'failed' => $failed,
                'blocked' => $blocked,
                'not_run' => $notRun,
                'percent' => $total > 0 ? round($done / $total * 100, 1) : 0.0,
            ];

            $openFindings = (int) ($openFindingsByCycle[$cycle->id] ?? 0);
            $unfinished = $total - $passed;
            $blockers = [];
            if ($openFindings > 0) {
                $blockers[] = $openFindings.' temuan masih terbuka';
            }
            if ($unfinished > 0) {
                $blockers[] = $unfinished.' test case belum lulus';
            }
            $cycle->gate = [
                'blockers' => $blockers,
                'open_findings' => $openFindings,
                'unfinished_cases' => $unfinished,
                'can_close' => $blockers === [],
            ];
        }

        $assignedIds = TestCase::query()
            ->whereHas('cycles', fn ($query) => $query->where('uat_cycles.status', '!=', 'ditutup'))
            ->pluck('test_cases.id')
            ->all();

        $availableCases = TestCase::query()
            ->visibleTo(request()->user())
            ->where('approval_status', TestCase::APPROVAL_APPROVED)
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
        if ($guard = $this->lockedGuard($cycle, $request)) {
            return $guard;
        }

        $cycle->update($request->validated());

        return redirect()->route('cycles.index')
            ->with('status', 'Ronde UAT berhasil diperbarui.');
    }

    public function destroy(Request $request, UatCycle $cycle): RedirectResponse
    {
        if ($cycle->locked) {
            return back()->withErrors(['cycle' => 'Ronde sudah dikunci. Admin dapat membuka kunci terlebih dahulu.']);
        }

        if (! $request->user()->isAdmin() && $cycle->status === 'ditutup') {
            return back()->withErrors(['cycle' => 'Ronde yang sudah ditutup hanya dapat dihapus oleh admin.']);
        }

        $cycle->delete();

        return redirect()->route('cycles.index')
            ->with('status', 'Ronde UAT berhasil dihapus.');
    }

    /**
     * Tutup ronde dengan gate: temuan terbuka & test case yang belum lulus harus nol.
     */
    /**
     * Setujui atau tolak hasil UAT (sign-off) dan kunci snapshot bukti.
     */
    public function signoff(Request $request, UatCycle $cycle): RedirectResponse
    {
        $user = $request->user();

        if (! $user->isAdmin() && ! $user->isStakeholder()) {
            return back()->withErrors(['decision' => 'Keputusan sign-off hanya dapat diberikan oleh Business Owner atau admin.']);
        }

        $data = $request->validate([
            'decision' => ['required', Rule::in(['accepted', 'rejected'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($cycle->locked) {
            return back()->withErrors(['decision' => 'Ronde sudah dikunci dengan keputusan sign-off.']);
        }

        $gate = $cycle->gateStatus();

        if ($data['decision'] === 'accepted' && ! $gate['can_close']) {
            return back()->withErrors(['decision' => 'Belum bisa disetujui: '.implode(', ', $gate['blockers']).'.']);
        }

        $cases = $cycle->testCases()->with('project:id,name')->get(['test_cases.id', 'test_cases.test_id', 'test_cases.module', 'test_cases.result', 'test_cases.test_project_id', 'test_cases.build_version', 'test_cases.environment']);
        $findings = $cycle->findings()->orderBy('id')->get(['id', 'title', 'severity', 'priority', 'status', 'assignee_id', 'closed_at']);
        $requirements = \App\Models\Requirement::query()
            ->where(function ($query) use ($cases, $findings) {
                $query->whereIn('id', \Illuminate\Support\Facades\DB::table('requirement_test_case')->whereIn('test_case_id', $cases->pluck('id'))->pluck('requirement_id'))
                    ->orWhereIn('id', $findings->pluck('requirement_id')->filter());
            })
            ->with(['testCases:id,test_id,result'])
            ->orderBy('code')
            ->get();

        $snapshot = [
            'cycle' => [
                'id' => $cycle->id,
                'name' => $cycle->name,
                'build_version' => $cycle->build_version,
                'environment' => $cycle->environment,
                'scope' => $cycle->scope,
                'exit_criteria' => $cycle->exit_criteria,
                'start_date' => $cycle->start_date?->toDateString(),
                'end_date' => $cycle->end_date?->toDateString(),
            ],
            'gate' => $gate,
            'summary' => [
                'total_cases' => $cases->count(),
                'passed' => $cases->where('result', TestCase::RESULT_PASSED)->count(),
                'failed' => $cases->where('result', TestCase::RESULT_FAILED)->count(),
                'blocked' => $cases->where('result', TestCase::RESULT_BLOCKED)->count(),
                'not_run' => $cases->where('result', TestCase::RESULT_NOT_RUN)->count(),
                'findings_total' => $findings->count(),
                'findings_open' => $findings->filter->isOpen()->count(),
                'evidence_count' => \App\Models\TestCaseEvidence::query()->whereIn('test_case_id', $cases->pluck('id'))->count(),
                'requirements_total' => $requirements->count(),
                'requirements_covered' => $requirements->filter(fn ($r) => $r->testCases->isNotEmpty())->count(),
            ],
            'decision' => $data['decision'],
            'notes' => $data['notes'] ?? null,
            'decided_by' => ['id' => $user->id, 'name' => $user->name, 'role' => $user->role],
            'decided_at' => now()->toDateTimeString(),
            'test_cases' => $cases->map(fn ($c) => [
                'id' => $c->id,
                'test_id' => $c->test_id,
                'module' => $c->module,
                'project' => $c->project?->name,
                'build_version' => $c->build_version,
                'environment' => $c->environment,
                'result' => $c->result,
            ])->values()->all(),
            'findings' => $findings->map(fn ($f) => [
                'id' => $f->id,
                'title' => $f->title,
                'severity' => $f->severity,
                'priority' => $f->priority,
                'status' => $f->status,
                'closed_at' => $f->closed_at?->toIso8601String(),
            ])->values()->all(),
            'requirements' => $requirements->map(fn ($r) => [
                'code' => $r->code,
                'title' => $r->title,
                'test_case_count' => $r->testCases->count(),
                'all_passed' => $r->testCases->isNotEmpty() && $r->testCases->every(fn ($tc) => $tc->result === TestCase::RESULT_PASSED),
            ])->values()->all(),
        ];

        $accepted = $data['decision'] === 'accepted';

        $cycle->update([
            'signoff_decision' => $data['decision'],
            'signoff_notes' => $data['notes'] ?? null,
            'signoff_snapshot' => $snapshot,
            'signed_off_by' => $user->id,
            'signed_off_at' => now(),
            'locked' => $accepted,
            'status' => $accepted ? 'ditutup' : $cycle->status,
            'closed_at' => $accepted ? now() : $cycle->closed_at,
        ]);

        if ($accepted) {
            $this->logCycleChange($cycle, ['Status' => ['old' => 'Terbuka', 'new' => 'Ditutup (sign-off)'], 'Dikunci' => ['old' => 'Tidak', 'new' => 'Ya']], $user->id);
        }

        return back()->with('status', $accepted ? 'Hasil UAT disetujui dan dikunci.' : 'Hasil UAT ditolak. Catatan tersimpan.');
    }

    /**
     * Buka kunci ronde yang sudah disetujui (khusus admin) dengan jejak audit.
     */
    public function unlock(Request $request, UatCycle $cycle): RedirectResponse
    {
        if (! $cycle->locked) {
            return back()->with('status', 'Ronde tidak dalam keadaan terkunci.');
        }

        $cycle->update(['locked' => false]);

        $this->logCycleChange($cycle, [
            'Kunci' => ['old' => 'Terkunci', 'new' => 'Dibuka'],
            'Alasan' => ['old' => '—', 'new' => $request->filled('reason') ? (string) $request->input('reason') : 'Dibuka oleh admin'],
        ], $request->user()->id);

        return back()->with('status', 'Kunci ronde dibuka. Snapshot sign-off sebelumnya tetap tersimpan.');
    }

    public function close(Request $request, UatCycle $cycle): RedirectResponse
    {
        if ($guard = $this->lockedGuard($cycle, $request)) {
            return $guard;
        }

        $gate = $cycle->gateStatus();
        $force = $request->boolean('force');

        if ($force && ! $request->user()->isAdmin()) {
            return back()->withErrors(['gate' => 'Penutupan paksa hanya dapat dilakukan oleh admin.']);
        }

        if (! $gate['can_close'] && ! $force) {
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
    public function remove(Request $request, UatCycle $cycle, TestCase $testCase): RedirectResponse
    {
        if ($guard = $this->lockedGuard($cycle, $request)) {
            return $guard;
        }

        $cycle->testCases()->detach($testCase->id);

        return back()->with('status', 'Test case dikeluarkan dari ronde '.$cycle->name.'.');
    }

    /**
     * Tambahkan test case ke ronde.
     */
    public function assign(Request $request, UatCycle $cycle): RedirectResponse
    {
        if ($guard = $this->lockedGuard($cycle, $request)) {
            return $guard;
        }

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer', 'exists:test_cases,id'],
        ]);

        $allowedIds = TestCase::query()
            ->visibleTo($request->user())
            ->whereIn('id', $data['ids'])
            ->where('approval_status', TestCase::APPROVAL_APPROVED)
            ->pluck('id')
            ->all();

        if ($allowedIds === []) {
            return back()->withErrors(['ids' => 'Hanya test case berstatus Approved yang dapat ditambahkan ke ronde UAT. Setujui test case terlebih dahulu.']);
        }

        $cycle->testCases()->syncWithoutDetaching($allowedIds);

        $skipped = count($data['ids']) - count($allowedIds);

        return back()->with('status', count($allowedIds).' test case ditambahkan ke ronde '.$cycle->name.'.'
            .($skipped > 0 ? " {$skipped} test case dilewati karena belum Approved." : ''));
    }

    private function lockedGuard(UatCycle $cycle, Request $request): ?RedirectResponse
    {
        if (! $cycle->locked) {
            return null;
        }

        return back()->withErrors(['cycle' => 'Ronde sudah disetujui (sign-off) dan dikunci. Admin dapat membuka kunci terlebih dahulu.']);
    }

    /**
     * @param  array<string, array{old: string, new: string}>  $changes
     */
    private function logCycleChange(UatCycle $cycle, array $changes, ?int $userId): void
    {
        \App\Models\ChangeLog::create([
            'auditable_type' => UatCycle::class,
            'auditable_id' => $cycle->id,
            'action' => \App\Models\ChangeLog::ACTION_UPDATED,
            'changes' => $changes,
            'user_id' => $userId,
        ]);
    }
}
