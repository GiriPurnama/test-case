<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AutomationSuite;
use App\Models\TestCaseAutomationBatch;
use App\Models\TestCaseAutomationRun;
use App\Models\TestCaseRecording;
use App\Services\TestCaseAutomationService;
use App\Support\AutomationRunnerKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoint internal untuk skrip Playwright (perekam & penjalan ulang).
 * Akses memakai token acak per rekaman/batch, bukan sesi login.
 */
class TestCaseAutomationApiController extends Controller
{
    public function __construct(private readonly TestCaseAutomationService $automation) {}

    public function appendStep(Request $request, string $token): JsonResponse
    {
        $recording = $this->findRecording($token);

        if (! $recording) {
            return response()->json(['message' => 'Rekaman tidak ditemukan.'], 404);
        }

        $step = $request->validate([
            'step.action' => ['required', 'string', 'max:30'],
            'step.selector' => ['nullable', 'string', 'max:1000'],
            'step.value' => ['nullable', 'string', 'max:5000'],
            'step.key' => ['nullable', 'string', 'max:30'],
            'step.text' => ['nullable', 'string', 'max:120'],
            'step.url' => ['nullable', 'string', 'max:2048'],
            'step.secret' => ['nullable', 'boolean'],
        ])['step'];

        // Isian pada kolom password selalu disimpan sebagai rahasia (terenkripsi).
        $isPasswordField = ($step['action'] ?? '') === 'fill'
            && preg_match('/type\s*=\s*\\\\?["\']?password/i', (string) ($step['selector'] ?? '')) === 1;

        $secret = filter_var($step['secret'] ?? false, FILTER_VALIDATE_BOOLEAN) || $isPasswordField;

        if ($secret) {
            $step['secret'] = true;
            if (isset($step['value']) && $step['value'] !== '') {
                $step['value'] = TestCaseRecording::encryptValue((string) $step['value']);
            }
        } else {
            unset($step['secret']);
        }

        // Terima langkah juga saat status sudah dihentikan dari halaman aplikasi,
        // agar isian terakhir dari jendela perekam yang sedang ditutup tidak hilang.
        if ($recording->status !== TestCaseRecording::STATUS_FAILED) {
            $steps = $recording->rawSteps();
            $steps[] = $step;
            $recording->update(['steps' => $steps, 'error' => null]);
        }

        return response()->json(['count' => count($recording->rawSteps())]);
    }

    public function assertion(Request $request, string $token): JsonResponse
    {
        $recording = $this->findRecording($token);

        if (! $recording) {
            return response()->json(['message' => 'Rekaman tidak ditemukan.'], 404);
        }

        $data = $request->validate([
            'expected_text' => ['nullable', 'string', 'max:255'],
            'expected_url' => ['nullable', 'string', 'max:500'],
            'expected_selector' => ['nullable', 'string', 'max:1000'],
        ]);

        $updates = [];
        foreach (['expected_text', 'expected_url', 'expected_selector'] as $field) {
            if (array_key_exists($field, $data)) {
                $value = $data[$field] === null ? null : trim((string) $data[$field]);
                $updates[$field] = $value === '' ? null : $value;
            }
        }

        if ($updates !== []) {
            $recording->update($updates);
        }

        // Tambahkan juga ke daftar pengecekan banyak.
        if (! empty($updates['expected_selector'])) {
            $checks = $recording->checksArray();
            $checks[] = [
                'id' => \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(10)),
                'type' => 'selector',
                'selector' => $updates['expected_selector'],
                'expected' => (string) ($updates['expected_text'] ?? ''),
            ];
            $recording->update(['checks' => $checks]);
        }

        return response()->json([
            'status' => 'ok',
            'expected_text' => $recording->expected_text,
            'expected_url' => $recording->expected_url,
            'expected_selector' => $recording->expected_selector,
        ]);
    }

    public function finish(Request $request, string $token): JsonResponse
    {
        $recording = $this->findRecording($token);

        if (! $recording) {
            return response()->json(['message' => 'Rekaman tidak ditemukan.'], 404);
        }

        $data = $request->validate([
            'status' => ['required', 'in:recorded,failed'],
            'error' => ['nullable', 'string', 'max:1000'],
        ]);

        $hasSteps = $recording->rawSteps() !== [];

        $recording->update([
            'status' => $data['status'] === 'recorded' && $hasSteps
                ? TestCaseRecording::STATUS_RECORDED
                : TestCaseRecording::STATUS_FAILED,
            'error' => $data['status'] === 'recorded'
                ? ($hasSteps ? null : 'Belum ada langkah yang terekam.')
                : ($data['error'] ?? 'Perekaman gagal.'),
            'recorded_at' => now(),
        ]);

        return response()->json(['status' => $recording->status]);
    }

    public function config(Request $request, string $token): JsonResponse
    {
        $recording = $this->findRecording($token);

        if (! $recording) {
            return response()->json(['message' => 'Rekaman tidak ditemukan.'], 404);
        }

        $testCase = $recording->testCase;
        $pendingRuns = $testCase
            ? $testCase->automationRuns()->where('status', TestCaseAutomationRun::STATUS_RUNNING)->orderBy('id')->get()
            : collect();

        $runId = $request->query('run_id');
        $targetRun = null;
        if ($runId !== null && $runId !== '') {
            $targetRun = $pendingRuns->firstWhere('id', (int) $runId);
            if ($targetRun) {
                $pendingRuns = collect([$targetRun]);
            }
        }

        $datasets = $recording->datasetsArray();
        $datasetIndex = null;
        if ($targetRun && $targetRun->dataset_index !== null) {
            $datasetIndex = (int) $targetRun->dataset_index;
        } elseif ($request->query('dataset') !== null && $request->query('dataset') !== '') {
            $datasetIndex = (int) $request->query('dataset');
        }

        $effectiveIndex = $datasetIndex !== null && isset($datasets[$datasetIndex]) ? $datasetIndex : null;
        $data = $recording->testDataForDataset($effectiveIndex);

        $runnerKey = (string) $request->header('X-Automation-Key', '');
        $authorized = $runnerKey !== '' && hash_equals(AutomationRunnerKey::forRecording($recording->token), $runnerKey);

        // Tanpa bukti runner dari server, nilai rahasia tidak pernah dikirim
        // dalam bentuk teks asli.
        if (! $authorized) {
            $data = collect($data)->map(function ($value, $key) {
                return is_string($key) && preg_match('/pass|secret|token|pin|sandi|key/i', $key) === 1 ? '' : $value;
            })->all();
        }

        $resolve = fn (?string $value): ?string => $recording->resolvePlaceholders($value, $data);

        $sourceSteps = $authorized ? $recording->stepList() : $recording->displaySteps();

        $steps = array_map(function (array $step) use ($resolve) {
            if (isset($step['value']) && is_string($step['value'])) {
                $step['value'] = $resolve($step['value']);
            }
            if (isset($step['selector']) && is_string($step['selector'])) {
                $step['selector'] = $resolve($step['selector']);
            }

            return $step;
        }, $sourceSteps);

        $checks = array_map(function (array $check) use ($resolve) {
            foreach (['selector', 'expected'] as $key) {
                if (isset($check[$key]) && is_string($check[$key])) {
                    $check[$key] = $resolve($check[$key]);
                }
            }

            return $check;
        }, $recording->checksArray());

        $startUrl = $resolve($recording->start_url);
        $baseUrl = $testCase ? $this->automation->environmentBaseUrl($testCase) : null;

        if ($baseUrl && $startUrl) {
            $parts = parse_url($startUrl);
            $path = $parts['path'] ?? '/';
            $query = isset($parts['query']) ? '?'.$parts['query'] : '';
            $startUrl = rtrim($baseUrl, '/').'/'.ltrim($path, '/').$query;
        }

        return response()->json([
            'status' => $recording->status,
            'base_url' => $baseUrl,
            'start_url' => $startUrl,
            'expected_text' => $resolve($recording->expected_text),
            'expected_url' => $resolve($recording->expected_url),
            'expected_selector' => $resolve($recording->expected_selector),
            'expected_value_selector' => $resolve($recording->expected_value_selector),
            'expected_value' => $resolve($recording->expected_value),
            'steps' => $steps,
            'checks' => $checks,
            'dataset_count' => count($datasets),
            'dataset_index' => $effectiveIndex,
            'dataset_label' => $effectiveIndex !== null ? ($datasets[$effectiveIndex]['name'] ?? null) : null,
            'retry_count' => $recording->effectiveRetryCount(),
            'accessibility_enabled' => (bool) $recording->accessibility_enabled,
            'visual_enabled' => (bool) $recording->visual_enabled,
            'video_enabled' => (bool) $recording->video_enabled,
            'self_healing' => (bool) $recording->self_healing,
            'security_enabled' => (bool) $recording->security_enabled,
            'performance_enabled' => (bool) $recording->performance_enabled,
            'step_duration_threshold_ms' => (int) ($recording->step_duration_threshold_ms ?? 2000),
            'run_duration_threshold_ms' => $recording->run_duration_threshold_ms ? (int) $recording->run_duration_threshold_ms : null,
            'network_mocks' => $recording->networkMocksArray(),
            'browser' => $targetRun?->browser ?: 'chromium',
            'viewport' => $targetRun?->viewport ?: 'desktop',
            'pending_runs' => $pendingRuns->map(fn (TestCaseAutomationRun $run) => [
                'run_id' => $run->id,
                'dataset_index' => $run->dataset_index,
                'dataset_label' => $run->dataset_label,
            ])->values()->all(),
        ]);
    }

    /**
     * Daftar rekaman yang harus dijalankan oleh skrip uji massal.
     */
    public function batchConfig(string $token): JsonResponse
    {
        if (strlen($token) < 20) {
            return response()->json(['message' => 'Batch tidak ditemukan.'], 404);
        }

        $batch = TestCaseAutomationBatch::query()->where('token', $token)->first();

        if (! $batch) {
            return response()->json(['message' => 'Batch tidak ditemukan.'], 404);
        }

        $recordings = $batch->runs()
            ->with('testCase.recording')
            ->orderBy('id')
            ->get()
            ->map(function ($run) {
                $recordingToken = $run->testCase?->recording?->token;

                return $recordingToken ? [
                    'token' => $recordingToken,
                    'run_id' => $run->id,
                    'dataset_index' => $run->dataset_index,
                    'dataset_label' => $run->dataset_label,
                    'browser' => $run->browser,
                    'viewport' => $run->viewport,
                ] : null;
            })
            ->filter()
            ->values()
            ->all();

        return response()->json([
            'status' => $batch->status,
            'concurrency' => max(1, (int) ($batch->concurrency ?: 1)),
            'suite_id' => $batch->suite_id,
            'trigger' => $batch->trigger,
            'changed_modules' => $batch->changed_modules,
            'total' => $batch->total,
            'recordings' => $recordings,
        ]);
    }

    public function result(Request $request, string $token): JsonResponse
    {
        $recording = $this->findRecording($token);

        if (! $recording) {
            return response()->json(['message' => 'Rekaman tidak ditemukan.'], 404);
        }

        $data = $request->validate([
            'status' => ['required', 'in:passed,failed'],
            'message' => ['nullable', 'string', 'max:2000'],
            'duration_ms' => ['nullable', 'integer', 'min:0'],
            'steps_total' => ['nullable', 'integer', 'min:0'],
            'run_id' => ['nullable', 'integer', 'min:1'],
            'attempts' => ['nullable', 'integer', 'min:1', 'max:10'],
            'accessibility' => ['nullable', 'string', 'max:200000'],
            'security' => ['nullable', 'string', 'max:200000'],
            'performance' => ['nullable', 'string', 'max:200000'],
            'healed_steps' => ['nullable', 'string', 'max:200000'],
            'log' => ['nullable', 'string', 'max:200000'],
            'screenshot' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:8192'],
            'video' => ['nullable', 'file', 'mimes:webm,mp4', 'max:40960'],
        ]);

        if (isset($data['log'])) {
            $decoded = json_decode($data['log'], true);
            $data['log'] = is_array($decoded) ? $decoded : null;
        }

        foreach (['accessibility', 'security', 'performance', 'healed_steps'] as $jsonField) {
            if (isset($data[$jsonField])) {
                $decoded = json_decode($data[$jsonField], true);
                $data[$jsonField] = is_array($decoded) ? $decoded : null;
            }
        }

        try {
            $this->automation->applyRunResult($recording, $data, $request->file('screenshot'), $request->file('video'));
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json(['message' => 'Hasil diterima.']);
    }

    /**
     * Pemicu uji otomatis massal dari pipeline CI.
     */
    public function ciRun(Request $request): JsonResponse
    {
        $data = $request->validate([
            'suite_id' => ['nullable', 'integer', 'exists:automation_suites,id'],
            'suite' => ['nullable', 'string', 'max:120'],
            'project_id' => ['nullable', 'integer', 'exists:test_projects,id'],
            'concurrency' => ['nullable', 'integer', 'min:1', 'max:10'],
            'ref' => ['nullable', 'string', 'max:255'],
            'changed_modules' => ['nullable', 'array', 'max:100'],
            'changed_modules.*' => ['string', 'max:150'],
        ]);

        $suiteId = $data['suite_id'] ?? null;

        if (! $suiteId && ! empty($data['suite'])) {
            $suite = AutomationSuite::query()
                ->where('name', $data['suite'])
                ->orWhere('kind', $data['suite'])
                ->orderBy('id')
                ->first();

            if (! $suite) {
                return response()->json(['message' => 'Suite pengujian tidak ditemukan.'], 422);
            }

            $suiteId = $suite->id;
        }

        try {
            $batch = $this->automation->startBatch(
                null,
                $data['project_id'] ?? null,
                null,
                $suiteId,
                $data['concurrency'] ?? null,
                'ci',
                $data['ref'] ?? null,
                $data['changed_modules'] ?? null
            );
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'running',
            'batch_id' => $batch->id,
            'total' => $batch->total,
            'token' => $batch->token,
            'suite_id' => $batch->suite_id,
            'concurrency' => $batch->concurrency,
            'changed_modules' => $batch->changed_modules,
        ], 202);
    }

    private function findRecording(string $token): ?TestCaseRecording
    {
        if (strlen($token) < 20) {
            return null;
        }

        return TestCaseRecording::query()->where('token', $token)->first();
    }
}
