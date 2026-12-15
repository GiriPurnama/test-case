<?php

namespace App\Services;

use App\Jobs\SendTestCaseWebhook;
use App\Models\TestCase;
use App\Support\WebhookSigner;

class TestCaseWebhook
{
    /**
     * Kirim notifikasi ke webhook eksternal (jika dikonfigurasi).
     */
    public function notify(TestCase $testCase, string $event): void
    {
        $url = (string) config('uat.webhook_url');

        if ($url === '') {
            return;
        }

        SendTestCaseWebhook::dispatch($testCase, $event, $url, WebhookSigner::eventId());
    }
}
