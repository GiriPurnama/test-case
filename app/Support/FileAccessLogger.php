<?php

namespace App\Support;

use App\Models\FileAccessLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class FileAccessLogger
{
    public static function log(Model $fileable, string $action, ?string $fileName = null, ?Request $request = null): void
    {
        $request = $request ?? request();

        FileAccessLog::create([
            'user_id' => $request?->user()?->id,
            'fileable_type' => $fileable::class,
            'fileable_id' => $fileable->getKey(),
            'file_name' => $fileName,
            'action' => $action,
            'ip_address' => $request?->ip(),
            'user_agent' => mb_substr((string) $request?->userAgent(), 0, 500),
            'created_at' => now(),
        ]);
    }
}
