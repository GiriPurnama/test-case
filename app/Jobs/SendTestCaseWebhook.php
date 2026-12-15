<?php

namespace App\Jobs;

use App\Models\TestCase;
use App\Support\WebhookSigner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendTestCaseWebhook implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * Jaga agar pengiriman ganda untuk test case yang sama tidak menumpuk.
     */
    public int $uniqueFor = 300;

    public function __construct(
        public TestCase $testCase,
        public string $event,
        public string $url,
        public string $eventId,
    ) {}

    /**
     * Kunci unik: test case + jenis event.
     */
    public function uniqueId(): string
    {
        return $this->testCase->id.'|'.$this->event;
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
            'test_case' => [
                'id' => $this->testCase->id,
                'no' => $this->testCase->no,
                'test_id' => $this->testCase->test_id,
                'module' => $this->testCase->module,
                'type' => $this->testCase->type,
                'result' => $this->testCase->result,
                'tester_name' => $this->testCase->tester_name,
                'test_date' => $this->testCase->test_date?->toDateString(),
                'actual_result' => $this->testCase->actual_result,
            ],
        ];

        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $response = Http::timeout(10)
            ->withHeaders(WebhookSigner::headers($body, $this->event, $this->eventId))
            ->withBody($body, 'application/json')
            ->post($this->url);

        if ($response->failed()) {
            Log::warning('Webhook UAT ditolak: '.$response->status(), [
                'url' => $this->url,
                'event_id' => $this->eventId,
            ]);

            $response->throw();
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('Webhook UAT gagal setelah percobaan ulang: '.$exception->getMessage(), [
            'url' => $this->url,
            'event_id' => $this->eventId,
        ]);
    }
}
