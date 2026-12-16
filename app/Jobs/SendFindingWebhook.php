<?php

namespace App\Jobs;

use App\Models\UatFinding;
use App\Models\WebhookLog;
use App\Support\WebhookSigner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SendFindingWebhook implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * Jaga agar pengiriman ganda untuk temuan yang sama tidak menumpuk.
     */
    public int $uniqueFor = 300;

    public function __construct(
        public UatFinding $finding,
        public string $event,
        public string $url,
        public string $eventId,
    ) {}

    /**
     * Kunci unik: temuan + jenis event.
     */
    public function uniqueId(): string
    {
        return $this->finding->id.'|'.$this->event;
    }

    /**
     * Jeda antar percobaan ulang.
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(): void
    {
        $payload = [
            'event' => $this->event,
            'event_id' => $this->eventId,
            'finding' => [
                'id' => $this->finding->id,
                'title' => $this->finding->title,
                'severity' => $this->finding->severity,
                'priority' => $this->finding->priority,
                'status' => $this->finding->status,
                'test_case_id' => $this->finding->test_case_id,
                'test_id' => $this->finding->testCase?->test_id,
                'assignee_id' => $this->finding->assignee_id,
                'due_date' => $this->finding->due_date?->toDateString(),
                'estimated_mandays' => $this->finding->estimated_mandays,
                'ready_at' => $this->finding->ready_at?->toIso8601String(),
                'closed_at' => $this->finding->closed_at?->toIso8601String(),
                'updated_at' => $this->finding->updated_at?->toIso8601String(),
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
                'subject_type' => 'finding',
                'subject_id' => $this->finding->id,
                'attempts' => max(1, (int) $this->attempts()),
                'status_code' => $response->status(),
                'success' => $response->successful(),
                'error' => $response->failed() ? Str::limit($response->body(), 500) : null,
            ]);
        } catch (\Throwable $exception) {
            WebhookLog::create([
                'event' => $this->event,
                'payload' => $payload,
                'url' => $this->url,
                'subject_type' => 'finding',
                'subject_id' => $this->finding->id,
                'attempts' => max(1, (int) $this->attempts()),
                'success' => false,
                'error' => Str::limit($exception->getMessage(), 500),
            ]);
            throw $exception;
        }

        if ($response->failed()) {
            Log::warning('Webhook temuan ditolak: '.$response->status(), [
                'url' => $this->url,
                'event_id' => $this->eventId,
            ]);

            $response->throw();
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('Webhook temuan gagal setelah percobaan ulang: '.$exception->getMessage(), [
            'url' => $this->url,
            'event_id' => $this->eventId,
        ]);
    }
}
