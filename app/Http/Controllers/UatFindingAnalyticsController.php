<?php

namespace App\Http\Controllers;

use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\UatFinding;
use App\Models\UatFindingAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class UatFindingAnalyticsController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = [
            'project_id' => $request->filled('project_id') ? (int) $request->query('project_id') : null,
            'module' => $request->filled('module') ? (string) $request->query('module') : null,
            'from' => $request->filled('from') ? (string) $request->query('from') : null,
            'to' => $request->filled('to') ? (string) $request->query('to') : null,
        ];

        $base = UatFinding::query()
            ->visibleTo($request->user())
            ->when($filters['project_id'], fn ($q, $id) => $q->where('test_project_id', $id))
            ->when($filters['module'], fn ($q, $module) => $q->whereHas('testCase', fn ($t) => $t->where('module', $module)))
            ->when($filters['from'], fn ($q, $from) => $q->where('uat_findings.created_at', '>=', $from.' 00:00:00'))
            ->when($filters['to'], fn ($q, $to) => $q->where('uat_findings.created_at', '<=', $to.' 23:59:59'));

        $total = (clone $base)->count();
        $open = (clone $base)->open()->count();
        $overdue = (clone $base)->open()->whereNotNull('due_date')->whereDate('due_date', '<', now())->count();
        $closedFindings = (clone $base)->whereNotNull('closed_at')->get(['created_at', 'closed_at']);
        $avgResolution = $closedFindings->avg(fn (UatFinding $finding) => $finding->created_at?->diffInHours($finding->closed_at) / 24);

        $moduleStats = (clone $base)
            ->join('test_cases', 'test_cases.id', '=', 'uat_findings.test_case_id')
            ->select('test_cases.module', DB::raw('count(*) as total'))
            ->selectRaw("sum(case when uat_findings.status in ('terbuka','proses') then 1 else 0 end) as open_count")
            ->groupBy('test_cases.module')
            ->orderByDesc('total')
            ->get()
            ->map(function ($row) {
                $cases = TestCase::query()->where('module', $row->module)->count();
                $row->case_count = $cases;
                $row->density = $cases > 0 ? round($row->total / $cases, 2) : 0;

                return $row;
            });

        $weekly = collect(range(7, 0))->map(function ($weeksAgo) use ($base) {
            $start = Carbon::today()->subWeeks($weeksAgo)->startOfWeek();
            $end = $start->copy()->endOfWeek();
            $count = (clone $base)->whereBetween('created_at', [$start, $end])->count();

            return [
                'label' => $start->format('d/m').' - '.$end->format('d/m'),
                'count' => $count,
            ];
        });

        $reopened = UatFindingAudit::query()
            ->where('action', 'updated')
            ->whereIn('uat_finding_id', (clone $base)->pluck('uat_findings.id'))
            ->get()
            ->filter(function (UatFindingAudit $audit) {
                $status = $audit->changes['Status'] ?? null;

                return $status
                    && in_array($status['old'], ['selesai', 'ditutup'], true)
                    && ! in_array($status['new'], ['selesai', 'ditutup'], true);
            })
            ->pluck('uat_finding_id')
            ->unique()
            ->count();

        $reopenRate = $closedFindings->count() > 0 ? round($reopened / $closedFindings->count() * 100, 1) : 0;

        // Rasio lulus retest pertama: temuan ditutup tanpa pernah dibuka ulang.
        $closedTotal = $closedFindings->count();
        $passedFirstRetest = (clone $base)->whereNotNull('closed_at')->where('reopen_count', 0)->count();
        $retestPassRate = $closedTotal > 0 ? round($passedFirstRetest / $closedTotal * 100, 1) : 0.0;

        // Defect density: jumlah temuan dibanding test case yang sudah dieksekusi.
        $executedCases = TestCase::query()
            ->visibleTo($request->user())
            ->when($filters['project_id'], fn ($q, $id) => $q->where('test_project_id', $id))
            ->when($filters['module'], fn ($q, $module) => $q->where('module', $module))
            ->where('result', '!=', TestCase::RESULT_NOT_RUN)
            ->count();
        $defectDensity = $executedCases > 0 ? round($total / $executedCases, 2) : 0.0;

        $developerStats = (clone $base)
            ->whereNotNull('assignee_id')
            ->select('assignee_id', DB::raw('count(*) as total'))
            ->selectRaw("sum(case when closed_at is not null then 1 else 0 end) as closed_count")
            ->selectRaw("sum(case when status in ('terbuka','proses','siap_uji','perlu_diperbaiki','ditunda') then 1 else 0 end) as open_count")
            ->groupBy('assignee_id')
            ->get()
            ->map(function ($row) {
                $row->developer = \App\Models\User::find($row->assignee_id);

                return $row;
            })
            ->sortByDesc('total')
            ->values();

        $cycleStats = (clone $base)
            ->whereNotNull('uat_cycle_id')
            ->select('uat_cycle_id', DB::raw('count(*) as total'))
            ->selectRaw("sum(case when status in ('terbuka','proses','siap_uji','perlu_diperbaiki','ditunda') then 1 else 0 end) as open_count")
            ->groupBy('uat_cycle_id')
            ->get()
            ->map(function ($row) {
                $row->cycle = \App\Models\UatCycle::find($row->uat_cycle_id);

                return $row;
            })
            ->sortByDesc('total')
            ->values();

        $projectStats = (clone $base)
            ->whereNotNull('test_project_id')
            ->select('test_project_id', DB::raw('count(*) as total'))
            ->selectRaw("sum(case when status in ('terbuka','proses') then 1 else 0 end) as open_count")
            ->groupBy('test_project_id')
            ->get()
            ->map(function ($row) {
                $row->project = TestProject::find($row->test_project_id);

                return $row;
            });

        return view('findings.analytics', [
            'filters' => $filters,
            'projects' => TestProject::query()->visibleTo($request->user())->orderBy('name')->get(),
            'modules' => TestCase::query()->visibleTo($request->user())->whereNotNull('module')->distinct()->orderBy('module')->pluck('module'),
            'stats' => compact('total', 'open', 'overdue', 'avgResolution', 'reopenRate', 'reopened', 'retestPassRate', 'defectDensity'),
            'moduleStats' => $moduleStats,
            'projectStats' => $projectStats,
            'developerStats' => $developerStats,
            'cycleStats' => $cycleStats,
            'weekly' => $weekly,
        ]);
    }
}
