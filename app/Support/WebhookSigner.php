<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Penanda tangan webhook (HMAC-SHA256) dan identifier event.
 *
 * Header yang dikirim:
 * - X-Uat-Event-Id  : id unik event (dipakai penerima untuk deduplikasi)
 * - X-Uat-Event     : nama event
 * - X-Uat-Signature : sha256=<hmac body>
 */
class WebhookSigner
{
    /**
     * Rahasia penandatangan dari konfigurasi.
     */
    public static function secret(): ?string
    {
        $secret = config('uat.webhook_secret');

        return is_string($secret) && $secret !== '' ? $secret : null;
    }

    /**
     * Identitas event unik agar penerima dapat mengabaikan kiriman ulang.
     */
    public static function eventId(): string
    {
        return (string) Str::uuid();
    }

    /**
     * Tanda tangan HMAC atas isi payload.
     */
    public static function signature(string $body, ?string $secret = null): ?string
    {
        $secret ??= self::secret();

        if ($secret === null) {
            return null;
        }

        return 'sha256='.hash_hmac('sha256', $body, $secret);
    }

    /**
     * Header standar untuk pengiriman webhook.
     *
     * @return array<string, string>
     */
    public static function headers(string $body, string $event, ?string $eventId = null): array
    {
        $headers = [
            'X-Uat-Event' => $event,
            'X-Uat-Event-Id' => $eventId ?? self::eventId(),
        ];

        $signature = self::signature($body);

        if ($signature !== null) {
            $headers['X-Uat-Signature'] = $signature;
        }

        return $headers;
    }
}
