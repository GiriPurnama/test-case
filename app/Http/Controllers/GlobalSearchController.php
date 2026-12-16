<?php

namespace App\Http\Controllers;

use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\UatFinding;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GlobalSearchController extends Controller
{
    public function __invoke(Request $request): View
    {
        $term = trim((string) $request->query('q', ''));
        $cases = collect();
        $findings = collect();
        $projects = collect();

        if (mb_strlen($term) >= 2) {
            $like = '%'.$term.'%';

            $projects = TestProject::query()
                ->visibleTo($request->user())
                ->where(function ($query) use ($like) {
                    $query->where('name', 'like', $like)
                        ->orWhere('application_name', 'like', $like)
                        ->orWhere('work_order', 'like', $like);
                })
                ->limit(10)
                ->get();

            $cases = TestCase::query()
                ->visibleTo($request->user())
                ->with('project')
                ->where(function ($query) use ($like) {
                    $query->where('test_id', 'like', $like)
                        ->orWhere('module', 'like', $like)
                        ->orWhere('feature_code', 'like', $like)
                        ->orWhere('function_name', 'like', $like)
                        ->orWhere('script_test', 'like', $like);
                })
                ->limit(20)
                ->get();

            $findings = UatFinding::query()
                ->visibleTo($request->user())
                ->with(['testCase', 'project'])
                ->where(function ($query) use ($like) {
                    $query->where('title', 'like', $like)
                        ->orWhere('description', 'like', $like);
                })
                ->latest()
                ->limit(20)
                ->get();
        }

        return view('search.index', [
            'term' => $term,
            'projects' => $projects,
            'cases' => $cases,
            'findings' => $findings,
        ]);
    }
}
