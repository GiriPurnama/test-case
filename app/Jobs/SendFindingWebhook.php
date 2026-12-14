<?php

namespace App\Jobs;

use App\Models\UatFinding;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendFindingWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public UatFinding $finding,
        public string $event,
        public string $url,
    ) {}

    public function handle(): void
    {
        $payload = [
            'event' => $this->event,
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

        try {
            $response = Http::timeout(10)->post($this->url, $payload);

            if ($response->failed()) {
                Log::warning('Webhook temuan ditolak: '.$response->status(), ['url' => $this->url]);
            }
        } catch (\Throwable $exception) {
            Log::warning('Webhook temuan gagal: '.$exception->getMessage(), ['url' => $this->url]);
        }
    }
}
