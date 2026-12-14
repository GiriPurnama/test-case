<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestCaseEvidence extends Model
{
    protected $table = 'test_case_evidence';

    protected $fillable = [
        'test_case_id',
        'path',
        'original_name',
        'mime_type',
        'size',
        'guide_order',
        'guide_caption',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'guide_order' => 'integer',
        ];
    }

    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function extension(): string
    {
        return strtolower(pathinfo($this->original_name ?: $this->path, PATHINFO_EXTENSION));
    }

    public function isImage(): bool
    {
        return in_array($this->extension(), ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
    }

    public function isPdf(): bool
    {
        return $this->extension() === 'pdf';
    }

    public function isVideo(): bool
    {
        return in_array($this->extension(), ['webm', 'mp4'], true);
    }

    public function isPreviewable(): bool
    {
        return $this->isImage() || $this->isPdf() || $this->isVideo();
    }

    public function humanSize(): string
    {
        if (! $this->size) {
            return '—';
        }

        return $this->size >= 1048576
            ? number_format($this->size / 1048576, 1, ',', '.').' MB'
            : number_format(max(1, (int) round($this->size / 1024)), 0, ',', '.').' KB';
    }
}
