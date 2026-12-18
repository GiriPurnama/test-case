<?php

namespace App\Http\Controllers;

use App\Models\Release;
use App\Models\ReleaseBaseline;
use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\UatFinding;
use App\Models\UatFindingAudit;
use App\Services\ReleaseGateService;
use App\Services\ReleaseReadinessService;
use App\Services\ReleaseWebhook;
use App\Support\SlaCalculator;
use App\Support\UatFindingAuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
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

    /**
     * Bekukan baseline test case untuk sebuah rilis.
     */
    public function freezeBaseline(Request $request, Release $release): RedirectResponse
    {
        $this->authorizeManage($request, $release->project);

        if ($release->hasBaseline()) {
            return back()->withErrors(['baseline' => 'Baseline rilis ini sudah dibekukan.']);
        }

        $cases = TestCase::query()
            ->where('test_project_id', $release->test_project_id)
            ->orderBy('no')
            ->orderBy('id')
            ->get();

        if ($cases->isEmpty()) {
            return back()->withErrors(['baseline' => 'Belum ada test case pada proyek ini untuk dibekukan.']);
        }

        DB::transaction(function () use ($release, $cases, $request) {
            foreach ($cases as $case) {
                ReleaseBaseline::create([
                    'release_id' => $release->id,
                    'test_case_id' => $case->id,
                    'test_id' => $case->test_id,
                    'module' => $case->module,
                    'function_name' => $case->function_name,
                    'result' => $case->result,
                    'version' => (int) ($case->version ?: 1),
                    'approval_status' => $case->approval_status ?? TestCase::APPROVAL_APPROVED,
                    'snapshot' => $case->snapshot(),
                ]);
            }

            $release->update([
                'baseline_frozen_at' => now(),
                'baseline_frozen_by' => $request->user()->id,
            ]);
        });

        return redirect()->route('releases.index', ['project_id' => $release->test_project_id])
            ->with('status', 'Baseline rilis dibekukan dengan '.$cases->count().' test case.');
    }

    /**
     * Bandingkan baseline dua rilis pada proyek yang sama.
     */
    public function compare(Request $request): View
    {
        $user = $request->user();
        $projects = TestProject::query()->visibleTo($user)->orderBy('name')->get();
        $projectId = $request->integer('project_id') ?: null;

        $releases = Release::query()
            ->whereIn('test_project_id', $projects->pluck('id'))
            ->when($projectId, fn ($query, $id) => $query->where('test_project_id', $id))
            ->orderByDesc('id')
            ->get();

        $fromId = $request->integer('from') ?: null;
        $toId = $request->integer('to') ?: null;
        $from = $fromId ? $releases->firstWhere('id', $fromId) : null;
        $to = $toId ? $releases->firstWhere('id', $toId) : null;

        $diff = null;

        if ($from && $to) {
            $old = $from->baselines()->get()->keyBy('test_case_id');
            $new = $to->baselines()->get()->keyBy('test_case_id');

            $added = $new->reject(fn ($row, $id) => $old->has($id))->values();
            $removed = $old->reject(fn ($row, $id) => $new->has($id))->values();
            $changed = collect();

            foreach ($new as $id => $row) {
                $previous = $old->get($id);
                if (! $previous) {
                    continue;
                }
                if ($previous->result !== $row->result || $previous->version !== $row->version || $previous->approval_status !== $row->approval_status) {
                    $changed->push(['old' => $previous, 'new' => $row]);
                }
            }

            $regressions = collect();
            foreach ($new as $id => $row) {
                $previous = $old->get($id);
                if (! $previous) {
                    continue;
                }
                if ($previous->result === TestCase::RESULT_PASSED
                    && in_array($row->result, [TestCase::RESULT_FAILED, TestCase::RESULT_BLOCKED], true)) {
                    $regressions->push(['old' => $previous, 'new' => $row]);
                }
            }

            $existingFindings = UatFinding::query()
                ->whereIn('test_case_id', $regressions->pluck('new.test_case_id')->all())
                ->whereIn('status', UatFinding::OPEN_STATUSES)
                ->where('title', 'like', 'Regresi:%')
                ->orderByDesc('id')
                ->get()
                ->unique('test_case_id')
                ->keyBy('test_case_id');

            $regressions = $regressions->map(function (array $item) use ($existingFindings) {
                $item['finding'] = $existingFindings->get($item['new']->test_case_id);

                return $item;
            })->values();

            $diff = [
                'added' => $added,
                'removed' => $removed,
                'changed' => $changed,
                'regressions' => $regressions,
                'from' => $from,
                'to' => $to,
            ];
        }

        return view('releases.compare', [
            'projects' => $projects,
            'releases' => $releases,
            'projectId' => $projectId,
            'fromId' => $fromId,
            'toId' => $toId,
            'diff' => $diff,
        ]);
    }

    /**
     * Buat temuan regresi dari tabel perbandingan rilis.
     */
    public function storeRegressionFinding(Request $request, Release $release): RedirectResponse
    {
        $this->authorizeManage($request, $release->project);

        $data = $request->validate([
            'test_case_id' => ['required', 'integer', 'exists:test_cases,id'],
            'from_release_id' => ['nullable', 'integer', 'exists:releases,id'],
        ]);

        $case = TestCase::findOrFail($data['test_case_id']);
        abort_if((int) $case->test_project_id !== (int) $release->test_project_id, 404, 'Test case bukan milik proyek rilis ini.');
        abort_if(! $case->project || ! $case->project->isVisibleTo($request->user()), 403, 'Proyek tidak dapat diakses.');

        $existing = UatFinding::query()
            ->where('test_case_id', $case->id)
            ->whereIn('status', UatFinding::OPEN_STATUSES)
            ->where('title', 'like', 'Regresi:%')
            ->orderByDesc('id')
            ->first();

        if ($existing) {
            return redirect()->route('findings.show', $existing)
                ->with('status', 'Temuan regresi untuk test case ini sudah ada.');
        }

        $from = ! empty($data['from_release_id']) ? Release::find($data['from_release_id']) : null;
        if ($from && (int) $from->test_project_id !== (int) $release->test_project_id) {
            $from = null;
        }

        $oldResult = $from
            ? $from->baselines()->where('test_case_id', $case->id)->value('result')
            : null;
        $newResult = $release->baselines()->where('test_case_id', $case->id)->value('result') ?: $case->result;
        $oldLabel = $oldResult ?: TestCase::RESULT_PASSED;

        $title = 'Regresi: '.($case->test_id ?: '#'.$case->id).' — '.Str::limit((string) ($case->function_name ?: $case->module ?: 'test case'), 140, '');
        $description = 'Regresi terdeteksi dari rilis '.($from?->name ?? 'sebelumnya').' ('.$oldLabel.')'
            .' ke rilis '.$release->name.' ('.$newResult.').'
            .' Test case: '.($case->test_id ?: '#'.$case->id).' — '.($case->module ?: '—').'.';

        $due = SlaCalculator::dueDate('tinggi', null, (int) config('uat.priority_sla_days.high', 3)) ?? now()->addDays(3);

        $finding = UatFinding::create([
            'test_case_id' => $case->id,
            'test_project_id' => $release->test_project_id,
            'title' => Str::limit($title, 200, ''),
            'description' => $description,
            'severity' => 'tinggi',
            'priority' => 'high',
            'status' => 'terbuka',
            'build_version' => $release->version,
            'environment' => $release->environment,
            'due_date' => $due->toDateString(),
            'sla_due_date' => $due->toDateString(),
            'sla_days' => (int) config('uat.sla_days.tinggi', 3),
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_CREATED, null, $request->user());

        return redirect()->route('findings.show', $finding)
            ->with('status', 'Temuan regresi berhasil dibuat.');
    }

    /**
     * Halaman skor kesiapan rilis beserta tren antar-rilis.
     */
    public function readiness(Request $request, Release $release, ReleaseReadinessService $readiness): View
    {
        abort_if(! $release->project || ! $release->project->isVisibleTo($request->user()), 403, 'Proyek tidak dapat diakses.');

        $evaluation = $readiness->evaluate($release);
        $releases = Release::query()
            ->where('test_project_id', $release->test_project_id)
            ->orderBy('start_date')
            ->orderBy('id')
            ->get();

        $trend = $releases->map(function (Release $item) use ($readiness, $release) {
            $ev = $readiness->evaluate($item);

            return [
                'release' => $item,
                'score' => $ev['score'],
                'level' => $ev['level'],
                'current' => $item->id === $release->id,
            ];
        });

        return view('releases.readiness', [
            'release' => $release->load(['project', 'testPlan']),
            'evaluation' => $evaluation,
            'trend' => $trend,
        ]);
    }

    /**
     * Form penyusunan Berita Acara UAT.
     */
    public function beritaAcaraForm(Request $request, Release $release): View
    {
        $this->authorizeManage($request, $release->project);

        $release->load(['project', 'creator', 'releaser']);
        $signatories = $release->berita_acara_signatories ?: $this->defaultSignatories($release);

        return view('releases.berita-acara', [
            'release' => $release,
            'signatories' => $signatories,
            'gate' => $release->gate_snapshot ?: app(ReleaseGateService::class)->evaluate($release),
        ]);
    }

    /**
     * Simpan data Berita Acara lalu arahkan ke unduhan PDF.
     */
    public function beritaAcaraStore(Request $request, Release $release): RedirectResponse
    {
        $this->authorizeManage($request, $release->project);

        $data = $request->validate([
            'berita_acara_number' => ['required', 'string', 'max:100'],
            'signatories' => ['required', 'array', 'min:1', 'max:4'],
            'signatories.*.name' => ['required', 'string', 'max:150'],
            'signatories.*.role' => ['required', 'string', 'max:150'],
        ]);

        $release->update([
            'berita_acara_number' => $data['berita_acara_number'],
            'berita_acara_signatories' => array_values($data['signatories']),
            'berita_acara_generated_at' => now(),
        ]);

        return redirect()->route('releases.berita-acara.pdf', $release)
            ->with('status', 'Berita Acara berhasil disimpan. PDF sedang diunduh.');
    }

    /**
     * Unduh Berita Acara UAT dalam bentuk PDF.
     */
    public function beritaAcaraPdf(Request $request, Release $release)
    {
        $this->authorizeManage($request, $release->project);

        $release->load(['project', 'creator', 'releaser']);
        $evaluation = $release->gate_snapshot ?: app(ReleaseGateService::class)->evaluate($release);

        $cases = TestCase::query()->where('test_project_id', $release->test_project_id)->get();
        $counts = [
            'total' => $cases->count(),
            'passed' => $cases->where('result', TestCase::RESULT_PASSED)->count(),
            'failed' => $cases->where('result', TestCase::RESULT_FAILED)->count(),
            'blocked' => $cases->where('result', TestCase::RESULT_BLOCKED)->count(),
            'not_run' => $cases->where('result', TestCase::RESULT_NOT_RUN)->count(),
        ];

        $findings = UatFinding::query()
            ->where(function ($query) use ($release) {
                $query->where('test_project_id', $release->test_project_id)
                    ->orWhereHas('testCase', fn ($case) => $case->where('test_project_id', $release->test_project_id));
            })
            ->orderBy('severity')
            ->orderByDesc('id')
            ->get();

        $pdf = Pdf::loadView('releases.berita-acara-pdf', [
            'release' => $release,
            'gate' => $evaluation,
            'counts' => $counts,
            'findings' => $findings,
            'openFindings' => $findings->whereIn('status', UatFinding::OPEN_STATUSES),
            'signatories' => $release->berita_acara_signatories ?: $this->defaultSignatories($release),
            'number' => $release->berita_acara_number ?: 'BA-UAT-'.($release->version ?: $release->id),
            'generatedAt' => now(),
        ])->setPaper('a4', 'portrait');

        $filename = 'berita-acara-uat-'.\Illuminate\Support\Str::slug($release->name.' '.($release->version ?: '')).'.pdf';

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            $filename,
            ['Content-Type' => 'application/pdf'],
        );
    }

    /**
     * @return array<int, array{name: string, role: string}>
     */
    private function defaultSignatories(Release $release): array
    {
        $project = $release->project;
        $signoff = is_array($project?->signoff) ? $project->signoff : [];
        $rows = [];

        foreach (['pembuat' => 'Pembuat', 'peninjau' => 'Peninjau', 'penyetuju' => 'Penyetuju'] as $key => $label) {
            $name = $signoff[$key]['name'] ?? $signoff[$key] ?? null;
            if (filled($name)) {
                $rows[] = ['name' => (string) $name, 'role' => (string) ($signoff[$key]['role'] ?? $label)];
            }
        }

        if ($rows === []) {
            $rows = [
                ['name' => $release->creator?->name ?: 'Penguji', 'role' => 'Pembuat Berita Acara'],
                ['name' => $release->releaser?->name ?: ($release->creator?->name ?: 'Penyetuju'), 'role' => 'Penyetuju'],
            ];
        }

        return $rows;
    }

    private function authorizeManage(Request $request, ?TestProject $project): void
    {
        $user = $request->user();
        abort_if(! $project || ! $project->isVisibleTo($user), 403, 'Proyek tidak dapat diakses.');
        abort_if($user->isDeveloper(), 403);
        abort_if(! $user->isAdmin() && $user->projectRole($project->id) === 'viewer', 403, 'Peran viewer hanya dapat membaca.');
    }
}
