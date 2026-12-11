<?php

namespace App\Services;

use App\Models\ManualGuideExport;
use App\Models\UatFinding;
use Illuminate\Support\Facades\Http;

class ChatNotifier
{
    public function criticalFinding(UatFinding $finding): void
    {
        $this->message(sprintf(
            "[UAT] Temuan %s: %s\nModul: %s\nPIC: %s\n%s",
            $finding->severityLabel(),
            $finding->title,
            $finding->testCase?->module ?: '-',
            $finding->assignee?->name ?: 'Belum ditentukan',
            route('findings.show', $finding),
        ));
    }

    public function guideApproved(ManualGuideExport $export): void
    {
        $this->message(sprintf(
            "[UAT] Manual Guide disetujui: %s (versi %s)\n%s",
            $export->title,
            $export->version ?: '-',
            route('manual-guide.history'),
        ));
    }

    public function message(string $text): void
    {
        foreach (['uat.slack_webhook_url', 'uat.teams_webhook_url'] as $configKey) {
            $url = (string) config($configKey);

            if ($url === '') {
                continue;
            }

            try {
                Http::timeout(10)->post($url, ['text' => $text])->throw();
            } catch (\Throwable) {
                // Notifikasi chat tidak boleh menggagalkan aksi utama.
            }
        }
    }
}
