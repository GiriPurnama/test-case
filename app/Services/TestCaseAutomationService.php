<?php

namespace App\Services;

use App\Jobs\RunAutomationProcess;
use App\Models\AppNotification;
use App\Models\AutomationSuite;
use App\Models\AutomationStepTemplate;
use App\Models\TestCase;
use App\Models\TestCaseAudit;
use App\Models\TestCaseAutomationBatch;
use App\Models\TestCaseAutomationRun;
use App\Models\TestCaseEvidence;
use App\Models\TestCaseRecording;
use App\Models\TestCaseRecordingVersion;
use App\Models\User;
use App\Models\UatFinding;
use App\Models\UatFindingAudit;
use App\Models\VisualBaselineHistory;
use App\Models\WebhookLog;
use App\Support\AutomationRunnerKey;
use App\Support\TestCaseAuditLogger;
use App\Support\UatFindingAuditLogger;
use App\Support\WebhookSigner;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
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

        $group = (string) Str::uuid();
        $runs = collect();
        $base = [
            'run_group' => $group,
            'status' => TestCaseAutomationRun::STATUS_RUNNING,
            'message' => 'Sedang menjalankan langkah rekaman...',
            'steps_total' => count($recording->stepList()),
            'build_version' => $testCase->build_version,
            'environment' => $testCase->environment,
            'created_by' => $user?->id,
        ];

        foreach ($this->runCombinations($recording) as $combination) {
            $runs->push($testCase->automationRuns()->create($base + $combination));
        }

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
            $testCase->automationRuns()
                ->where('run_group', $group)
                ->where('status', TestCaseAutomationRun::STATUS_RUNNING)
                ->update([
                    'status' => TestCaseAutomationRun::STATUS_FAILED,
                    'message' => 'Tidak dapat menjalankan browser otomatis: '.$e->getMessage(),
                ]);
        }

        return $runs->first()->fresh();
    }

    /**
     * Jalankan semua test case yang punya rekaman langkah, satu per satu.
     *
     * @param  bool|null  $headed  true berarti jendela browser terlihat, null memakai bawaan konfigurasi.
     */
    public function startBatch(
        ?User $user,
        ?int $projectId = null,
        ?bool $headed = null,
        ?int $suiteId = null,
        ?int $concurrency = null,
        string $trigger = 'manual',
        ?string $triggerRef = null,
        ?array $changedModules = null
    ): TestCaseAutomationBatch {
        $changedModules = array_values(array_filter(array_map(
            fn ($module) => trim((string) $module),
            $changedModules ?? []
        )));
        if (TestCaseAutomationBatch::query()->where('status', TestCaseAutomationBatch::STATUS_RUNNING)->exists()) {
            throw new RuntimeException('Uji otomatis massal masih berjalan. Tunggu sampai selesai.');
        }

        $recordings = TestCaseRecording::query()
            ->where('status', TestCaseRecording::STATUS_RECORDED)
            ->where('quarantined', false)
            ->with(['testCase.recording', 'suites'])
            ->when($user, fn ($query) => $query->whereHas('testCase', fn ($case) => $case->visibleTo($user)))
            ->when($projectId, fn ($query) => $query->whereHas('testCase', fn ($case) => $case->where('test_project_id', $projectId)))
            ->when($suiteId, fn ($query) => $query->whereHas('suites', fn ($suite) => $suite->where('automation_suites.id', $suiteId)))
            ->when($changedModules !== [], function ($query) use ($changedModules) {
                $query->whereHas('testCase', function ($case) use ($changedModules) {
                    $case->where(function ($inner) use ($changedModules) {
                        foreach ($changedModules as $module) {
                            $term = '%'.strtolower($module).'%';
                            $inner->orWhereRaw('LOWER(module) LIKE ?', [$term])
                                ->orWhereHas('tags', fn ($tags) => $tags->whereRaw('LOWER(tags.name) LIKE ?', [$term]));
                        }
                    });
                });
            })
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
            throw new RuntimeException($changedModules !== []
                ? 'Tidak ada test case terdampak untuk modul yang berubah.'
                : 'Belum ada test case dengan rekaman langkah yang siap dijalankan.');
        }

        $concurrency = max(1, min(10, $concurrency ?? (int) config('uat.automation_batch_concurrency', 2)));

        $totalRuns = $recordings->sum(fn (TestCaseRecording $recording) => count($this->runCombinations($recording)));

        $batch = TestCaseAutomationBatch::create([
            'suite_id' => $suiteId,
            'token' => Str::random(48),
            'status' => TestCaseAutomationBatch::STATUS_RUNNING,
            'total' => $totalRuns,
            'concurrency' => $concurrency,
            'trigger' => $trigger,
            'trigger_ref' => $triggerRef ? Str::limit($triggerRef, 240, '') : null,
            'changed_modules' => $changedModules !== [] ? $changedModules : null,
            'created_by' => $user?->id,
        ]);

        foreach ($recordings as $recording) {
            $group = (string) Str::uuid();
            $more = [
                'batch_id' => $batch->id,
                'run_group' => $group,
                'status' => TestCaseAutomationRun::STATUS_RUNNING,
                'message' => 'Menunggu giliran...',
                'steps_total' => count($recording->stepList()),
                'build_version' => $recording->testCase->build_version,
                'environment' => $recording->testCase->environment,
                'created_by' => $user?->id,
            ];

            foreach ($this->runCombinations($recording) as $combination) {
                $recording->testCase->automationRuns()->create($more + $combination);
            }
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
     * Simpan banyak data uji (data-driven). Satu baris menjadi satu run terpisah.
     */
    public function updateDatasets(TestCase $testCase, string $raw, ?User $user = null): TestCaseRecording
    {
        $recording = $this->editableRecording($testCase);
        $this->snapshot($recording, $user, 'Ubah data uji (banyak)');

        $rows = TestCase::parseDatasets($raw);
        $recording->update([
            'datasets' => $rows === [] ? null : TestCaseRecording::normalizeDatasets($rows),
        ]);

        return $recording->fresh();
    }

    /**
     * Simpan pengaturan uji: retry, karantina, visual regression, aksesibilitas.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateSettings(TestCase $testCase, array $data, ?User $user = null): TestCaseRecording
    {
        $recording = $this->editableRecording($testCase);
        $this->snapshot($recording, $user, 'Ubah pengaturan uji');

        $threshold = $data['visual_threshold'] ?? null;
        $browsers = array_values(array_intersect((array) ($data['browsers'] ?? []), ['chromium', 'firefox', 'webkit']));
        $viewports = array_values(array_intersect((array) ($data['viewports'] ?? []), ['desktop', 'tablet', 'mobile']));

        $recording->update([
            'max_retries' => $data['max_retries'] !== null && $data['max_retries'] !== ''
                ? max(0, min(5, (int) $data['max_retries']))
                : null,
            'quarantined' => (bool) ($data['quarantined'] ?? false),
            'visual_enabled' => (bool) ($data['visual_enabled'] ?? false),
            'visual_threshold' => $threshold !== null && $threshold !== ''
                ? max(0, min(100, (float) $threshold))
                : (float) config('uat.visual_diff_threshold', 1.0),
            'accessibility_enabled' => (bool) ($data['accessibility_enabled'] ?? false),
            'video_enabled' => (bool) ($data['video_enabled'] ?? false),
            'performance_enabled' => (bool) ($data['performance_enabled'] ?? false),
            'step_duration_threshold_ms' => max(100, (int) ($data['step_duration_threshold_ms'] ?? $recording->step_duration_threshold_ms ?? 2000)),
            'run_duration_threshold_ms' => ! empty($data['run_duration_threshold_ms'])
                ? max(100, (int) $data['run_duration_threshold_ms'])
                : null,
            'self_healing' => (bool) ($data['self_healing'] ?? false),
            'security_enabled' => (bool) ($data['security_enabled'] ?? false),
            'browsers' => $browsers === [] ? null : $browsers,
            'viewports' => $viewports === [] ? null : $viewports,
        ]);

        return $recording->fresh();
    }

    /**
     * Simpan aturan mock jaringan. Satu baris: [METHOD ]pola | status | body
     */
    public function updateNetworkMocks(TestCase $testCase, string $raw, ?User $user = null): TestCaseRecording
    {
        $recording = $this->editableRecording($testCase);
        $this->snapshot($recording, $user, 'Ubah mock jaringan');

        $mocks = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '|') || count($mocks) >= 50) {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            $target = $parts[0] ?? '';
            if ($target === '') {
                continue;
            }
            $method = null;
            if (preg_match('/^(GET|POST|PUT|PATCH|DELETE)\s+(.+)$/i', $target, $match) === 1) {
                $method = strtoupper($match[1]);
                $pattern = trim($match[2]);
            } else {
                $pattern = $target;
            }
            if ($pattern === '') {
                continue;
            }
            $status = max(100, min(599, (int) ($parts[1] ?? 200)));
            $body = trim(implode('|', array_slice($parts, 2)));
            if ($body === '') {
                $body = '{}';
            }
            $mocks[] = [
                'method' => $method,
                'pattern' => $pattern,
                'status' => $status,
                'body' => $body,
                'content_type' => str_starts_with($body, '{') || str_starts_with($body, '[') ? 'application/json' : 'text/plain',
            ];
        }

        $recording->update(['network_mocks' => $mocks === [] ? null : $mocks]);

        return $recording->fresh();
    }

    /**
     * Setujui screenshot run sebagai baseline visual baru dan simpan riwayatnya.
     */
    public function approveVisualBaseline(TestCase $testCase, TestCaseAutomationRun $run, string $reason, ?User $user = null): void
    {
        $recording = $testCase->recording;

        if (! $recording) {
            throw new RuntimeException('Rekaman tidak ditemukan.');
        }

        if ((int) $run->test_case_id !== (int) $testCase->id) {
            throw new RuntimeException('Run tidak cocok dengan test case ini.');
        }

        if (! $run->screenshot_path || ! Storage::disk('local')->exists($run->screenshot_path)) {
            throw new RuntimeException('Screenshot run tidak tersedia.');
        }

        $content = Storage::disk('local')->get($run->screenshot_path);
        $ext = app(VisualRegressionService::class)->extensionFor($content);
        $newPath = 'automation/baselines/'.$recording->id.'/baseline-'.date('Ymd-His').'.'.$ext;
        Storage::disk('local')->put($newPath, $content);
        $hash = hash('sha256', $content);
        $previousPath = $recording->baseline_path;

        $recording->update([
            'baseline_path' => $newPath,
            'baseline_hash' => $hash,
            'baseline_at' => now(),
        ]);

        VisualBaselineHistory::create([
            'recording_id' => $recording->id,
            'run_id' => $run->id,
            'baseline_path' => $newPath,
            'baseline_hash' => $hash,
            'previous_path' => $previousPath,
            'reason' => Str::limit(trim($reason), 1000, ''),
            'approved_by' => $user?->id,
        ]);

        $run->update(['visual_status' => 'approved']);
    }

    /**
     * Terapkan selector hasil pemulihan (self-healing) ke langkah rekaman.
     */
    public function applyHealedSteps(TestCase $testCase, TestCaseAutomationRun $run, ?User $user = null): int
    {
        $recording = $testCase->recording;
        $healed = is_array($run->healed_steps) ? $run->healed_steps : [];

        if (! $recording || (int) $run->test_case_id !== (int) $testCase->id || $healed === []) {
            throw new RuntimeException('Tidak ada selector hasil pemulihan untuk diterapkan.');
        }

        $steps = $recording->rawSteps();
        $changed = 0;

        foreach ($healed as $index => $entry) {
            if (! is_array($entry) || ! empty($entry['applied'])) {
                continue;
            }
            $stepIndex = (int) ($entry['step'] ?? -1);
            $to = trim((string) ($entry['to'] ?? ''));
            if ($stepIndex >= 0 && isset($steps[$stepIndex]) && $to !== '') {
                $steps[$stepIndex]['selector'] = $to;
                $healed[$index]['applied'] = true;
                $changed++;
            }
        }

        if ($changed > 0) {
            $this->snapshot($recording, $user, 'Terapkan selector hasil pemulihan');
            $recording->update(['steps' => array_values($steps)]);
        }

        $run->update(['healed_steps' => $healed]);

        return $changed;
    }

    /**
     * Kombinasi dataset x browser x viewport untuk membuat run.
     *
     * @return array<int, array{dataset_index: ?int, dataset_label: ?string, browser: ?string, viewport: ?string}>
     */
    private function runCombinations(TestCaseRecording $recording): array
    {
        $datasets = $recording->datasetsArray();
        $matrix = $recording->browserMatrix();

        if ($datasets === [] && $matrix === []) {
            return [['dataset_index' => null, 'dataset_label' => null, 'browser' => null, 'viewport' => null]];
        }

        $datasetRows = [];
        foreach ($datasets as $index => $row) {
            $datasetRows[] = ['dataset_index' => $index, 'dataset_label' => $row['name']];
        }
        if ($datasetRows === []) {
            $datasetRows = [['dataset_index' => null, 'dataset_label' => null]];
        }

        $matrixRows = $matrix === [] ? [['browser' => null, 'viewport' => null]] : $matrix;

        $rows = [];
        foreach ($matrixRows as $matrixRow) {
            foreach ($datasetRows as $datasetRow) {
                $rows[] = array_merge($datasetRow, $matrixRow);
            }
        }

        return $rows;
    }

    /**
     * Tandai rekaman dikarantina (dilewati saat uji massal) atau aktifkan kembali.
     */
    public function toggleQuarantine(TestCase $testCase): TestCaseRecording
    {
        $recording = $testCase->recording;

        if (! $recording) {
            throw new RuntimeException('Rekaman tidak ditemukan.');
        }

        $recording->update(['quarantined' => ! $recording->quarantined]);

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
    public function applyRunResult(TestCaseRecording $recording, array $data, ?UploadedFile $screenshot = null, ?UploadedFile $video = null): TestCaseAutomationRun
    {
        $testCase = $recording->testCase;

        if (! $testCase) {
            throw new RuntimeException('Test case untuk rekaman ini tidak ditemukan.');
        }

        $runQuery = $testCase->automationRuns()
            ->where('status', TestCaseAutomationRun::STATUS_RUNNING);

        if (! empty($data['run_id'])) {
            $runQuery->where('id', (int) $data['run_id']);
        }

        $run = $runQuery->orderBy('id')->first();

        if (! $run) {
            throw new RuntimeException('Tidak ada uji otomatis yang sedang berjalan untuk test case ini.');
        }

        $passed = ($data['status'] ?? 'failed') === TestCaseAutomationRun::STATUS_PASSED;
        $message = trim((string) ($data['message'] ?? ''));
        $attempts = max(1, min(10, (int) ($data['attempts'] ?? 1)));

        // Pengecekan aksesibilitas: pelanggaran serius/kritis menggagalkan uji.
        $accessibility = null;
        if (isset($data['accessibility'])) {
            $decoded = is_string($data['accessibility']) ? json_decode($data['accessibility'], true) : $data['accessibility'];
            if (is_array($decoded)) {
                $accessibility = array_values(array_filter($decoded, 'is_array'));
            }
        }

        if ($accessibility !== null && $passed) {
            $serious = array_values(array_filter(
                $accessibility,
                fn ($violation) => in_array($violation['impact'] ?? '', ['critical', 'serious'], true)
            ));
            if ($serious !== []) {
                $passed = false;
                $ids = implode(', ', array_map(fn ($violation) => (string) ($violation['id'] ?? '?'), array_slice($serious, 0, 3)));
                $message = trim('Aksesibilitas gagal: '.count($serious).' pelanggaran serius/kritis ('.$ids.'). '.$message);
            }
        }

        // Pengecekan keamanan: pelanggaran berat (high) menggagalkan uji.
        $security = $this->normalizeJsonArray($data['security'] ?? null);
        if ($security !== null && $passed) {
            $high = array_values(array_filter($security, fn ($item) => ($item['severity'] ?? '') === 'high'));
            if ($high !== []) {
                $passed = false;
                $ids = implode(', ', array_map(fn ($item) => (string) ($item['id'] ?? '?'), array_slice($high, 0, 3)));
                $message = trim('Keamanan gagal: '.count($high).' pelanggaran berat ('.$ids.'). '.$message);
            }
        }

        // Ambang performa per langkah / total run.
        $performance = $this->normalizeJsonArray($data['performance'] ?? null);
        if ($performance !== null && $passed && ! empty($performance['exceeded'])) {
            $slow = array_values(array_filter((array) ($performance['steps'] ?? []), fn ($step) => is_array($step) && ! empty($step['exceeded'])));
            $detail = $slow !== []
                ? 'langkah '.implode(', ', array_map(fn ($step) => '#'.((int) ($step['index'] ?? 0) + 1).' ('.((int) ($step['duration_ms'] ?? 0)).' ms)', array_slice($slow, 0, 3)))
                : 'total run '.(int) ($performance['total_ms'] ?? 0).' ms';
            $passed = false;
            $message = trim('Ambang performa terlampaui: '.$detail.'. '.$message);
        }

        $healedSteps = $this->normalizeJsonArray($data['healed_steps'] ?? null);

        // Screenshot untuk visual regression & disimpan sebagai salinan run.
        $screenshotContent = null;
        if ($screenshot) {
            $screenshotContent = @file_get_contents($screenshot->getRealPath());
            if ($screenshotContent === false) {
                $screenshotContent = $screenshot->get();
            }
        }

        $visual = app(VisualRegressionService::class);
        $visualStatus = null;
        $diffPercentage = null;
        $diffPath = null;

        if ($recording->visual_enabled && $screenshotContent !== null) {
            $baseline = $visual->baselineBytes($recording);

            if ($baseline === null) {
                $visual->saveBaseline($recording, $screenshotContent);
                $visualStatus = 'baseline_created';
            } else {
                $threshold = $recording->visual_threshold !== null
                    ? (float) $recording->visual_threshold
                    : (float) config('uat.visual_diff_threshold', 1.0);
                $comparison = $visual->compare($baseline, $screenshotContent, $threshold);
                $diffPercentage = (float) $comparison['percentage'];

                if ($comparison['percentage'] > $threshold) {
                    $visualStatus = 'different';
                    if ($passed) {
                        $passed = false;
                        $message = trim('Visual berbeda: '.number_format($comparison['percentage'], 2).'% melebihi ambang '.rtrim(rtrim(number_format($threshold, 2, '.', ''), '0'), '.').'%. '.$message);
                    }
                    if (! empty($comparison['diff'])) {
                        $diffPath = $visual->storeDiff($run, $comparison['diff']);
                    }
                } else {
                    $visualStatus = 'match';
                }
            }
        }

        $finalStatus = $passed ? TestCaseAutomationRun::STATUS_PASSED : TestCaseAutomationRun::STATUS_FAILED;

        $attributes = [
            'status' => $finalStatus,
            'message' => Str::limit($message ?: ($passed ? 'Semua langkah berhasil dijalankan.' : 'Uji otomatis gagal.'), 900),
            'duration_ms' => isset($data['duration_ms']) ? max(0, (int) $data['duration_ms']) : null,
            'log' => is_array($data['log'] ?? null) ? $data['log'] : null,
            'steps_total' => (int) ($data['steps_total'] ?? count($recording->stepList())),
            'attempts' => $attempts,
            'is_flaky' => $passed && $attempts > 1,
            'visual_status' => $visualStatus,
            'diff_percentage' => $diffPercentage,
            'diff_path' => $diffPath,
            'accessibility' => $accessibility,
            'healed_steps' => $healedSteps,
            'performance' => $performance,
            'security' => $security,
        ];

        if ($screenshotContent !== null) {
            $attributes['screenshot_path'] = $visual->saveRunScreenshot($run, $screenshotContent);
        }

        // Video hanya disimpan sebagai evidence bila uji gagal.
        if ($video && ! $passed) {
            $videoName = Str::slug($testCase->test_id ?: 'test-case-'.$testCase->id, '-').'-otomatis-'.date('Ymd-His').'.webm';
            $videoPath = $video->store('evidence/'.$testCase->id, 'local');
            $nextOrder = (int) $testCase->evidences()->max('guide_order');

            TestCaseEvidence::create([
                'test_case_id' => $testCase->id,
                'path' => $videoPath,
                'original_name' => $videoName,
                'mime_type' => 'video/webm',
                'size' => $video->getSize(),
                'guide_order' => $nextOrder + 1,
                'uploaded_by' => $run->created_by ?? $recording->recorded_by,
            ]);

            $attributes['video_path'] = $videoPath;
        }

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

        // Sinkronkan hasil test case. Untuk data-driven, tunggu semua run dalam grup selesai.
        if ($run->run_group) {
            $siblings = $testCase->automationRuns()
                ->where('run_group', $run->run_group)
                ->get();

            if (! $siblings->contains('status', TestCaseAutomationRun::STATUS_RUNNING)) {
                $failedSibling = $siblings->firstWhere('status', TestCaseAutomationRun::STATUS_FAILED);
                $passedCount = $siblings->where('status', TestCaseAutomationRun::STATUS_PASSED)->count();
                $failedCount = $siblings->where('status', TestCaseAutomationRun::STATUS_FAILED)->count();
                $summary = $siblings->count().' data dijalankan: '.$passedCount.' lulus, '.$failedCount.' gagal.';

                $this->syncTestCaseResult(
                    $testCase,
                    $failedSibling === null,
                    $failedSibling === null
                        ? $summary
                        : $summary.' Gagal pada data "'.($failedSibling->dataset_label ?: '-').'".'
                );
            }
        } else {
            $this->syncTestCaseResult($testCase, $passed, $run->fresh()->message);
        }

        if (! $passed) {
            $this->recordFailureFinding($testCase, $recording, $run->fresh());
        }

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
                $this->notifyBatchCompleted($batch);
            }
        }

        $this->notify(
            $run->created_by ?? $testCase->created_by ?? $recording->recorded_by,
            $passed ? 'Uji otomatis lulus' : 'Uji otomatis gagal',
            ($testCase->test_id ?: 'Test Case #'.$testCase->id).': '.Str::limit($run->fresh()->message, 200),
            route('test-cases.automation.show', $testCase)
        );

        return $run->fresh();
    }

    /**
     * Buat atau perbarui temuan otomatis dari run yang gagal (dedup per tanda tangan error).
     */
    private function recordFailureFinding(TestCase $testCase, TestCaseRecording $recording, TestCaseAutomationRun $run): void
    {
        if (! (bool) config('uat.automation_auto_finding', true)) {
            return;
        }

        $message = trim((string) $run->message) ?: 'Uji otomatis gagal.';
        $normalized = strtolower((string) preg_replace('/\d+/', '#', Str::limit($message, 300, '')));
        $signature = sha1($testCase->id.'|'.$normalized);

        $existing = UatFinding::query()
            ->where('test_case_id', $testCase->id)
            ->where('error_signature', $signature)
            ->whereIn('status', UatFinding::OPEN_STATUSES)
            ->first();

        if ($existing) {
            $existing->update([
                'automation_occurrences' => (int) $existing->automation_occurrences + 1,
                'last_seen_at' => now(),
                'actual_result' => Str::limit($message, 2000, ''),
                'environment' => $testCase->environment ?: $existing->environment,
                'build_version' => $testCase->build_version ?: $existing->build_version,
            ]);

            return;
        }

        $title = 'Uji otomatis gagal: '.($testCase->test_id ?: 'Test Case #'.$testCase->id);
        $finding = UatFinding::create([
            'test_case_id' => $testCase->id,
            'test_project_id' => $testCase->test_project_id,
            'title' => Str::limit($title, 255, ''),
            'description' => Str::limit("Gagal pada uji otomatis.\n".$message, 4000, ''),
            'reproduction_steps' => 'Jalankan uji otomatis pada test case ini.',
            'expected_result' => $testCase->expected_result,
            'actual_result' => Str::limit($message, 2000, ''),
            'build_version' => $testCase->build_version,
            'environment' => $testCase->environment,
            'severity' => 'sedang',
            'priority' => 'medium',
            'status' => 'terbuka',
            'source' => 'automation',
            'error_signature' => $signature,
            'automation_occurrences' => 1,
            'last_seen_at' => now(),
            'due_date' => now()->addDays(7)->toDateString(),
            'created_by' => $run->created_by ?? $recording->recorded_by,
            'updated_by' => $run->created_by ?? $recording->recorded_by,
        ]);

        UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_CREATED, null, User::find($finding->created_by));
    }

    /**
     * Normalisasi input array/JSON dari skrip.
     *
     * @return array<int|string, mixed>|null
     */
    private function normalizeJsonArray(mixed $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : null;
        }

        return is_array($value) ? $value : null;
    }

    /**
     * Kirim ringkasan batch selesai ke Slack/Teams dan webhook (bila dikonfigurasi).
     */
    private function notifyBatchCompleted(TestCaseAutomationBatch $batch): void
    {
        if ($batch->summary_sent_at) {
            return;
        }

        $batch->update(['summary_sent_at' => now()]);
        $passedCount = $batch->runs()->where('status', TestCaseAutomationRun::STATUS_PASSED)->count();
        $failedCount = $batch->runs()->where('status', TestCaseAutomationRun::STATUS_FAILED)->count();
        $total = max((int) $batch->total, $passedCount + $failedCount);

        $text = sprintf(
            '[UAT] Uji otomatis massal #%d selesai: %d passed, %d failed dari %d run.%s',
            $batch->id,
            $passedCount,
            $failedCount,
            $total,
            $batch->trigger_ref ? ' Ref: '.$batch->trigger_ref : ''
        );

        app(\App\Services\ChatNotifier::class)->message($text);

        $url = (string) (config('uat.automation_summary_webhook_url') ?: config('uat.webhook_url'));

        if ($url === '') {
            return;
        }

        $payload = [
            'event' => 'automation.batch.completed',
            'batch' => [
                'id' => $batch->id,
                'status' => $batch->status,
                'trigger' => $batch->trigger,
                'trigger_ref' => $batch->trigger_ref,
                'suite_id' => $batch->suite_id,
                'total' => $total,
                'passed' => $passedCount,
                'failed' => $failedCount,
            ],
        ];

        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        try {
            $response = Http::timeout(10)
                ->withHeaders(WebhookSigner::headers($body, 'automation.batch.completed'))
                ->withBody($body, 'application/json')
                ->post($url);

            WebhookLog::create([
                'event' => 'automation.batch.completed',
                'payload' => $payload,
                'url' => $url,
                'subject_type' => 'automation_batch',
                'subject_id' => $batch->id,
                'attempts' => 1,
                'status_code' => $response->status(),
                'success' => $response->successful(),
                'error' => $response->failed() ? Str::limit($response->body(), 500) : null,
            ]);
        } catch (\Throwable $exception) {
            WebhookLog::create([
                'event' => 'automation.batch.completed',
                'payload' => $payload,
                'url' => $url,
                'subject_type' => 'automation_batch',
                'subject_id' => $batch->id,
                'attempts' => 1,
                'success' => false,
                'error' => Str::limit($exception->getMessage(), 500),
            ]);
        }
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
    public function createSchedule(int $intervalMinutes, ?User $user, ?int $projectId = null, ?int $suiteId = null): \App\Models\TestCaseAutomationSchedule
    {
        $interval = max(5, min(10080, $intervalMinutes));

        return \App\Models\TestCaseAutomationSchedule::create([
            'test_project_id' => $projectId,
            'suite_id' => $suiteId,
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
        $runs = $testCase->automationRuns()
            ->where('status', TestCaseAutomationRun::STATUS_RUNNING)
            ->orderBy('id')
            ->get();

        if ($runs->isEmpty()) {
            throw new RuntimeException('Tidak ada uji otomatis yang sedang berjalan.');
        }

        foreach ($runs as $run) {
            $run->update([
                'status' => TestCaseAutomationRun::STATUS_CANCELLED,
                'message' => 'Dibatalkan oleh '.($user?->name ?? 'sistem').'.',
            ]);

            if ($run->batch_id) {
                $batch = $run->batch;
                if ($batch && $batch->isRunning() && ! $batch->runs()->where('status', TestCaseAutomationRun::STATUS_RUNNING)->exists()) {
                    $batch->update(['status' => TestCaseAutomationBatch::STATUS_COMPLETED]);
                    $this->notifyBatchCompleted($batch);
                }
            }
        }

        return $runs->first()->fresh();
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
    /**
     * Ambil token rekaman dari argumen --token=... lalu hitung kunci runner.
     *
     * @param  array<int, string>  $command
     */
    private function runnerKeyFromCommand(array $command): string
    {
        foreach ($command as $argument) {
            if (is_string($argument) && str_starts_with($argument, '--token=')) {
                return AutomationRunnerKey::forRecording(substr($argument, 8));
            }
        }

        return '';
    }

    protected function launch(array $command): void
    {
        $logFile = storage_path('logs/automation.log');
        $descriptors = [
            0 => ['file', DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null', 'r'],
            1 => ['file', $logFile, 'a'],
            2 => ['file', $logFile, 'a'],
        ];

        $env = getenv();
        $env = is_array($env) ? $env : [];
        $env['AUTOMATION_RUNNER_KEY'] = $this->runnerKeyFromCommand($command);

        $process = @proc_open($command, $descriptors, $pipes, base_path(), $env);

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
        $env = is_array($env) ? $env : [];
        $env['AUTOMATION_RUNNER_KEY'] = $this->runnerKeyFromCommand($command);
        $process = @proc_open($command, $descriptors, $pipes, base_path(), $env);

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
