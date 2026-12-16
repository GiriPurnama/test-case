<?php

namespace App\Http\Controllers;

use App\Models\ChangeLog;
use App\Models\ModuleApproval;
use App\Models\ProjectPhase;
use App\Models\Release;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\UatFinding;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProjectActivityController extends Controller
{
    public function index(Request $request, TestProject $project): View
    {
        $user = $request->user();
        abort_if(! $project->isVisibleTo($user), 403);
        abort_if(! $user->isAdmin() && $user->projectRole($project->id) !== 'admin', 403);

        $ids = [
            TestCase::class => TestCase::withTrashed()->where('test_project_id', $project->id)->pluck('id')->all(),
            UatFinding::class => UatFinding::withTrashed()
                ->where(function ($query) use ($project) {
                    $query->where('test_project_id', $project->id)
                        ->orWhereHas('testCase', fn ($case) => $case->where('test_project_id', $project->id));
                })
                ->pluck('id')
                ->all(),
            Requirement::class => Requirement::where('test_project_id', $project->id)->pluck('id')->all(),
            ProjectPhase::class => ProjectPhase::where('test_project_id', $project->id)->pluck('id')->all(),
            ModuleApproval::class => ModuleApproval::where('test_project_id', $project->id)->pluck('id')->all(),
            Release::class => Release::where('test_project_id', $project->id)->pluck('id')->all(),
        ];

        $logs = ChangeLog::query()
            ->with(['user', 'auditable'])
            ->where(function ($query) use ($ids) {
                foreach ($ids as $type => $typeIds) {
                    if ($typeIds === []) {
                        continue;
                    }
                    $query->orWhere(function ($inner) use ($type, $typeIds) {
                        $inner->where('auditable_type', $type)->whereIn('auditable_id', $typeIds);
                    });
                }
            })
            ->latest('id')
            ->paginate(30);

        return view('activities.index', [
            'project' => $project,
            'logs' => $logs,
        ]);
    }
}
