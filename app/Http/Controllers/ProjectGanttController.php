<?php

namespace App\Http\Controllers;

use App\Models\ProjectPhase;
use App\Models\TestProject;
use App\Models\UatFinding;
use App\Support\GanttTimeline;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProjectGanttController extends Controller
{
    public function __invoke(Request $request, TestProject $project): View
    {
        abort_if(! $project->isVisibleTo($request->user()), 403);

        $phases = $project->phases()->get();

        $findings = UatFinding::query()
            ->visibleTo($request->user())
            ->where(function ($query) use ($project) {
                $query->where('test_project_id', $project->id)
                    ->orWhereHas('testCase', fn ($inner) => $inner->where('test_project_id', $project->id));
            })
            ->with(['assignee', 'testCase'])
            ->orderByRaw("case priority when 'blocker' then 0 when 'high' then 1 when 'medium' then 2 when 'low' then 3 else 4 end")
            ->orderBy('due_date')
            ->get();

        $timeline = GanttTimeline::build($phases, $findings);

        $phaseRows = $phases->map(function (ProjectPhase $phase) use ($timeline) {
            $span = $timeline->span($phase->start_date, $phase->end_date);

            return [
                'phase' => $phase,
                'left' => $span['left'],
                'width' => $span['width'],
                'label' => $phase->start_date->format('d/m').' - '.$phase->end_date->format('d/m/Y'),
            ];
        });

        $issueRows = $findings->map(function (UatFinding $finding) use ($timeline) {
            $start = $finding->created_at?->copy()->startOfDay() ?? $timeline->start->copy();
            $end = $finding->closed_at?->copy()->startOfDay()
                ?? $finding->due_date?->copy()->startOfDay()
                ?? $finding->updated_at?->copy()->startOfDay()
                ?? $start;

            $span = $timeline->span($start, $end);

            return [
                'finding' => $finding,
                'left' => $span['left'],
                'width' => $span['width'],
                'label' => $start->format('d/m').' - '.$end->format('d/m/Y'),
            ];
        });

        $totalMandays = (float) $phases->sum('mandays');
        $issueMandays = (float) $findings->sum('estimated_mandays');
        $completedPhases = $phases->where('status', 'selesai')->count();

        return view('projects.gantt', [
            'project' => $project,
            'phaseRows' => $phaseRows,
            'issueRows' => $issueRows,
            'timeline' => $timeline,
            'stats' => [
                'phases' => $phases->count(),
                'completed_phases' => $completedPhases,
                'phase_mandays' => $totalMandays,
                'issue_mandays' => $issueMandays,
                'issues' => $findings->count(),
                'open_issues' => $findings->filter(fn (UatFinding $finding) => $finding->isOpen())->count(),
                'progress' => $phases->count() > 0 ? round($completedPhases / $phases->count() * 100, 1) : 0.0,
            ],
            'canManage' => ! $request->user()->isDeveloper(),
        ]);
    }
}
