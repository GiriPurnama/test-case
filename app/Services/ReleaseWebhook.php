<?php

namespace App\Services;

use App\Jobs\SendReleaseWebhook;
use App\Models\Release;
use App\Support\WebhookSigner;

class ReleaseWebhook
{
    public function notify(Release $release, string $event): void
    {
        $url = (string) config('uat.webhook_url');

        if ($url === '') {
            return;
        }

        SendReleaseWebhook::dispatch($release, $event, $url, WebhookSigner::eventId());
    }
}
