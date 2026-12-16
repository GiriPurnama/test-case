<?php

namespace App\Http\Controllers;

use App\Models\Requirement;
use App\Models\TestCase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TestCaseRequirementController extends Controller
{
    /**
     * Hubungkan test case ke sebuah requirement.
     */
    public function store(Request $request, TestCase $testCase): RedirectResponse
    {
        $this->authorize('update', $testCase);

        $data = $request->validate([
            'requirement_id' => ['required', 'integer', 'exists:requirements,id'],
        ]);

        $testCase->requirements()->syncWithoutDetaching([(int) $data['requirement_id']]);

        return back()->with('status', 'Requirement berhasil ditautkan.');
    }

    /**
     * Lepaskan tautan test case ke requirement.
     */
    public function destroy(TestCase $testCase, Requirement $requirement): RedirectResponse
    {
        $this->authorize('update', $testCase);

        $testCase->requirements()->detach($requirement->id);

        return back()->with('status', 'Tautan requirement berhasil dilepas.');
    }

    /**
     * Simpan daftar requirement yang terhubung (dipakai dari form inline).
     */
    public function sync(Request $request, TestCase $testCase): RedirectResponse
    {
        $this->authorize('update', $testCase);

        $data = $request->validate([
            'requirement_ids' => ['sometimes', 'array'],
            'requirement_ids.*' => ['integer', 'exists:requirements,id'],
        ]);

        if (! array_key_exists('requirement_ids', $data)) {
            return back();
        }

        $testCase->requirements()->sync($data['requirement_ids']);

        return back()->with('status', 'Daftar requirement berhasil diperbarui.');
    }
}
