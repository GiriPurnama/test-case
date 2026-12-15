<?php

namespace App\Http\Controllers;

use App\Models\TestCase;
use App\Services\TestCaseVersionRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TestCaseVersionController extends Controller
{
    public function index(TestCase $testCase): View
    {
        $this->authorize('view', $testCase);

        return view('test-cases.versions', [
            'testCase' => $testCase,
            'versions' => $testCase->versions()->with('creator')->get(),
        ]);
    }

    /**
     * Simpan snapshot versi saat ini secara manual.
     */
    public function store(Request $request, TestCase $testCase): RedirectResponse
    {
        $this->authorize('update', $testCase);

        $record = app(TestCaseVersionRecorder::class)->forceVersion($testCase, $request->user());

        return back()->with('status', 'Versi test case '.$record->version.' berhasil disimpan.');
    }
}
