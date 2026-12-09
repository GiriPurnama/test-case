<?php

namespace App\Jobs;

use App\Models\TestCase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendTestCaseWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public TestCase $testCase,
        public string $event,
        public string $url,
    ) {}

    public function handle(): void
    {
        $payload = [
            'event' => $this->event,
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

        try {
            $response = Http::timeout(10)->post($this->url, $payload);

            if ($response->failed()) {
                Log::warning('Webhook UAT ditolak: '.$response->status(), ['url' => $this->url]);
            }
        } catch (\Throwable $exception) {
            Log::warning('Webhook UAT gagal: '.$exception->getMessage(), ['url' => $this->url]);
        }
    }
}
