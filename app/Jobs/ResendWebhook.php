<?php

namespace App\Jobs;

use App\Models\WebhookLog;
use App\Support\WebhookSigner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Kirim ulang webhook memakai payload asli yang tersimpan di log.
 */
class ResendWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public WebhookLog $log) {}

    public function handle(): void
    {
        $payload = is_array($this->log->payload) ? $this->log->payload : null;

        if (! $payload) {
            return;
        }

        $event = (string) ($this->log->event ?: ($payload['event'] ?? 'webhook'));
        $eventId = (string) ($payload['event_id'] ?? WebhookSigner::eventId());
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $this->log->increment('attempts');

        try {
            $response = Http::timeout(10)
                ->withHeaders(WebhookSigner::headers($body, $event, $eventId))
                ->withBody($body, 'application/json')
                ->post($this->log->url);

            $this->log->update([
                'status_code' => $response->status(),
                'success' => $response->successful(),
                'error' => $response->failed() ? Str::limit($response->body(), 500) : null,
            ]);
        } catch (\Throwable $exception) {
            $this->log->update([
                'success' => false,
                'error' => Str::limit($exception->getMessage(), 500),
            ]);
        }
    }
}
