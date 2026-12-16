<?php

namespace App\Console\Commands;

use App\Models\UatFinding;
use App\Models\TestCase;
use App\Services\FindingWebhook;
use App\Services\TestCaseWebhook;
use Illuminate\Console\Command;
use App\Models\WebhookLog;

class RetryFailedWebhooks extends Command
{
    protected $signature = 'uat:retry-webhooks {--hours=24 : Rentang waktu log gagal yang dicoba ulang}';

    protected $description = 'Jadwalkan ulang pengiriman webhook yang gagal';

    public function handle(TestCaseWebhook $caseWebhook, FindingWebhook $findingWebhook): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $logs = WebhookLog::query()
            ->where('success', false)
            ->where('created_at', '>=', now()->subHours($hours))
            ->where('updated_at', '<=', now()->subMinutes(15))
            ->latest()
            ->limit(50)
            ->get();

        $count = 0;
        foreach ($logs as $log) {
            $log->touch();
            if ($log->subject_type === 'test_case') {
                $case = TestCase::query()->withTrashed()->find($log->subject_id);
                if ($case) {
                    $caseWebhook->notify($case, (string) ($log->event ?: 'test_case.updated'));
                    $count++;
                }
            } elseif ($log->subject_type === 'finding') {
                $finding = UatFinding::query()->withTrashed()->find($log->subject_id);
                if ($finding) {
                    $findingWebhook->notify($finding, (string) ($log->event ?: 'finding.updated'));
                    $count++;
                }
            }
        }

        $this->info("{$count} webhook gagal dijadwalkan ulang.");

        return self::SUCCESS;
    }
}
