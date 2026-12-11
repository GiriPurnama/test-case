<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManualGuideExportLog extends Model
{
    public const ACTION_DOWNLOAD = 'download';

    public const ACTION_SHARE = 'share';

    public const ACTION_UNSHARE = 'unshare';

    public const ACTION_SHARE_VIEW = 'share_view';

    public const ACTION_REEXPORT = 'reexport';

    public const ACTION_APPROVE = 'approve';

    protected $fillable = [
        'manual_guide_export_id',
        'user_id',
        'action',
        'ip_address',
    ];

    public function export(): BelongsTo
    {
        return $this->belongsTo(ManualGuideExport::class, 'manual_guide_export_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return match ($this->action) {
            self::ACTION_DOWNLOAD => 'Diunduh',
            self::ACTION_SHARE => 'Link publik dibuat',
            self::ACTION_UNSHARE => 'Link publik dicabut',
            self::ACTION_SHARE_VIEW => 'Link publik dibuka',
            self::ACTION_REEXPORT => 'Dibuat ulang',
            self::ACTION_APPROVE => 'Disetujui',
            default => ucfirst((string) $this->action),
        };
    }
}
