<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
        'checks',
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
            'checks' => 'array',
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
    public function resolvePlaceholders(?string $value): ?string
    {
        if ($value === null || ! str_contains($value, '{{')) {
            return $value;
        }

        $data = $this->testDataArray();

        return (string) preg_replace_callback('/\{\{\s*([\w.\-]+)\s*\}\}/', function ($match) use ($data) {
            return array_key_exists($match[1], $data) ? $data[$match[1]] : $match[0];
        }, $value);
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
}
