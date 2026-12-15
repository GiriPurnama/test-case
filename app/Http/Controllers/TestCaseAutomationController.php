<?php

namespace App\Http\Controllers;

use App\Models\TestCase;
use App\Models\TestCaseRecording;
use App\Services\TestCaseAutomationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class TestCaseAutomationController extends Controller
{
    public function __construct(private readonly TestCaseAutomationService $automation) {}

    public function show(TestCase $testCase): View
    {
        $testCase->load('project');

        return view('test-cases.automation', [
            'testCase' => $testCase,
            'recording' => $testCase->recording,
            'runs' => $testCase->automationRuns()->with('creator')->limit(20)->get(),
        ]);
    }

    public function record(Request $request, TestCase $testCase): RedirectResponse
    {
        $data = $request->validate([
            'start_url' => ['required', 'url', 'max:2048'],
            'expected_text' => ['nullable', 'string', 'max:255'],
        ], [
            'start_url.required' => 'URL aplikasi yang diuji wajib diisi.',
            'start_url.url' => 'URL aplikasi harus diawali http:// atau https://.',
        ]);

        $recording = $this->automation->startRecording($testCase, $data['start_url'], $data['expected_text'] ?? null, $request->user());

        if ($recording->status === TestCaseRecording::STATUS_FAILED) {
            return redirect()
                ->route('test-cases.automation.show', $testCase)
                ->with('error', $recording->error);
        }

        return redirect()
            ->route('test-cases.automation.show', $testCase)
            ->with('status', 'Jendela perekam dibuka. Lakukan pengujian manual di jendela itu, lalu klik Selesai Rekam.');
    }

    public function reset(TestCase $testCase): RedirectResponse
    {
        $testCase->recording()->delete();

        return redirect()
            ->route('test-cases.automation.show', $testCase)
            ->with('status', 'Rekaman dihapus.');
    }

    public function run(Request $request, TestCase $testCase): RedirectResponse
    {
        try {
            $this->automation->startRun($testCase, $request->user());
        } catch (RuntimeException $e) {
            return redirect()
                ->route('test-cases.automation.show', $testCase)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('test-cases.automation.show', $testCase)
            ->with('status', 'Uji otomatis dijalankan. Status akan diperbarui otomatis.');
    }

    public function status(TestCase $testCase): JsonResponse
    {
        $recording = $testCase->recording()->first();
        $run = $testCase->automationRuns()->orderByDesc('id')->first();

        return response()->json([
            'recording' => $recording ? [
                'status' => $recording->status,
                'error' => $recording->error,
                'steps' => $recording->stepList(),
                'step_count' => count($recording->stepList()),
                'recorded_at' => $recording->recorded_at?->toDateTimeString(),
            ] : null,
            'latest_run' => $run ? [
                'id' => $run->id,
                'status' => $run->status,
                'message' => $run->message,
                'duration_ms' => $run->duration_ms,
            ] : null,
        ]);
    }
}
