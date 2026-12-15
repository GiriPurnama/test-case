<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
        'status',
        'error',
        'recorded_by',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'steps' => 'array',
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

            return $step;
        }, $this->rawSteps());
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
