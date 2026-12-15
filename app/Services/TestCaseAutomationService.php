<?php

namespace App\Services;

use App\Models\TestCase;
use App\Models\TestCaseAudit;
use App\Models\TestCaseAutomationRun;
use App\Models\TestCaseEvidence;
use App\Models\TestCaseRecording;
use App\Models\User;
use App\Support\TestCaseAuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class TestCaseAutomationService
{
    /**
     * Mulai sesi rekam: buka browser Playwright dan simpan langkah ke rekaman.
     */
    public function startRecording(TestCase $testCase, string $startUrl, ?string $expectedText, ?User $user): TestCaseRecording
    {
        $recording = $testCase->recording()->firstOrNew();

        $recording->fill([
            'token' => Str::random(48),
            'start_url' => $startUrl,
            'expected_text' => $expectedText ?: null,
            'steps' => [],
            'status' => TestCaseRecording::STATUS_RECORDING,
            'error' => null,
            'recorded_by' => $user?->id,
            'recorded_at' => null,
        ]);
        $recording->test_case_id = $testCase->id;
        $recording->save();

        try {
            $this->launch([
                $this->nodeBinary(),
                base_path('scripts/automation/record.mjs'),
                '--token='.$recording->token,
                '--url='.$startUrl,
                '--api='.rtrim(url('/'), '/'),
            ]);
        } catch (\Throwable $e) {
            $recording->update([
                'status' => TestCaseRecording::STATUS_FAILED,
                'error' => 'Tidak dapat membuka browser perekam: '.$e->getMessage(),
            ]);
        }

        return $recording->fresh();
    }

    /**
     * Jalankan ulang langkah rekaman secara otomatis.
     */
    public function startRun(TestCase $testCase, ?User $user): TestCaseAutomationRun
    {
        $recording = $testCase->recording;

        if (! $recording || ! $recording->isRecorded()) {
            throw new RuntimeException('Belum ada rekaman langkah untuk test case ini.');
        }

        if ($testCase->automationRuns()->where('status', TestCaseAutomationRun::STATUS_RUNNING)->exists()) {
            throw new RuntimeException('Uji otomatis masih berjalan. Tunggu sampai selesai.');
        }

        $run = $testCase->automationRuns()->create([
            'status' => TestCaseAutomationRun::STATUS_RUNNING,
            'message' => 'Sedang menjalankan langkah rekaman...',
            'steps_total' => count($recording->stepList()),
            'created_by' => $user?->id,
        ]);

        try {
            $this->launch([
                $this->nodeBinary(),
                base_path('scripts/automation/run.mjs'),
                '--token='.$recording->token,
                '--api='.rtrim(url('/'), '/'),
            ]);
        } catch (\Throwable $e) {
            $run->update([
                'status' => TestCaseAutomationRun::STATUS_FAILED,
                'message' => 'Tidak dapat menjalankan browser otomatis: '.$e->getMessage(),
            ]);
        }

        return $run->fresh();
    }

    /**
     * Terima hasil uji otomatis dari skrip Node: perbarui run, evidence, dan hasil test case.
     *
     * @param  array<string, mixed>  $data
     */
    public function applyRunResult(TestCaseRecording $recording, array $data, ?UploadedFile $screenshot = null): TestCaseAutomationRun
    {
        $testCase = $recording->testCase;
        $passed = ($data['status'] ?? 'failed') === TestCaseAutomationRun::STATUS_PASSED;

        $run = $testCase->automationRuns()
            ->where('status', TestCaseAutomationRun::STATUS_RUNNING)
            ->orderByDesc('id')
            ->first();

        $attributes = [
            'status' => $passed ? TestCaseAutomationRun::STATUS_PASSED : TestCaseAutomationRun::STATUS_FAILED,
            'message' => Str::limit(trim((string) ($data['message'] ?? '')), 900) ?: ($passed ? 'Semua langkah berhasil dijalankan.' : 'Uji otomatis gagal.'),
            'duration_ms' => isset($data['duration_ms']) ? max(0, (int) $data['duration_ms']) : null,
            'log' => is_array($data['log'] ?? null) ? $data['log'] : null,
            'steps_total' => (int) ($data['steps_total'] ?? count($recording->stepList())),
        ];

        if ($run) {
            $run->update($attributes);
        } else {
            $attributes['created_by'] = $recording->recorded_by;
            $run = $testCase->automationRuns()->create($attributes);
        }

        if ($screenshot) {
            $name = Str::slug($testCase->test_id ?: 'test-case-'.$testCase->id, '-').'-otomatis-'.date('Ymd-His').'.png';
            $path = $screenshot->store('evidence/'.$testCase->id, 'local');
            $nextOrder = (int) $testCase->evidences()->max('guide_order');

            TestCaseEvidence::create([
                'test_case_id' => $testCase->id,
                'path' => $path,
                'original_name' => $name,
                'mime_type' => 'image/png',
                'size' => $screenshot->getSize(),
                'guide_order' => $nextOrder + 1,
                'uploaded_by' => $run->created_by ?? $recording->recorded_by,
            ]);
        }

        $this->syncTestCaseResult($testCase, $passed, $run->message);

        return $run->fresh();
    }

    private function syncTestCaseResult(TestCase $testCase, bool $passed, string $message): void
    {
        $result = $passed ? TestCase::RESULT_PASSED : TestCase::RESULT_FAILED;
        $actual = $passed
            ? 'Uji otomatis berhasil: '.$message
            : 'Uji otomatis gagal: '.$message;

        $updates = [
            'result' => $result,
            'actual_result' => Str::limit($actual, 1000),
            'test_date' => now()->toDateString(),
        ];

        $changes = TestCaseAuditLogger::diff($testCase, $updates);
        $testCase->update($updates + ['updated_by' => $testCase->updated_by]);

        if ($changes !== []) {
            TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_UPDATED, $changes);
        }

        app(TestCaseRunRecorder::class)->record($testCase, [
            'result' => $result,
            'test_date' => $updates['test_date'],
            'actual_result' => $updates['actual_result'],
            'notes' => 'Dijalankan oleh uji otomatis.',
        ]);
    }

    /**
     * Jalankan proses Node di latar belakang agar tidak menahan request web.
     * Output ditulis ke storage/logs/automation.log untuk diagnosis.
     *
     * @param  array<int, string>  $command
     */
    protected function launch(array $command): void
    {
        $logFile = storage_path('logs/automation.log');
        $descriptors = [
            0 => ['file', DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null', 'r'],
            1 => ['file', $logFile, 'a'],
            2 => ['file', $logFile, 'a'],
        ];

        $env = getenv();

        $process = @proc_open($command, $descriptors, $pipes, base_path(), is_array($env) ? $env : null);

        if (! is_resource($process)) {
            throw new RuntimeException('Proses Node tidak dapat dijalankan.');
        }

        // Beri waktu singkat agar kegagalan spawn (mis. node tidak ada) langsung terdeteksi.
        usleep(200_000);
        $status = proc_get_status($process);

        if (! $status['running'] && $status['exitcode'] !== 0) {
            $error = trim((string) @file_get_contents($logFile));
            $error = trim(implode("\n", array_slice(explode("\n", $error), -5)));

            if ($error !== '') {
                throw new RuntimeException('Proses Node gagal dijalankan: '.Str::limit($error, 500));
            }
        }
    }

    protected function nodeBinary(): string
    {
        return (string) (config('uat.automation_node') ?: env('AUTOMATION_NODE_BINARY', 'node'));
    }
}
