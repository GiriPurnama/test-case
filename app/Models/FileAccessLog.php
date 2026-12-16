<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class FileAccessLog extends Model
{
    public const ACTION_DOWNLOAD = 'download';

    public const ACTION_PREVIEW = 'preview';

    public const ACTION_UPLOAD = 'upload';

    public const ACTION_DELETE = 'delete';

    public const ACTIONS = [
        self::ACTION_DOWNLOAD => 'Unduh',
        self::ACTION_PREVIEW => 'Pratinjau',
        self::ACTION_UPLOAD => 'Unggah',
        self::ACTION_DELETE => 'Hapus',
    ];

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'fileable_type',
        'fileable_id',
        'file_name',
        'action',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fileable(): MorphTo
    {
        return $this->morphTo();
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? ucfirst((string) $this->action);
    }
}
