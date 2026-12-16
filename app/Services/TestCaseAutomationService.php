<?php

namespace App\Services;

use App\Jobs\RunAutomationProcess;
use App\Models\AppNotification;
use App\Models\AutomationStepTemplate;
use App\Models\TestCase;
use App\Models\TestCaseAudit;
use App\Models\TestCaseAutomationBatch;
use App\Models\TestCaseAutomationRun;
use App\Models\TestCaseEvidence;
use App\Models\TestCaseRecording;
use App\Models\TestCaseRecordingVersion;
use App\Models\User;
use App\Support\TestCaseAuditLogger;
use Illuminate\Http\UploadedFile;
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
            'steps' => [],
            'status' => TestCaseRecording::STATUS_RECORDING,
            'error' => null,
            'recorded_by' => $user?->id,
            'recorded_at' => null,
        ]);
        $recording->test_case_id = $testCase->id;

        if ($expectedText !== null && $expectedText !== '') {
            $recording->expected_text = $expectedText;
        }

        $recording->save();

        try {
            $this->runProcess([
                $this->nodeBinary(),
                base_path('scripts/automation/record.mjs'),
                '--token='.$recording->token,
                '--url='.$startUrl,
                '--api='.$this->applicationBaseUrl(),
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
     * Hentikan sesi rekam dari halaman aplikasi. Langkah yang sudah masuk tetap disimpan.
     */
    public function stopRecording(TestCase $testCase): TestCaseRecording
    {
        $recording = $testCase->recording;

        if (! $recording || ! $recording->isRecording()) {
            throw new RuntimeException('Tidak ada perekaman yang sedang berlangsung.');
        }

        $hasSteps = $recording->rawSteps() !== [];

        $recording->update([
            'status' => $hasSteps ? TestCaseRecording::STATUS_RECORDED : TestCaseRecording::STATUS_FAILED,
            'error' => $hasSteps ? null : 'Belum ada langkah yang terekam.',
            'recorded_at' => now(),
        ]);

        return $recording->fresh();
    }

    /**
     * Batalkan sesi rekam dan buang semua langkahnya.
     */
    public function cancelRecording(TestCase $testCase): void
    {
        $recording = $testCase->recording;

        if (! $recording || ! $recording->isRecording()) {
            throw new RuntimeException('Tidak ada perekaman yang sedang berlangsung.');
        }

        $testCase->recording()->delete();
    }

    /**
     * Jalankan ulang langkah rekaman secara otomatis.
     *
     * @param  bool|null  $headed  true berarti jendela browser terlihat, null memakai bawaan konfigurasi.
     */
    public function startRun(TestCase $testCase, ?User $user, ?bool $headed = null): TestCaseAutomationRun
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
            'build_version' => $testCase->build_version,
            'environment' => $testCase->environment,
            'created_by' => $user?->id,
        ]);

        try {
            $this->runProcess([
                $this->nodeBinary(),
                base_path('scripts/automation/run.mjs'),
                '--token='.$recording->token,
                '--api='.$this->applicationBaseUrl(),
                '--base-url='.($this->environmentBaseUrl($testCase) ?? ''),
                $this->resolveHeaded($headed) ? '--headed' : '--headless',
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
     * Jalankan semua test case yang punya rekaman langkah, satu per satu.
     *
     * @param  bool|null  $headed  true berarti jendela browser terlihat, null memakai bawaan konfigurasi.
     */
    public function startBatch(?User $user, ?int $projectId = null, ?bool $headed = null): TestCaseAutomationBatch
    {
        if (TestCaseAutomationBatch::query()->where('status', TestCaseAutomationBatch::STATUS_RUNNING)->exists()) {
            throw new RuntimeException('Uji otomatis massal masih berjalan. Tunggu sampai selesai.');
        }

        $recordings = TestCaseRecording::query()
            ->where('status', TestCaseRecording::STATUS_RECORDED)
            ->with('testCase')
            ->when($user, fn ($query) => $query->whereHas('testCase', fn ($case) => $case->visibleTo($user)))
            ->when($projectId, fn ($query) => $query->whereHas('testCase', fn ($case) => $case->where('test_project_id', $projectId)))
            ->orderBy('id')
            ->get()
            ->filter(fn (TestCaseRecording $recording) => $recording->testCase !== null
                && $recording->isRecorded()
                && (! $user || $user->can('update', $recording->testCase)))
            ->reject(fn (TestCaseRecording $recording) => $recording->testCase->automationRuns()
                ->where('status', TestCaseAutomationRun::STATUS_RUNNING)
                ->exists())
            ->values();

        if ($recordings->isEmpty()) {
            throw new RuntimeException('Belum ada test case dengan rekaman langkah yang siap dijalankan.');
        }

        $batch = TestCaseAutomationBatch::create([
            'token' => Str::random(48),
            'status' => TestCaseAutomationBatch::STATUS_RUNNING,
            'total' => $recordings->count(),
            'created_by' => $user?->id,
        ]);

        foreach ($recordings as $recording) {
            $recording->testCase->automationRuns()->create([
                'batch_id' => $batch->id,
                'status' => TestCaseAutomationRun::STATUS_RUNNING,
                'message' => 'Menunggu giliran...',
                'steps_total' => count($recording->stepList()),
                'build_version' => $recording->testCase->build_version,
                'environment' => $recording->testCase->environment,
                'created_by' => $user?->id,
            ]);
        }

        try {
            $this->runProcess([
                $this->nodeBinary(),
                base_path('scripts/automation/run-batch.mjs'),
                '--token='.$batch->token,
                '--api='.$this->applicationBaseUrl(),
                $this->resolveHeaded($headed) ? '--headed' : '--headless',
            ]);
        } catch (\Throwable $e) {
            $message = 'Tidak dapat menjalankan browser otomatis: '.$e->getMessage();
            $batch->runs()->where('status', TestCaseAutomationRun::STATUS_RUNNING)->update([
                'status' => TestCaseAutomationRun::STATUS_FAILED,
                'message' => $message,
            ]);
            $batch->update(['status' => TestCaseAutomationBatch::STATUS_COMPLETED]);

            throw new RuntimeException($message);
        }

        return $batch->fresh();
    }

    /**
     * Simpan pengecekan hasil tambahan (teks, URL, elemen, nilai input).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateAssertions(TestCase $testCase, array $data, ?User $user = null): TestCaseRecording
    {
        $recording = $this->editableRecording($testCase);
        $this->snapshot($recording, $user, 'Ubah pengecekan utama');

        $recording->update([
            'expected_text' => $this->nullableTrim($data['expected_text'] ?? null),
            'expected_url' => $this->nullableTrim($data['expected_url'] ?? null),
            'expected_selector' => $this->nullableTrim($data['expected_selector'] ?? null),
            'expected_value_selector' => $this->nullableTrim($data['expected_value_selector'] ?? null),
            'expected_value' => $this->nullableTrim($data['expected_value'] ?? null),
        ]);

        return $recording->fresh();
    }

    /**
     * Simpan daftar pengecekan tambahan (banyak pengecekan sekaligus).
     *
     * @param  array<int, array<string, mixed>>  $checks
     */
    public function updateChecks(TestCase $testCase, array $checks, ?User $user = null): TestCaseRecording
    {
        $recording = $this->editableRecording($testCase);
        $this->snapshot($recording, $user, 'Ubah daftar pengecekan');


        $normalized = [];
        foreach ($checks as $check) {
            if (! is_array($check)) {
                continue;
            }
            if (! empty($check['_delete'])) {
                continue;
            }
            $type = (string) ($check['type'] ?? 'text');
            if (! in_array($type, ['text', 'url', 'selector', 'value'], true)) {
                continue;
            }
            $expected = trim((string) ($check['expected'] ?? ''));
            $selector = trim((string) ($check['selector'] ?? ''));
            if ($expected === '' && $selector === '') {
                continue;
            }
            $id = trim((string) ($check['id'] ?? ''));
            $normalized[] = [
                'id' => $id !== '' ? $id : Str::lower(Str::random(10)),
                'type' => $type,
                'selector' => $selector !== '' ? $selector : null,
                'expected' => $expected,
            ];
        }

        $recording->update(['checks' => $normalized]);

        return $recording->fresh();
    }

    /**
     * Simpan data uji (baris "kunci=nilai").
     */
    public function updateTestData(TestCase $testCase, string $raw, ?User $user = null): TestCaseRecording
    {
        $recording = $this->editableRecording($testCase);
        $this->snapshot($recording, $user, 'Ubah data uji');

        $data = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            if ($key !== '') {
                // Nilai sensitif disimpan terenkripsi (prefix "enc:").
                if (preg_match('/pass|secret|token|pin|sandi|key/i', $key) === 1 && $value !== '') {
                    $data[$key] = 'enc:'.\Illuminate\Support\Facades\Crypt::encryptString($value);
                } else {
                    $data[$key] = $value;
                }
            }
        }

        $recording->update(['test_data' => $data]);

        return $recording->fresh();
    }

    /**
     * Simpan langkah rekaman sebagai template bersama.
     */
    public function saveTemplate(TestCase $testCase, string $name, ?User $user): AutomationStepTemplate
    {
        $recording = $this->editableRecording($testCase);
        $name = trim($name);
        if ($name === '') {
            throw new RuntimeException('Nama template wajib diisi.');
        }

        $steps = $recording->rawSteps();
        if ($steps === []) {
            throw new RuntimeException('Belum ada langkah untuk dijadikan template.');
        }

        return AutomationStepTemplate::create([
            'name' => Str::limit($name, 120, ''),
            'steps' => $steps,
            'created_by' => $user?->id,
        ]);
    }

    /**
     * Terapkan template langkah ke rekaman (ditambahkan di akhir).
     */
    public function applyTemplate(TestCase $testCase, AutomationStepTemplate $template, ?User $user = null): TestCaseRecording
    {
        $recording = $this->editableRecording($testCase);
        $this->snapshot($recording, $user, 'Terapkan template: '.$template->name);

        $steps = $recording->rawSteps();
        foreach (is_array($template->steps) ? $template->steps : [] as $step) {
            if (is_array($step)) {
                $steps[] = $step;
            }
        }

        $recording->update(['steps' => array_values($steps)]);

        return $recording->fresh();
    }

    /**
     * Kembalikan rekaman ke versi sebelumnya.
     */
    public function restoreVersion(TestCase $testCase, TestCaseRecordingVersion $version, ?User $user = null): TestCaseRecording
    {
        $recording = $this->editableRecording($testCase);

        if ((int) $version->recording_id !== (int) $recording->id) {
            throw new RuntimeException('Versi tidak cocok dengan rekaman ini.');
        }

        $this->snapshot($recording, $user, 'Sebelum kembalikan versi #'.$version->id);

        $recording->update([
            'steps' => is_array($version->steps) ? array_values($version->steps) : [],
            'checks' => is_array($version->checks) ? array_values($version->checks) : null,
            'test_data' => is_array($version->test_data)
                ? TestCaseRecording::normalizeTestData($version->test_data)
                : null,
        ]);

        return $recording->fresh();
    }

    /**
     * Tambahkan langkah tunggu (milidetik) di akhir rekaman.
     */
    public function addWaitStep(TestCase $testCase, int $milliseconds, ?User $user = null): TestCaseRecording
    {
        $recording = $this->editableRecording($testCase);
        $this->snapshot($recording, $user, 'Tambah langkah tunggu');
        $steps = $recording->rawSteps();
        $steps[] = [
            'action' => 'wait',
            'value' => (string) max(0, min(60000, $milliseconds)),
        ];

        $recording->update(['steps' => $steps]);

        return $recording->fresh();
    }

    /**
     * Ubah selector, nilai, atau tombol pada satu langkah.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateStep(TestCase $testCase, int $index, array $data, ?User $user = null): TestCaseRecording
    {
        $recording = $this->editableRecording($testCase);
        $this->snapshot($recording, $user, 'Ubah langkah '.($index + 1));
        $steps = $recording->rawSteps();

        if (! array_key_exists($index, $steps)) {
            throw new RuntimeException('Langkah tidak ditemukan.');
        }

        $step = $steps[$index];

        if (array_key_exists('selector', $data)) {
            $selector = trim((string) ($data['selector'] ?? ''));
            $step['selector'] = $selector !== '' ? $selector : null;
        }

        if (array_key_exists('action', $data)) {
            $action = trim((string) ($data['action'] ?? ''));
            if ($action !== '' && in_array($action, self::ALLOWED_ACTIONS, true) && $action !== ($step['action'] ?? '')) {
                $step['action'] = $action;
                unset($step['secret'], $step['key'], $step['text']);
                if ($action === 'wait') {
                    $step['selector'] = null;
                    $step['value'] = (string) max(0, min(60000, (int) ($step['value'] ?? 1000)));
                }
            }
        }

        if (array_key_exists('key', $data)) {
            $key = trim((string) ($data['key'] ?? ''));
            if ($key !== '') {
                $step['key'] = $key;
            }
        }

        if (array_key_exists('value', $data)) {
            $value = $data['value'];
            if (! empty($step['secret'])) {
                // Nilai rahasia hanya diganti bila kolomnya diisi.
                if ($value !== null && $value !== '') {
                    $step['value'] = TestCaseRecording::encryptValue((string) $value);
                }
            } else {
                $step['value'] = $value === null ? null : (string) $value;
            }
        }

        $steps[$index] = $step;
        $recording->update(['steps' => array_values($steps)]);

        return $recording->fresh();
    }

    /**
     * Pindahkan satu langkah ke atas atau ke bawah.
     */
    public function moveStep(TestCase $testCase, int $index, string $direction, ?User $user = null): TestCaseRecording
    {
        $recording = $this->editableRecording($testCase);
        $steps = $recording->rawSteps();

        if (! array_key_exists($index, $steps)) {
            throw new RuntimeException('Langkah tidak ditemukan.');
        }

        $target = $direction === 'up' ? $index - 1 : $index + 1;
        if (! array_key_exists($target, $steps)) {
            throw new RuntimeException($direction === 'up'
                ? 'Langkah sudah berada di paling atas.'
                : 'Langkah sudah berada di paling bawah.');
        }

        $this->snapshot($recording, $user, 'Pindahkan langkah '.($index + 1));
        [$steps[$index], $steps[$target]] = [$steps[$target], $steps[$index]];
        $recording->update(['steps' => array_values($steps)]);

        return $recording->fresh();
    }

    /**
     * Cek apakah selector cocok dengan elemen di halaman setelah langkah sebelumnya.
     *
     * @return array{count:int, visible:int, error:?string}
     */
    public function checkSelector(TestCase $testCase, int $index, string $selector): array
    {
        $recording = $this->editableRecording($testCase);
        $selector = trim($selector);

        if ($selector === '') {
            throw new RuntimeException('Selector kosong.');
        }

        $result = $this->runNodeJson(
            [
                $this->nodeBinary(),
                base_path('scripts/automation/check-selector.mjs'),
                '--token='.$recording->token,
                '--api='.$this->applicationBaseUrl(),
                '--index='.(string) $index,
                '--selector='.$selector,
            ],
            45000
        );

        return [
            'count' => (int) ($result['count'] ?? 0),
            'visible' => (int) ($result['visible'] ?? 0),
            'error' => isset($result['error']) ? (string) $result['error'] : null,
        ];
    }

    /**
     * Hapus satu langkah dari rekaman.
     */
    public function deleteStep(TestCase $testCase, int $index, ?User $user = null): TestCaseRecording
    {
        $recording = $this->editableRecording($testCase);
        $this->snapshot($recording, $user, 'Hapus langkah '.($index + 1));
        $steps = $recording->rawSteps();

        if (! array_key_exists($index, $steps)) {
            throw new RuntimeException('Langkah tidak ditemukan.');
        }

        unset($steps[$index]);
        $recording->update(['steps' => array_values($steps)]);

        return $recording->fresh();
    }

    /**
     * Terima hasil uji otomatis dari skrip Node: perbarui run, evidence, dan hasil test case.
     *
     * @param  array<string, mixed>  $data
     */
    public function applyRunResult(TestCaseRecording $recording, array $data, ?UploadedFile $screenshot = null): TestCaseAutomationRun
    {
        $testCase = $recording->testCase;

        if (! $testCase) {
            throw new RuntimeException('Test case untuk rekaman ini tidak ditemukan.');
        }

        $passed = ($data['status'] ?? 'failed') === TestCaseAutomationRun::STATUS_PASSED;

        $run = $testCase->automationRuns()
            ->where('status', TestCaseAutomationRun::STATUS_RUNNING)
            ->orderByDesc('id')
            ->first();

        if (! $run) {
            throw new RuntimeException('Tidak ada uji otomatis yang sedang berjalan untuk test case ini.');
        }

        $attributes = [
            'status' => $passed ? TestCaseAutomationRun::STATUS_PASSED : TestCaseAutomationRun::STATUS_FAILED,
            'message' => Str::limit(trim((string) ($data['message'] ?? '')), 900) ?: ($passed ? 'Semua langkah berhasil dijalankan.' : 'Uji otomatis gagal.'),
            'duration_ms' => isset($data['duration_ms']) ? max(0, (int) $data['duration_ms']) : null,
            'log' => is_array($data['log'] ?? null) ? $data['log'] : null,
            'steps_total' => (int) ($data['steps_total'] ?? count($recording->stepList())),
        ];

        $run->update($attributes);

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

        if ($run->batch_id) {
            $batch = $run->batch;
            if ($batch && $batch->isRunning() && ! $batch->runs()->where('status', TestCaseAutomationRun::STATUS_RUNNING)->exists()) {
                $batch->update(['status' => TestCaseAutomationBatch::STATUS_COMPLETED]);
                $passedCount = $batch->runs()->where('status', TestCaseAutomationRun::STATUS_PASSED)->count();
                $failedCount = $batch->runs()->where('status', TestCaseAutomationRun::STATUS_FAILED)->count();
                $this->notify(
                    $batch->created_by,
                    'Uji massal selesai',
                    "{$passedCount} passed, {$failedCount} failed dari {$batch->total} test case.",
                    route('automation.batch.index')
                );
            }
        }

        $this->notify(
            $run->created_by ?? $testCase->created_by ?? $recording->recorded_by,
            $passed ? 'Uji otomatis lulus' : 'Uji otomatis gagal',
            ($testCase->test_id ?: 'Test Case #'.$testCase->id).': '.Str::limit($run->message, 200),
            route('test-cases.automation.show', $testCase)
        );

        return $run->fresh();
    }

    /**
     * Simpan snapshot langkah sebelum diubah (maksimal 30 versi terakhir).
     */
    private function snapshot(TestCaseRecording $recording, ?User $user, string $note): void
    {
        TestCaseRecordingVersion::create([
            'recording_id' => $recording->id,
            'steps' => $recording->rawSteps(),
            'checks' => $recording->checksArray(),
            // Simpan data uji apa adanya: nilai sensitif tetap berprefix "enc:".
            'test_data' => $recording->rawTestData(),
            'note' => Str::limit($note, 190, ''),
            'created_by' => $user?->id ?? $recording->recorded_by,
        ]);

        $ids = TestCaseRecordingVersion::query()
            ->where('recording_id', $recording->id)
            ->orderByDesc('id')
            ->pluck('id')
            ->slice(30)
            ->values();

        if ($ids->isNotEmpty()) {
            TestCaseRecordingVersion::query()->whereIn('id', $ids)->delete();
        }
    }

    private function notify(?int $userId, string $title, string $body, string $url): void
    {
        if (! $userId) {
            return;
        }
        $user = User::query()->find($userId);
        if (! $user) {
            return;
        }
        AppNotification::create([
            'user_id' => $user->id,
            'type' => 'automation',
            'title' => Str::limit($title, 190, ''),
            'body' => Str::limit($body, 480, ''),
            'url' => $url,
        ]);
    }

    /**
     * Buat jadwal uji massal otomatis.
     */
    public function createSchedule(int $intervalMinutes, ?User $user, ?int $projectId = null): \App\Models\TestCaseAutomationSchedule
    {
        $interval = max(5, min(10080, $intervalMinutes));

        return \App\Models\TestCaseAutomationSchedule::create([
            'test_project_id' => $projectId,
            'interval_minutes' => $interval,
            'enabled' => true,
            'next_run_at' => now()->addMinutes($interval),
            'created_by' => $user?->id,
        ]);
    }

    /**
     * Batalkan uji otomatis yang sedang berjalan untuk satu test case.
     */
    public function cancelRun(TestCase $testCase, ?User $user = null): TestCaseAutomationRun
    {
        $run = $testCase->automationRuns()
            ->where('status', TestCaseAutomationRun::STATUS_RUNNING)
            ->orderByDesc('id')
            ->first();

        if (! $run) {
            throw new RuntimeException('Tidak ada uji otomatis yang sedang berjalan.');
        }

        $run->update([
            'status' => TestCaseAutomationRun::STATUS_CANCELLED,
            'message' => 'Dibatalkan oleh '.($user?->name ?? 'sistem').'.',
        ]);

        if ($run->batch_id) {
            $batch = $run->batch;
            if ($batch && $batch->isRunning() && ! $batch->runs()->where('status', TestCaseAutomationRun::STATUS_RUNNING)->exists()) {
                $batch->update(['status' => TestCaseAutomationBatch::STATUS_COMPLETED]);
            }
        }

        return $run->fresh();
    }

    /**
     * Batalkan seluruh uji otomatis massal yang sedang berjalan.
     */
    public function cancelBatch(?User $user = null): TestCaseAutomationBatch
    {
        $batch = TestCaseAutomationBatch::query()
            ->where('status', TestCaseAutomationBatch::STATUS_RUNNING)
            ->orderByDesc('id')
            ->first();

        if (! $batch) {
            throw new RuntimeException('Tidak ada uji otomatis massal yang sedang berjalan.');
        }

        if ($user && ! $user->isAdmin() && (int) $batch->created_by !== (int) $user->id) {
            throw new RuntimeException('Hanya pembuat batch atau admin yang dapat membatalkan uji massal.');
        }

        $batch->runs()
            ->where('status', TestCaseAutomationRun::STATUS_RUNNING)
            ->update([
                'status' => TestCaseAutomationRun::STATUS_CANCELLED,
                'message' => 'Dibatalkan oleh '.($user?->name ?? 'sistem').'.',
            ]);

        $batch->update(['status' => TestCaseAutomationBatch::STATUS_CANCELLED]);

        return $batch->fresh();
    }

    /**
     * URL dasar environment default proyek untuk menjalankan rekaman.
     */
    public function environmentBaseUrl(TestCase $testCase): ?string
    {
        $environment = $testCase->project?->environments()
            ->whereNotNull('base_url')
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();

        return $environment?->base_url ?: null;
    }

    /**
     * Titik masuk untuk job antrean yang menjalankan proses Node.
     *
     * @param  array<int, string>  $command
     */
    public function runProcess(array $command): void
    {
        $this->launch($command);
    }

    /**
     * Aktifkan/nonaktifkan jadwal uji massal.
     */
    public function toggleSchedule(\App\Models\TestCaseAutomationSchedule $schedule): \App\Models\TestCaseAutomationSchedule
    {
        $enabled = ! $schedule->enabled;
        $schedule->update([
            'enabled' => $enabled,
            'next_run_at' => $enabled ? now()->addMinutes($schedule->interval_minutes) : $schedule->next_run_at,
        ]);

        return $schedule->fresh();
    }

    private function editableRecording(TestCase $testCase): TestCaseRecording
    {
        $recording = $testCase->recording;

        if (! $recording) {
            throw new RuntimeException('Belum ada rekaman langkah untuk test case ini.');
        }

        if ($recording->isRecording()) {
            throw new RuntimeException('Selesaikan perekaman terlebih dahulu sebelum mengubah langkah.');
        }

        return $recording;
    }

    private function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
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

    private const ALLOWED_ACTIONS = ['click', 'fill', 'select', 'check', 'uncheck', 'press', 'wait'];

    /**
     * Jalankan skrip Node dan baca baris JSON terakhir dari keluarannya.
     *
     * @param  array<int, string>  $command
     * @return array<string, mixed>
     */
    protected function runNodeJson(array $command, int $timeoutMs): array
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $env = getenv();
        $process = @proc_open($command, $descriptors, $pipes, base_path(), is_array($env) ? $env : null);

        if (! is_resource($process)) {
            throw new RuntimeException('Proses Node tidak dapat dijalankan.');
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $deadline = microtime(true) + $timeoutMs / 1000;
        $exitCode = null;

        while (true) {
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            $status = proc_get_status($process);

            if (! $status['running']) {
                $exitCode = $status['exitcode'];
                break;
            }

            if (microtime(true) > $deadline) {
                proc_terminate($process);
                throw new RuntimeException('Pengecekan selector terlalu lama (melebihi batas waktu).');
            }

            usleep(100_000);
        }

        $stdout .= (string) stream_get_contents($pipes[1]);
        $stderr .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $lines = array_values(array_filter(array_map('trim', explode("\n", $stdout)), fn ($line) => $line !== ''));
        $decoded = $lines !== [] ? json_decode((string) end($lines), true) : null;

        if (! is_array($decoded)) {
            $detail = trim($stderr) !== '' ? trim($stderr) : trim($stdout);
            throw new RuntimeException('Pengecekan selector gagal: '.(Str::limit($detail, 300) ?: 'tidak ada keluaran.'));
        }

        return $decoded;
    }

    protected function nodeBinary(): string
    {
        return (string) (config('uat.automation_node') ?: env('AUTOMATION_NODE_BINARY', 'node'));
    }

    /**
     * Apakah jendela browser harus terlihat saat uji otomatis berjalan.
     * Null memakai bawaan konfigurasi (uat.automation_headless).
     */
    protected function resolveHeaded(?bool $headed = null): bool
    {
        if ($headed !== null) {
            return $headed;
        }

        return ! (bool) config('uat.automation_headless', false);
    }

    /**
     * URL dasar aplikasi yang dapat dijangkau skrip Node (memakai host:port request bila tersedia).
     */
    protected function applicationBaseUrl(): string
    {
        if (! app()->runningInConsole()) {
            try {
                $request = request();
                if ($request) {
                    return rtrim($request->getSchemeAndHttpHost(), '/');
                }
            } catch (\Throwable $e) {
                // abaikan dan pakai fallback
            }
        }

        return rtrim((string) config('app.url', 'http://localhost'), '/');
    }
}
