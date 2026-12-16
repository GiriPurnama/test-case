<?php

namespace App\Http\Controllers;

use App\Models\AutomationStepTemplate;
use App\Models\TestCase;
use App\Models\TestCaseAutomationBatch;
use App\Models\TestCaseAutomationRun;
use App\Models\TestCaseAutomationSchedule;
use App\Models\TestCaseRecording;
use App\Models\TestCaseRecordingVersion;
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
        $recording = $testCase->recording;
        $runs = $testCase->automationRuns()->with('creator')->orderByDesc('id')->limit(20)->get();

        $checkResults = [];
        $latestRun = $runs->first();
        if ($latestRun && is_array($latestRun->log)) {
            foreach ($latestRun->log as $entry) {
                if (is_array($entry) && ! empty($entry['check_id'])) {
                    $checkResults[(string) $entry['check_id']] = $entry;
                }
            }
        }

        return view('test-cases.automation', [
            'testCase' => $testCase,
            'recording' => $recording,
            'runs' => $runs,
            'versions' => $recording ? $recording->versions()->with('creator')->limit(30)->get() : collect(),
            'templates' => AutomationStepTemplate::query()->orderByDesc('id')->limit(30)->get(),
            'checkResults' => $checkResults,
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

    public function stop(TestCase $testCase): RedirectResponse
    {
        try {
            $recording = $this->automation->stopRecording($testCase);
        } catch (RuntimeException $e) {
            return redirect()
                ->route('test-cases.automation.show', $testCase)
                ->with('error', $e->getMessage());
        }

        if ($recording->status === TestCaseRecording::STATUS_FAILED) {
            return redirect()
                ->route('test-cases.automation.show', $testCase)
                ->with('error', $recording->error ?: 'Perekaman dihentikan.');
        }

        return redirect()
            ->route('test-cases.automation.show', $testCase)
            ->with('status', 'Perekaman dihentikan. Langkah sudah tersimpan dan dapat diedit.');
    }

    public function cancel(TestCase $testCase): RedirectResponse
    {
        try {
            $this->automation->cancelRecording($testCase);
        } catch (RuntimeException $e) {
            return redirect()
                ->route('test-cases.automation.show', $testCase)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('test-cases.automation.show', $testCase)
            ->with('status', 'Perekaman dibatalkan. Langkah tidak disimpan.');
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

    public function updateAssertions(Request $request, TestCase $testCase): RedirectResponse
    {
        $data = $request->validate([
            'expected_text' => ['nullable', 'string', 'max:255'],
            'expected_url' => ['nullable', 'string', 'max:500'],
            'expected_selector' => ['nullable', 'string', 'max:1000'],
            'expected_value_selector' => ['nullable', 'string', 'max:1000'],
            'expected_value' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->automation->updateAssertions($testCase, $data, $request->user());
        } catch (RuntimeException $e) {
            return redirect()
                ->route('test-cases.automation.show', $testCase)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('test-cases.automation.show', $testCase)
            ->with('status', 'Pengecekan hasil disimpan.');
    }

    public function updateChecks(Request $request, TestCase $testCase): RedirectResponse
    {
        $data = $request->validate([
            'checks' => ['nullable', 'array'],
            'checks.*.id' => ['nullable', 'string', 'max:40'],
            'checks.*.type' => ['nullable', 'string', 'in:text,url,selector,value'],
            'checks.*.selector' => ['nullable', 'string', 'max:1000'],
            'checks.*.expected' => ['nullable', 'string', 'max:500'],
            'checks.*._delete' => ['nullable'],
        ]);

        try {
            $this->automation->updateChecks($testCase, $data['checks'] ?? [], $request->user());
        } catch (RuntimeException $e) {
            return redirect()
                ->route('test-cases.automation.show', $testCase)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('test-cases.automation.show', $testCase)
            ->with('status', 'Daftar pengecekan disimpan.');
    }

    public function updateTestData(Request $request, TestCase $testCase): RedirectResponse
    {
        $data = $request->validate([
            'test_data' => ['nullable', 'string', 'max:20000'],
        ]);

        try {
            $this->automation->updateTestData($testCase, (string) ($data['test_data'] ?? ''), $request->user());
        } catch (RuntimeException $e) {
            return redirect()
                ->route('test-cases.automation.show', $testCase)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('test-cases.automation.show', $testCase)
            ->with('status', 'Data uji disimpan.');
    }

    public function restoreVersion(Request $request, TestCase $testCase, TestCaseRecordingVersion $version): RedirectResponse
    {
        try {
            $this->automation->restoreVersion($testCase, $version, $request->user());
        } catch (RuntimeException $e) {
            return redirect()
                ->route('test-cases.automation.show', $testCase)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('test-cases.automation.show', $testCase)
            ->with('status', 'Rekaman dikembalikan ke versi sebelumnya.');
    }

    public function storeTemplate(Request $request, TestCase $testCase): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ], [
            'name.required' => 'Nama template wajib diisi.',
        ]);

        try {
            $this->automation->saveTemplate($testCase, $data['name'], $request->user());
        } catch (RuntimeException $e) {
            return redirect()
                ->route('test-cases.automation.show', $testCase)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('test-cases.automation.show', $testCase)
            ->with('status', 'Template langkah disimpan.');
    }

    public function applyTemplate(Request $request, TestCase $testCase): RedirectResponse
    {
        $data = $request->validate([
            'template_id' => ['required', 'integer', 'exists:automation_step_templates,id'],
        ], [
            'template_id.required' => 'Pilih template terlebih dahulu.',
        ]);

        try {
            $template = AutomationStepTemplate::query()->findOrFail($data['template_id']);
            $this->automation->applyTemplate($testCase, $template, $request->user());
        } catch (RuntimeException $e) {
            return redirect()
                ->route('test-cases.automation.show', $testCase)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('test-cases.automation.show', $testCase)
            ->with('status', 'Template langkah diterapkan.');
    }

    public function destroyTemplate(AutomationStepTemplate $template): RedirectResponse
    {
        $template->delete();

        return back()->with('status', 'Template langkah dihapus.');
    }

    public function storeStep(Request $request, TestCase $testCase): RedirectResponse
    {
        $data = $request->validate([
            'duration' => ['required', 'integer', 'min:100', 'max:60000'],
        ], [
            'duration.required' => 'Lama tunggu (milidetik) wajib diisi.',
            'duration.min' => 'Lama tunggu minimal 100 milidetik.',
            'duration.max' => 'Lama tunggu maksimal 60000 milidetik (60 detik).',
        ]);

        try {
            $this->automation->addWaitStep($testCase, (int) $data['duration'], $request->user());
        } catch (RuntimeException $e) {
            return redirect()
                ->route('test-cases.automation.show', $testCase)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('test-cases.automation.show', $testCase)
            ->with('status', 'Langkah tunggu ditambahkan.');
    }

    public function updateStep(Request $request, TestCase $testCase, int $index): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['nullable', 'string', 'in:click,fill,select,check,uncheck,press,wait'],
            'selector' => ['nullable', 'string', 'max:1000'],
            'value' => ['nullable', 'string', 'max:5000'],
            'key' => ['nullable', 'string', 'max:30'],
        ]);

        try {
            $this->automation->updateStep($testCase, $index, $data, $request->user());
        } catch (RuntimeException $e) {
            return redirect()
                ->route('test-cases.automation.show', $testCase)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('test-cases.automation.show', $testCase)
            ->with('status', 'Langkah '.(string) ($index + 1).' diperbarui.');
    }

    public function moveStep(Request $request, TestCase $testCase, int $index): RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required', 'in:up,down'],
        ]);

        try {
            $this->automation->moveStep($testCase, $index, $data['direction'], $request->user());
        } catch (RuntimeException $e) {
            return redirect()
                ->route('test-cases.automation.show', $testCase)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('test-cases.automation.show', $testCase)
            ->with('status', 'Urutan langkah diperbarui.');
    }

    public function checkSelector(Request $request, TestCase $testCase): JsonResponse
    {
        $data = $request->validate([
            'selector' => ['required', 'string', 'max:1000'],
            'index' => ['nullable', 'integer', 'min:0'],
        ]);

        try {
            $result = $this->automation->checkSelector(
                $testCase,
                (int) ($data['index'] ?? 0),
                $data['selector']
            );
        } catch (RuntimeException $e) {
            return response()->json(['count' => 0, 'visible' => 0, 'error' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }

    public function destroyStep(Request $request, TestCase $testCase, int $index): RedirectResponse
    {
        try {
            $this->automation->deleteStep($testCase, $index, $request->user());
        } catch (RuntimeException $e) {
            return redirect()
                ->route('test-cases.automation.show', $testCase)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('test-cases.automation.show', $testCase)
            ->with('status', 'Langkah dihapus.');
    }

    public function status(TestCase $testCase): JsonResponse
    {
        $recording = $testCase->recording()->first();
        $run = $testCase->automationRuns()->orderByDesc('id')->first();

        $steps = $recording ? $recording->displaySteps() : [];

        return response()->json([
            'recording' => $recording ? [
                'status' => $recording->status,
                'error' => $recording->error,
                'steps' => $steps,
                'step_count' => count($steps),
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

    public function batchIndex(): View
    {
        $recordings = TestCaseRecording::query()
            ->where('status', TestCaseRecording::STATUS_RECORDED)
            ->with('testCase')
            ->orderByDesc('recorded_at')
            ->get()
            ->filter(fn (TestCaseRecording $recording) => $recording->testCase !== null && $recording->isRecorded())
            ->values();

        $batches = TestCaseAutomationBatch::query()
            ->with('creator')
            ->withCount([
                'runs as passed_count' => fn ($query) => $query->where('status', TestCaseAutomationRun::STATUS_PASSED),
                'runs as failed_count' => fn ($query) => $query->where('status', TestCaseAutomationRun::STATUS_FAILED),
                'runs as running_count' => fn ($query) => $query->where('status', TestCaseAutomationRun::STATUS_RUNNING),
            ])
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $latest = TestCaseAutomationBatch::query()
            ->with(['runs.testCase'])
            ->orderByDesc('id')
            ->first();

        $schedules = \App\Models\TestCaseAutomationSchedule::query()
            ->with('creator')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        return view('test-cases.automation-batch', [
            'recordings' => $recordings,
            'batches' => $batches,
            'latest' => $latest,
            'activeBatch' => $batches->firstWhere('status', TestCaseAutomationBatch::STATUS_RUNNING),
            'schedules' => $schedules,
        ]);
    }

    public function storeSchedule(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'interval_minutes' => ['required', 'integer', 'min:5', 'max:10080'],
        ], [
            'interval_minutes.required' => 'Interval wajib diisi.',
            'interval_minutes.min' => 'Interval minimal 5 menit.',
            'interval_minutes.max' => 'Interval maksimal 10080 menit (7 hari).',
        ]);

        $this->automation->createSchedule((int) $data['interval_minutes'], $request->user());

        return redirect()
            ->route('automation.batch.index')
            ->with('status', 'Jadwal uji massal otomatis ditambahkan.');
    }

    public function toggleSchedule(TestCaseAutomationSchedule $schedule): RedirectResponse
    {
        $updated = $this->automation->toggleSchedule($schedule);

        return redirect()
            ->route('automation.batch.index')
            ->with('status', $updated->enabled ? 'Jadwal diaktifkan.' : 'Jadwal dinonaktifkan.');
    }

    public function destroySchedule(TestCaseAutomationSchedule $schedule): RedirectResponse
    {
        $schedule->delete();

        return redirect()
            ->route('automation.batch.index')
            ->with('status', 'Jadwal dihapus.');
    }

    public function batchRun(Request $request): RedirectResponse
    {
        try {
            $batch = $this->automation->startBatch($request->user());
        } catch (RuntimeException $e) {
            return redirect()
                ->route('automation.batch.index')
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('automation.batch.index')
            ->with('status', 'Uji otomatis massal dijalankan untuk '.$batch->total.' test case.');
    }

    public function batchStatus(): JsonResponse
    {
        $batch = TestCaseAutomationBatch::query()
            ->withCount([
                'runs as passed_count' => fn ($query) => $query->where('status', TestCaseAutomationRun::STATUS_PASSED),
                'runs as failed_count' => fn ($query) => $query->where('status', TestCaseAutomationRun::STATUS_FAILED),
                'runs as running_count' => fn ($query) => $query->where('status', TestCaseAutomationRun::STATUS_RUNNING),
            ])
            ->orderByDesc('id')
            ->first();

        return response()->json([
            'batch' => $batch ? [
                'id' => $batch->id,
                'status' => $batch->status,
                'total' => $batch->total,
                'passed' => $batch->passed_count,
                'failed' => $batch->failed_count,
                'running' => $batch->running_count,
            ] : null,
        ]);
    }
}
