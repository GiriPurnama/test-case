<?php

namespace App\Http\Controllers;

use App\Models\SavedFindingView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SavedFindingViewController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'project_id' => ['nullable', 'integer'],
            'module' => ['nullable', 'string', 'max:150'],
            'assignee_id' => ['nullable', 'integer'],
        ]);

        SavedFindingView::updateOrCreate(
            ['user_id' => $request->user()->id, 'name' => $data['name']],
            [
                'filters' => array_filter([
                    'project_id' => $data['project_id'] ?? null,
                    'module' => $data['module'] ?? null,
                    'assignee_id' => $data['assignee_id'] ?? null,
                ], fn ($value) => $value !== null && $value !== ''),
            ],
        );

        return back()->with('status', 'View papan disimpan.');
    }

    public function destroy(Request $request, SavedFindingView $view): RedirectResponse
    {
        abort_unless($view->user_id === $request->user()->id, 403);

        $view->delete();

        return back()->with('status', 'View papan dihapus.');
    }
}
