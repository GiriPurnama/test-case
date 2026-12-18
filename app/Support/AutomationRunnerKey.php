<?php

namespace App\Support;

/**
 * Kunci turunan untuk membuktikan bahwa permintaan ke endpoint rekaman
 * berasal dari skrip runner yang dijalankan server. Kunci dihitung dari
 * token rekaman dan APP_KEY, lalu dikirim ulang lewat header
 * X-Automation-Key. Tanpa kunci ini, nilai rahasia langkah disamarkan.
 */
class AutomationRunnerKey
{
    public static function forRecording(string $token): string
    {
        return hash_hmac('sha256', 'automation-runner:'.$token, (string) config('app.key'));
    }
}
