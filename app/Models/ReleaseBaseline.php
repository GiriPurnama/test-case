<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReleaseBaseline extends Model
{
    protected $fillable = [
        'release_id',
        'test_case_id',
        'test_id',
        'module',
        'function_name',
        'result',
        'version',
        'approval_status',
        'snapshot',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'version' => 'integer',
        ];
    }

    public function release(): BelongsTo
    {
        return $this->belongsTo(Release::class);
    }

    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class)->withTrashed();
    }
}
