<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestCaseStep extends Model
{
    public const STATUSES = [
        'pending' => 'Belum Dijalankan',
        'passed' => 'Lulus',
        'failed' => 'Gagal',
        'blocked' => 'Terhalang',
        'skipped' => 'Dilewati',
    ];

    protected $fillable = [
        'test_case_id',
        'position',
        'step',
        'expected',
        'status',
        'note',
        'tester_id',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class);
    }

    public function tester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tester_id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }
}
