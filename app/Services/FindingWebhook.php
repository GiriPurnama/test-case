<?php

namespace App\Services;

use App\Jobs\SendFindingWebhook;
use App\Models\UatFinding;
use App\Support\WebhookSigner;

class FindingWebhook
{
    /**
     * Kirim notifikasi temuan ke webhook eksternal (jika dikonfigurasi).
     */
    public function notify(UatFinding $finding, string $event): void
    {
        $url = (string) (config('uat.finding_webhook_url') ?: config('uat.webhook_url'));

        if ($url === '') {
            return;
        }

        SendFindingWebhook::dispatch($finding, $event, $url, WebhookSigner::eventId());
    }
}
