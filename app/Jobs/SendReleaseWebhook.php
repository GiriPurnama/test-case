<?php

namespace App\Jobs;

use App\Models\Release;
use App\Models\WebhookLog;
use App\Support\WebhookSigner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SendReleaseWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public Release $release,
        public string $event,
        public string $url,
        public string $eventId,
    ) {}

    public function handle(): void
    {
        $payload = [
            'event' => $this->event,
            'event_id' => $this->eventId,
            'release' => [
                'id' => $this->release->id,
                'project_id' => $this->release->test_project_id,
                'name' => $this->release->name,
                'version' => $this->release->version,
                'environment' => $this->release->environment,
                'status' => $this->release->status,
                'released_at' => $this->release->released_at?->toIso8601String(),
                'gate_snapshot' => $this->release->gate_snapshot,
            ],
        ];

        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        try {
            $response = Http::timeout(10)
                ->withHeaders(WebhookSigner::headers($body, $this->event, $this->eventId))
                ->withBody($body, 'application/json')
                ->post($this->url);

            WebhookLog::create([
                'event' => $this->event,
                'payload' => $payload,
                'url' => $this->url,
                'subject_type' => 'release',
                'subject_id' => $this->release->id,
                'attempts' => max(1, (int) $this->attempts()),
                'status_code' => $response->status(),
                'success' => $response->successful(),
                'error' => $response->failed() ? Str::limit($response->body(), 500) : null,
            ]);

            $response->throw();
        } catch (\Throwable $exception) {
            WebhookLog::create([
                'event' => $this->event,
                'payload' => $payload,
                'url' => $this->url,
                'subject_type' => 'release',
                'subject_id' => $this->release->id,
                'attempts' => max(1, (int) $this->attempts()),
                'success' => false,
                'error' => Str::limit($exception->getMessage(), 500),
            ]);

            throw $exception;
        }
    }
}
