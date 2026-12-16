<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TestCaseAutomationBatch;
use App\Models\TestCaseRecording;
use App\Services\TestCaseAutomationService;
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

    public function config(string $token): JsonResponse
    {
        $recording = $this->findRecording($token);

        if (! $recording) {
            return response()->json(['message' => 'Rekaman tidak ditemukan.'], 404);
        }

        $steps = array_map(function (array $step) use ($recording) {
            if (isset($step['value']) && is_string($step['value'])) {
                $step['value'] = $recording->resolvePlaceholders($step['value']);
            }
            if (isset($step['selector']) && is_string($step['selector'])) {
                $step['selector'] = $recording->resolvePlaceholders($step['selector']);
            }

            return $step;
        }, $recording->stepList());

        $checks = array_map(function (array $check) use ($recording) {
            foreach (['selector', 'expected'] as $key) {
                if (isset($check[$key]) && is_string($check[$key])) {
                    $check[$key] = $recording->resolvePlaceholders($check[$key]);
                }
            }

            return $check;
        }, $recording->checksArray());

        $startUrl = $recording->resolvePlaceholders($recording->start_url);
        $baseUrl = $recording->testCase ? $this->automation->environmentBaseUrl($recording->testCase) : null;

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
            'expected_text' => $recording->resolvePlaceholders($recording->expected_text),
            'expected_url' => $recording->resolvePlaceholders($recording->expected_url),
            'expected_selector' => $recording->resolvePlaceholders($recording->expected_selector),
            'expected_value_selector' => $recording->resolvePlaceholders($recording->expected_value_selector),
            'expected_value' => $recording->resolvePlaceholders($recording->expected_value),
            'steps' => $steps,
            'checks' => $checks,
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
            ->get()
            ->map(fn ($run) => $run->testCase?->recording?->token)
            ->filter()
            ->values()
            ->map(fn (string $recordingToken) => ['token' => $recordingToken]);

        return response()->json([
            'status' => $batch->status,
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
            'log' => ['nullable', 'string', 'max:200000'],
            'screenshot' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:8192'],
        ]);

        if (isset($data['log'])) {
            $decoded = json_decode($data['log'], true);
            $data['log'] = is_array($decoded) ? $decoded : null;
        }

        try {
            $this->automation->applyRunResult($recording, $data, $request->file('screenshot'));
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json(['message' => 'Hasil diterima.']);
    }

    /**
     * Pemicu uji otomatis massal dari pipeline CI.
     */
    public function ciRun(): JsonResponse
    {
        try {
            $batch = $this->automation->startBatch(null);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'running',
            'batch_id' => $batch->id,
            'total' => $batch->total,
            'token' => $batch->token,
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
