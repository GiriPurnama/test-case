<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TestCaseRecording;
use App\Services\TestCaseAutomationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoint internal untuk skrip Playwright (perekam & penjalan ulang).
 * Akses memakai token acak per rekaman, bukan sesi login.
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
        ])['step'];

        if ($recording->isRecording()) {
            $steps = $recording->stepList();
            $steps[] = $step;
            $recording->update(['steps' => $steps, 'error' => null]);
        }

        return response()->json(['count' => count($recording->stepList())]);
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

        $hasSteps = $recording->stepList() !== [];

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

        return response()->json([
            'start_url' => $recording->start_url,
            'expected_text' => $recording->expected_text,
            'steps' => $recording->stepList(),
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

        $this->automation->applyRunResult($recording, $data, $request->file('screenshot'));

        return response()->json(['message' => 'Hasil diterima.']);
    }

    private function findRecording(string $token): ?TestCaseRecording
    {
        if (strlen($token) < 20) {
            return null;
        }

        return TestCaseRecording::query()->where('token', $token)->first();
    }
}
