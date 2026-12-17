<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

class TestCaseRecording extends Model
{
    public const STATUS_RECORDING = 'recording';

    public const STATUS_RECORDED = 'recorded';

    public const STATUS_FAILED = 'failed';

    public const SECRET_MASK = '••••••';

    protected $fillable = [
        'test_case_id',
        'token',
        'start_url',
        'expected_text',
        'expected_url',
        'expected_selector',
        'expected_value_selector',
        'expected_value',
        'steps',
        'test_data',
        'datasets',
        'checks',
        'max_retries',
        'quarantined',
        'visual_enabled',
        'visual_threshold',
        'baseline_path',
        'baseline_hash',
        'baseline_at',
        'accessibility_enabled',
        'video_enabled',
        'browsers',
        'viewports',
        'network_mocks',
        'performance_enabled',
        'step_duration_threshold_ms',
        'run_duration_threshold_ms',
        'self_healing',
        'security_enabled',
        'status',
        'error',
        'recorded_by',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'steps' => 'array',
            'test_data' => 'array',
            'datasets' => 'array',
            'checks' => 'array',
            'max_retries' => 'integer',
            'quarantined' => 'boolean',
            'visual_enabled' => 'boolean',
            'visual_threshold' => 'float',
            'baseline_at' => 'datetime',
            'accessibility_enabled' => 'boolean',
            'video_enabled' => 'boolean',
            'browsers' => 'array',
            'viewports' => 'array',
            'network_mocks' => 'array',
            'performance_enabled' => 'boolean',
            'step_duration_threshold_ms' => 'integer',
            'run_duration_threshold_ms' => 'integer',
            'self_healing' => 'boolean',
            'security_enabled' => 'boolean',
            'recorded_at' => 'datetime',
        ];
    }

    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(TestCaseRecordingVersion::class, 'recording_id')->orderByDesc('id');
    }

    public function suites(): BelongsToMany
    {
        return $this->belongsToMany(
            AutomationSuite::class,
            'automation_suite_recording',
            'recording_id',
            'automation_suite_id'
        )->withTimestamps();
    }

    /**
     * Daftar data uji (data-driven) siap pakai: nilai sensitif didekripsi.
     *
     * @return array<int, array{name: string, values: array<string, string>}>
     */
    public function datasetsArray(): array
    {
        $rows = is_array($this->datasets) ? $this->datasets : [];
        $result = [];
        foreach (array_values($rows) as $index => $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            $values = [];
            foreach ((array) ($row['values'] ?? []) as $key => $value) {
                if (! is_string($key) || $key === '') {
                    continue;
                }
                $raw = is_scalar($value) ? (string) $value : '';
                if (str_starts_with($raw, 'enc:')) {
                    try {
                        $raw = Crypt::decryptString(substr($raw, 4));
                    } catch (DecryptException) {
                        $raw = '';
                    }
                }
                $values[$key] = $raw;
            }
            $result[] = [
                'name' => $name !== '' ? $name : 'Data '.($index + 1),
                'values' => $values,
            ];
        }

        return $result;
    }

    /**
     * Normalisasi dataset: nama diisi, nilai sensitif dienkripsi.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array{name: string, values: array<string, string>}>
     */
    public static function normalizeDatasets(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            if (! is_array($row) || count($result) >= 50) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            $values = self::normalizeTestData((array) ($row['values'] ?? []));
            if ($values === []) {
                continue;
            }
            $result[] = [
                'name' => $name !== '' ? $name : 'Data '.(count($result) + 1),
                'values' => $values,
            ];
        }

        return $result;
    }

    /**
     * Nilai data uji gabungan (data tunggal + baris dataset) untuk placeholder.
     *
     * @return array<string, string>
     */
    public function testDataForDataset(?int $index): array
    {
        $data = $this->testDataArray();

        if ($index === null) {
            return $data;
        }

        $rows = $this->datasetsArray();
        $row = $rows[$index] ?? null;

        return $row ? array_merge($data, $row['values']) : $data;
    }

    /**
     * Data uji berbentuk pasangan kunci-nilai.
     *
     * @return array<string, string>
     */
    public function testDataArray(): array
    {
        $data = is_array($this->test_data) ? $this->test_data : [];
        $result = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && $key !== '') {
                $raw = is_scalar($value) ? (string) $value : '';
                if (str_starts_with($raw, 'enc:')) {
                    try {
                        $raw = Crypt::decryptString(substr($raw, 4));
                    } catch (DecryptException) {
                        $raw = '';
                    }
                }
                $result[$key] = $raw;
            }
        }

        return $result;
    }

    /**
     * Daftar pengecekan tambahan.
     *
     * @return array<int, array<string, mixed>>
     */
    public function checksArray(): array
    {
        return is_array($this->checks) ? array_values($this->checks) : [];
    }

    /**
     * Ganti placeholder {{nama}} dengan nilai dari data uji.
     */
    public function resolvePlaceholders(?string $value, ?array $data = null): ?string
    {
        if ($value === null || ! str_contains($value, '{{')) {
            return $value;
        }

        $data ??= $this->testDataArray();

        return (string) preg_replace_callback('/\{\{\s*([\w.\-]+)\s*\}\}/', function ($match) use ($data) {
            return array_key_exists($match[1], $data) ? $data[$match[1]] : $match[0];
        }, $value);
    }

    /**
     * Jumlah percobaan ulang otomatis efektif (rekaman menimpa konfigurasi).
     */
    public function effectiveRetryCount(): int
    {
        $value = $this->max_retries !== null
            ? (int) $this->max_retries
            : (int) config('uat.automation_retry_count', 0);

        return max(0, min(5, $value));
    }

    /**
     * Langkah apa adanya dari database (nilai rahasia masih terenkripsi).
     *
     * @return array<int, array<string, mixed>>
     */
    public function rawSteps(): array
    {
        return is_array($this->steps) ? array_values($this->steps) : [];
    }

    /**
     * Langkah siap dijalankan: nilai rahasia didekripsi.
     *
     * @return array<int, array<string, mixed>>
     */
    public function stepList(): array
    {
        return array_map(function (array $step) {
            if (! empty($step['secret']) && isset($step['value']) && $step['value'] !== '') {
                $step['value'] = self::revealValue((string) $step['value']);
            }

            return $step;
        }, $this->rawSteps());
    }

    /**
     * Langkah untuk ditampilkan di halaman: nilai rahasia disamarkan.
     *
     * @return array<int, array<string, mixed>>
     */
    public function displaySteps(): array
    {
        return array_map(function (array $step) {
            if (! empty($step['secret'])) {
                $step['value'] = $step['value'] !== null && $step['value'] !== '' ? self::SECRET_MASK : '';
            }
            $step['description'] = self::describeStep($step);

            return $step;
        }, $this->rawSteps());
    }

    /**
     * Deskripsi langkah yang mudah dibaca manusia.
     *
     * @param  array<string, mixed>  $step
     */
    public static function describeStep(array $step): string
    {
        $action = (string) ($step['action'] ?? '');
        $selector = (string) ($step['selector'] ?? '');
        $label = trim((string) ($step['text'] ?? ''));

        if ($label === '' && $selector !== '') {
            if (preg_match('/:has-text\("([^"]+)"\)/', $selector, $match) === 1) {
                $label = $match[1];
            } else {
                $label = self::readableSelector($selector);
            }
        }

        return match ($action) {
            'click' => $label !== '' ? 'Klik '.$label : 'Klik elemen',
            'fill' => $label !== '' ? 'Isi '.$label : 'Isi kolom',
            'select' => $label !== '' ? 'Pilih '.$label : 'Pilih opsi',
            'check' => $label !== '' ? 'Centang '.$label : 'Centang kotak',
            'uncheck' => $label !== '' ? 'Batal centang '.$label : 'Batal centang kotak',
            'press' => 'Tekan '.((string) ($step['key'] ?? 'Enter')),
            'wait' => 'Tunggu '.((string) ($step['value'] ?? '0')).' ms',
            default => $action !== '' ? ucfirst($action) : 'Langkah',
        };
    }

    private static function readableSelector(string $selector): string
    {
        $part = preg_replace('/\[.*$/', '', $selector) ?? $selector;
        $segments = preg_split('/[\s>#.]+/', $part) ?: [];
        $segments = array_values(array_filter($segments, fn ($segment) => $segment !== '' && ! in_array($segment, ['input', 'button', 'select', 'textarea', 'a', 'div', 'span'], true)));

        if ($segments !== []) {
            return ucwords(str_replace(['-', '_'], ' ', (string) end($segments)));
        }

        return (string) str_replace(['#', '.', '[', ']', '"', ':'], ' ', $selector);
    }

    /**
     * Data uji apa adanya dari database (nilai sensitif masih berprefix "enc:").
     *
     * @return array<string, string>
     */
    public function rawTestData(): array
    {
        $data = is_array($this->test_data) ? $this->test_data : [];
        $result = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && $key !== '') {
                $result[$key] = is_scalar($value) ? (string) $value : '';
            }
        }

        return $result;
    }

    /**
     * Normalisasi data uji: nilai sensitif tanpa prefix "enc:" dienkripsi.
     * Dipakai saat memulihkan snapshot versi lama agar rahasia tidak tersimpan polos.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public static function normalizeTestData(array $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            if (! is_string($key) || $key === '') {
                continue;
            }
            $raw = is_scalar($value) ? (string) $value : '';
            if (
                preg_match('/pass|secret|token|pin|sandi|key/i', $key) === 1
                && $raw !== ''
                && ! str_starts_with($raw, 'enc:')
            ) {
                $raw = 'enc:'.Crypt::encryptString($raw);
            }
            $result[$key] = $raw;
        }

        return $result;
    }

    public static function encryptValue(string $value): string
    {
        return Crypt::encryptString($value);
    }

    public static function revealValue(string $value): string
    {
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return $value;
        }
    }

    public function isRecording(): bool
    {
        return $this->status === self::STATUS_RECORDING;
    }

    public function isRecorded(): bool
    {
        return $this->status === self::STATUS_RECORDED && $this->rawSteps() !== [];
    }

    /**
     * Daftar label dataset (kosong bila rekaman tidak memakai data-driven).
     *
     * @return array<int, string>
     */
    public function datasetLabels(): array
    {
        return array_map(fn (array $row) => (string) $row['name'], $this->datasetsArray());
    }

    /**
     * Kombinasi browser x viewport yang dipilih (kosong = satu kombinasi bawaan).
     *
     * @return array<int, array{browser: string, viewport: string}>
     */
    public function browserMatrix(): array
    {
        $browsers = array_values(array_filter((array) ($this->browsers ?? []), fn ($b) => in_array($b, ['chromium', 'firefox', 'webkit'], true)));
        $viewports = array_values(array_filter((array) ($this->viewports ?? []), fn ($v) => in_array($v, ['desktop', 'tablet', 'mobile'], true)));

        if ($browsers === [] && $viewports === []) {
            return [];
        }

        $browsers = $browsers === [] ? ['chromium'] : $browsers;
        $viewports = $viewports === [] ? ['desktop'] : $viewports;

        $matrix = [];
        foreach ($browsers as $browser) {
            foreach ($viewports as $viewport) {
                $matrix[] = ['browser' => $browser, 'viewport' => $viewport];
            }
        }

        return $matrix;
    }

    /**
     * Aturan mock jaringan siap pakai.
     *
     * @return array<int, array{method: ?string, pattern: string, status: int, body: string, content_type: string}>
     */
    public function networkMocksArray(): array
    {
        $result = [];
        foreach ((array) ($this->network_mocks ?? []) as $mock) {
            if (! is_array($mock) || empty($mock['pattern'])) {
                continue;
            }
            $result[] = [
                'method' => ! empty($mock['method']) ? strtoupper((string) $mock['method']) : null,
                'pattern' => (string) $mock['pattern'],
                'status' => max(100, min(599, (int) ($mock['status'] ?? 200))),
                'body' => (string) ($mock['body'] ?? ''),
                'content_type' => (string) ($mock['content_type'] ?? 'application/json'),
            ];
        }

        return $result;
    }

    public function visualBaselineHistories(): HasMany
    {
        return $this->hasMany(\App\Models\VisualBaselineHistory::class, 'recording_id')->orderByDesc('id');
    }
}
