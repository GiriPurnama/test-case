<?php

namespace App\Http\Controllers;

use App\Exports\FindingsExport;
use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\UatFinding;
use App\Models\UatFindingAudit;
use App\Models\User;
use App\Services\FindingIssueTracker;
use App\Support\UatFindingAuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class UatFindingController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $findings = $this->query($filters)
            ->with(['testCase', 'assignee', 'project'])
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
            'modules' => TestCase::query()->whereNotNull('module')->distinct()->orderBy('module')->pluck('module'),
            'stats' => $this->stats($filters),
        ]);
    }

    public function exportExcel(Request $request)
    {
        [$findings, $meta] = $this->exportData($request);

        return Excel::download(
            new FindingsExport($findings, $meta),
            'temuan-uat-'.Carbon::now()->format('Y-m-d').'.xlsx',
        );
    }

    public function exportPdf(Request $request)
    {
        [$findings, $meta] = $this->exportData($request);

        $pdf = Pdf::loadView('findings.pdf', [
            'findings' => $findings,
            'meta' => $meta,
            'stats' => $this->stats($this->filters($request)),
        ])->setPaper('a4', 'landscape');

        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $dompdf->getCanvas()->page_text(
            700,
            560,
            'Halaman {PAGE_NUM} dari {PAGE_COUNT}',
            $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal'),
            7,
            [0.58, 0.64, 0.72],
        );

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            'temuan-uat-'.Carbon::now()->format('Y-m-d').'.pdf',
            ['Content-Type' => 'application/pdf'],
        );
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

        if (empty($data['due_date'])) {
            $slaDays = (int) config('uat.sla_days.'.$data['severity'], 0);

            if ($slaDays > 0) {
                $data['due_date'] = now()->addDays($slaDays)->toDateString();
            }
        }

        $data['created_by'] = $request->user()->id;
        $data['updated_by'] = $request->user()->id;

        if (in_array($data['status'], ['selesai', 'ditutup'], true) && empty($data['closed_at'])) {
            $data['closed_at'] = now();
        }

        $finding = UatFinding::create($data);

        UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_CREATED, null, $request->user());

        if ($request->input('return') === 'case' && $finding->test_case_id) {
            return redirect()->route('test-cases.show', $finding->test_case_id)
                ->with('status', 'Temuan berhasil dicatat.');
        }

        return redirect()->route('findings.show', $finding)
            ->with('status', 'Temuan berhasil dibuat.');
    }

    public function show(UatFinding $finding): View
    {
        $this->authorizeProject($finding);

        $finding->load(['testCase', 'assignee', 'project.members', 'attachments.uploader', 'audits.user', 'comments.user']);

        return view('findings.show', [
            'finding' => $finding,
            'trackerReady' => app(FindingIssueTracker::class)->isConfigured(),
        ]);
    }

    /**
     * Papan kanban temuan per status.
     */
    public function board(Request $request): View
    {
        $filters = $this->filters($request);

        $findings = $this->query($filters)
            ->with(['testCase', 'assignee', 'project'])
            ->orderByDesc('severity')
            ->orderBy('due_date')
            ->orderByDesc('id')
            ->get();

        return view('findings.board', [
            'findings' => $findings,
            'filters' => $filters,
            'projects' => TestProject::query()->visibleTo($request->user())->orderBy('name')->get(),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(),
            'modules' => TestCase::query()->whereNotNull('module')->distinct()->orderBy('module')->pluck('module'),
        ]);
    }

    /**
     * Ubah status temuan dari papan kanban.
     */
    public function updateStatus(Request $request, UatFinding $finding): JsonResponse|RedirectResponse
    {
        $this->authorizeProject($finding);

        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(UatFinding::STATUSES))],
        ]);

        $updates = [
            'status' => $data['status'],
            'closed_at' => in_array($data['status'], ['selesai', 'ditutup'], true) ? ($finding->closed_at ?? now()) : null,
            'updated_by' => $request->user()->id,
        ];

        $changes = UatFindingAuditLogger::diff($finding, $updates);
        $finding->update($updates);

        if ($changes !== []) {
            UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_UPDATED, $changes, $request->user());
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'status' => $finding->status]);
        }

        return back()->with('status', 'Status temuan diperbarui.');
    }

    public function edit(UatFinding $finding): View
    {
        $this->authorizeProject($finding);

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
        $this->authorizeProject($finding);

        $data = $this->validated($request);

        $data['updated_by'] = $request->user()->id;

        if (in_array($data['status'], ['selesai', 'ditutup'], true)) {
            $data['closed_at'] = $finding->closed_at ?? now();
        } else {
            $data['closed_at'] = null;
        }

        $changes = UatFindingAuditLogger::diff($finding, $data);

        $finding->update($data);

        if ($changes !== []) {
            UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_UPDATED, $changes, $request->user());
        }

        if ($request->input('return') === 'case' && $finding->test_case_id) {
            return redirect()->route('test-cases.show', $finding->test_case_id)
                ->with('status', 'Temuan berhasil diperbarui.');
        }

        return redirect()->route('findings.show', $finding)
            ->with('status', 'Temuan berhasil diperbarui.');
    }

    public function destroy(UatFinding $finding): RedirectResponse
    {
        $this->authorizeProject($finding);

        foreach ($finding->attachments as $attachment) {
            Storage::disk('local')->delete($attachment->path);
        }

        $finding->delete();

        return redirect()->route('findings.index')
            ->with('status', 'Temuan berhasil dihapus.');
    }

    public function pushTracker(Request $request, UatFinding $finding, FindingIssueTracker $tracker): RedirectResponse
    {
        $this->authorizeProject($finding);

        if ($finding->isSyncedToTracker()) {
            return redirect()->route('findings.show', $finding)
                ->with('status', 'Temuan ini sudah dikirim ke issue tracker.');
        }

        try {
            [$key, $url] = array_values($tracker->push($finding));
        } catch (\Throwable $exception) {
            return redirect()->route('findings.show', $finding)
                ->withErrors(['tracker' => 'Gagal mengirim ke issue tracker: '.$exception->getMessage()]);
        }

        $finding->update([
            'issue_key' => $key,
            'issue_url' => $url,
            'issue_pushed_at' => now(),
        ]);

        UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_TRACKER_PUSHED, [
            'Issue Key' => ['old' => '—', 'new' => $key ?: '—'],
            'Issue URL' => ['old' => '—', 'new' => $url ?: '—'],
        ], $request->user());

        return redirect()->route('findings.show', $finding)
            ->with('status', 'Temuan berhasil dikirim ke issue tracker.');
    }

    private function authorizeProject(UatFinding $finding): void
    {
        $project = $finding->project ?: $finding->testCase?->project;

        abort_if($project && ! $project->isVisibleTo(request()->user()), 403);
    }

    /**
     * @return array{status: ?string, severity: ?string, assignee_id: ?int, project_id: ?int, module: ?string, from: ?string, to: ?string, q: ?string}
     */
    private function filters(Request $request): array
    {
        return [
            'status' => in_array($request->query('status'), array_keys(UatFinding::STATUSES), true) ? $request->query('status') : null,
            'severity' => in_array($request->query('severity'), array_keys(UatFinding::SEVERITIES), true) ? $request->query('severity') : null,
            'assignee_id' => $request->filled('assignee_id') ? (int) $request->query('assignee_id') : null,
            'project_id' => $request->filled('project_id') ? (int) $request->query('project_id') : null,
            'module' => $request->filled('module') ? trim((string) $request->query('module')) : null,
            'from' => $request->filled('from') ? (string) $request->query('from') : null,
            'to' => $request->filled('to') ? (string) $request->query('to') : null,
            'q' => $request->filled('q') ? trim((string) $request->query('q')) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function query(array $filters): Builder
    {
        return UatFinding::query()
            ->when(auth()->user(), fn ($query, $user) => $query->where(function ($inner) use ($user) {
                $inner->whereNull('test_project_id')
                    ->orWhereHas('project', fn ($project) => $project->visibleTo($user));
            }))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['severity'] ?? null, fn ($query, $severity) => $query->where('severity', $severity))
            ->when($filters['assignee_id'] ?? null, fn ($query, $id) => $query->where('assignee_id', $id))
            ->when($filters['project_id'] ?? null, fn ($query, $id) => $query->where('test_project_id', $id))
            ->when($filters['module'] ?? null, fn ($query, $module) => $query->whereHas(
                'testCase',
                fn ($inner) => $inner->where('module', $module)
            ))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->when($filters['q'] ?? null, function ($query, $term) {
                $operator = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $like = '%'.$term.'%';

                $query->where(function ($inner) use ($operator, $like) {
                    $inner->where('title', $operator, $like)
                        ->orWhere('description', $operator, $like);
                });
            });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{total: int, open: int, overdue: int}
     */
    private function stats(array $filters): array
    {
        return [
            'total' => $this->query($filters)->count(),
            'open' => $this->query($filters)->open()->count(),
            'overdue' => $this->query($filters)->open()->whereNotNull('due_date')->whereDate('due_date', '<', now())->count(),
        ];
    }

    /**
     * @return array{0: Collection<int, UatFinding>, 1: array<string, string>}
     */
    private function exportData(Request $request): array
    {
        $filters = $this->filters($request);

        $findings = $this->query($filters)
            ->with(['testCase', 'assignee', 'project'])
            ->orderByRaw("case status when 'terbuka' then 0 when 'proses' then 1 else 2 end")
            ->orderByDesc('severity')
            ->orderByDesc('id')
            ->get();

        $labels = [];

        if ($filters['status']) {
            $labels[] = 'Status: '.(UatFinding::STATUSES[$filters['status']] ?? $filters['status']);
        }

        if ($filters['severity']) {
            $labels[] = 'Severity: '.(UatFinding::SEVERITIES[$filters['severity']] ?? $filters['severity']);
        }

        if ($filters['assignee_id']) {
            $labels[] = 'PIC: '.(User::find($filters['assignee_id'])?->name ?? '#'.$filters['assignee_id']);
        }

        if ($filters['project_id']) {
            $labels[] = 'Proyek: '.(TestProject::find($filters['project_id'])?->name ?? '#'.$filters['project_id']);
        }

        if ($filters['module']) {
            $labels[] = 'Modul: '.$filters['module'];
        }

        if ($filters['from'] || $filters['to']) {
            $labels[] = 'Dibuat: '.($filters['from'] ?: '…').' s.d. '.($filters['to'] ?: '…');
        }

        if ($filters['q']) {
            $labels[] = 'Pencarian: "'.$filters['q'].'"';
        }

        $stats = $this->stats($filters);

        return [$findings, [
            'filter_label' => $labels === [] ? 'Semua temuan' : implode(' · ', $labels),
            'exported_at' => Carbon::now()->format('d/m/Y H:i'),
            'exported_by' => $request->user()->name,
            'summary' => $stats['total'].' temuan · '.$stats['open'].' terbuka · '.$stats['overdue'].' melewati target',
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'test_case_id' => ['nullable', 'integer', 'exists:test_cases,id'],
            'test_project_id' => ['nullable', 'integer', 'exists:test_projects,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'severity' => ['required', Rule::in(array_keys(UatFinding::SEVERITIES))],
            'status' => ['required', Rule::in(array_keys(UatFinding::STATUSES))],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'due_date' => ['nullable', 'date'],
        ]);
    }
}
