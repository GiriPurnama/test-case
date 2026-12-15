<?php

namespace App\Http\Controllers;

use App\Models\ProjectPhase;
use App\Models\TestProject;
use App\Models\UatFinding;
use App\Support\GanttTimeline;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class ProjectGanttController extends Controller
{
    public function __invoke(Request $request, TestProject $project): View
    {
        abort_if(! $project->isVisibleTo($request->user()), 403);

        [$phases, $findings, $timeline] = $this->data($request, $project);

        $phaseRows = $this->phaseRows($phases, $timeline);

        return view('projects.gantt', [
            'project' => $project,
            'phaseRows' => $phaseRows,
            'issueRows' => $this->issueRows($findings, $timeline),
            'timeline' => $timeline,
            'stats' => $this->stats($phaseRows, $findings),
            'canManage' => $this->canManage($request, $project),
            'users' => \App\Models\User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'phaseOptions' => $phases->sortBy('name')->values(),
            'todayPercent' => $timeline->todayPercent(),
            'zoom' => in_array($request->query('zoom'), ['normal', 'compact'], true) ? $request->query('zoom') : 'normal',
        ]);
    }

    /**
     * Unduh Gantt chart proyek dalam format PDF.
     */
    public function exportPdf(Request $request, TestProject $project)
    {
        abort_if(! $project->isVisibleTo($request->user()), 403);

        [$phases, $findings, $timeline] = $this->data($request, $project);

        $phaseRows = $this->phaseRows($phases, $timeline);

        $pdf = Pdf::loadView('projects.gantt-pdf', [
            'project' => $project,
            'phaseRows' => $phaseRows,
            'issueRows' => $this->issueRows($findings, $timeline),
            'timeline' => $timeline,
            'stats' => $this->stats($phaseRows, $findings),
            'generatedAt' => Carbon::now(),
        ])->setPaper('a4', 'landscape');

        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $dompdf->getCanvas()->page_text(
            760,
            540,
            'Halaman {PAGE_NUM} dari {PAGE_COUNT}',
            $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal'),
            7,
            [0.58, 0.64, 0.72],
        );

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            'gantt-'.str($project->name)->slug().'-'.Carbon::now()->format('Y-m-d').'.pdf',
            ['Content-Type' => 'application/pdf'],
        );
    }

    /**
     * Data timeline proyek: fase, temuan, dan rentang waktu.
     *
     * @return array{0: Collection<int, ProjectPhase>, 1: Collection<int, UatFinding>, 2: GanttTimeline}
     */
    private function data(Request $request, TestProject $project): array
    {
        $phases = $project->phases()->with(['owner:id,name', 'dependsOn:id,name'])->get();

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

        return [$phases, $findings, GanttTimeline::build($phases, $findings)];
    }

    /**
     * Baris Gantt untuk setiap fase, lengkap dengan baseline dan jalur kritis.
     *
     * @param  Collection<int, ProjectPhase>  $phases
     * @return Collection<int, array<string, mixed>>
     */
    private function phaseRows($phases, GanttTimeline $timeline)
    {
        $sorted = $phases->sortBy(fn (ProjectPhase $phase) => $phase->start_date->timestamp)->values();

        return $sorted->map(function (ProjectPhase $phase, int $index) use ($sorted, $timeline) {
            $span = $timeline->span($phase->start_date, $phase->end_date);
            $next = $sorted->get($index + 1);

            // Jarak (float) menuju fase berikutnya: 0 berarti tidak ada cadangan waktu.
            $float = $next
                ? (int) $phase->end_date->diffInDays($next->start_date)
                : null;

            $baseline = null;

            if ($phase->hasBaseline()) {
                $baselineSpan = $timeline->span($phase->baseline_start_date, $phase->baseline_end_date);

                $baseline = [
                    'left' => $baselineSpan['left'],
                    'width' => $baselineSpan['width'],
                    'label' => $phase->baseline_start_date->format('d/m').' - '.$phase->baseline_end_date->format('d/m/Y'),
                ];
            }

            return [
                'phase' => $phase,
                'left' => $span['left'],
                'width' => $span['width'],
                'label' => $phase->start_date->format('d/m').' - '.$phase->end_date->format('d/m/Y'),
                'baseline' => $baseline,
                'float' => $float,
                'critical' => $float !== null && $float <= 0,
                'slipped' => $phase->isSlipped(),
                'owner' => $phase->owner?->name,
                'depends_on' => $phase->dependsOn?->name,
                'actual' => $phase->actual_start_date && $phase->actual_end_date
                    ? $phase->actual_start_date->format('d/m').' - '.$phase->actual_end_date->format('d/m/Y')
                    : null,
                'variance' => $phase->mandayVariance(),
            ];
        });
    }

    /**
     * Baris Gantt untuk setiap temuan.
     *
     * @param  Collection<int, UatFinding>  $findings
     * @return Collection<int, array<string, mixed>>
     */
    private function issueRows($findings, GanttTimeline $timeline)
    {
        return $findings->map(function (UatFinding $finding) use ($timeline) {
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
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $phaseRows
     * @param  Collection<int, UatFinding>  $findings
     * @return array<string, mixed>
     */
    private function stats($phaseRows, $findings): array
    {
        $phases = $phaseRows->pluck('phase');
        $completedPhases = $phases->where('status', 'selesai')->count();

        return [
            'phases' => $phases->count(),
            'completed_phases' => $completedPhases,
            'phase_mandays' => (float) $phases->sum('mandays'),
            'issue_mandays' => (float) $findings->sum('estimated_mandays'),
            'issues' => $findings->count(),
            'open_issues' => $findings->filter(fn (UatFinding $finding) => $finding->isOpen())->count(),
            'ready_issues' => $findings->filter(fn (UatFinding $finding) => $finding->isReadyForTest())->count(),
            'critical_phases' => $phaseRows->where('critical', true)->count(),
            'progress' => $phases->count() > 0 ? round($completedPhases / $phases->count() * 100, 1) : 0.0,
        ];
    }

    /**
     * Apakah pengguna boleh mengelola timeline proyek.
     */
    private function canManage(Request $request, TestProject $project): bool
    {
        $user = $request->user();

        if ($user->isDeveloper()) {
            return false;
        }

        if ($user->isAdmin() || $project->isMember($user)) {
            return true;
        }

        return ! $project->members()->exists();
    }
}
