<?php

namespace App\Http\Controllers;

use App\Models\SavedFilter;
use App\Support\TestCaseFilters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SavedFilterController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'shared' => ['nullable', 'boolean'],
        ]);

        $filters = TestCaseFilters::fromRequest($request);
        $payload = array_filter($filters, fn ($value) => $value !== null && $value !== '');

        SavedFilter::updateOrCreate(
            ['user_id' => $request->user()->id, 'name' => $data['name']],
            ['payload' => $payload, 'is_shared' => $request->boolean('shared')]
        );

        return back()->with('status', 'Filter tersimpan "'.$data['name'].'" berhasil disimpan.');
    }

    public function destroy(Request $request, SavedFilter $savedFilter): RedirectResponse
    {
        abort_unless($savedFilter->user_id === $request->user()->id, 403);

        $savedFilter->delete();

        return back()->with('status', 'Filter tersimpan berhasil dihapus.');
    }
}
