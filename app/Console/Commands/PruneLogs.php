<?php

namespace App\Console\Commands;

use App\Models\TestCaseAutomationBatch;
use App\Models\TestCaseAutomationRun;
use App\Models\WebhookLog;
use Illuminate\Console\Command;

/**
 * Bersihkan data lama: riwayat uji otomatis dan log webhook sesuai masa retensi.
 */
class PruneLogs extends Command
{
    protected $signature = 'uat:prune-logs {--automation-days= : Retensi run otomatis (hari)} {--webhook-days= : Retensi log webhook (hari)}';

    protected $description = 'Bersihkan riwayat uji otomatis dan log webhook yang melewati masa retensi';

    public function handle(): int
    {
        $automationDays = max(1, (int) ($this->option('automation-days') ?: config('uat.automation_retention_days', 90)));
        $webhookDays = max(1, (int) ($this->option('webhook-days') ?: config('uat.webhook_log_retention_days', 30)));

        $runs = TestCaseAutomationRun::query()
            ->where('status', '!=', TestCaseAutomationRun::STATUS_RUNNING)
            ->where('created_at', '<', now()->subDays($automationDays))
            ->delete();

        $batches = TestCaseAutomationBatch::query()
            ->whereDoesntHave('runs')
            ->where('created_at', '<', now()->subDays($automationDays))
            ->delete();

        $logs = WebhookLog::query()
            ->where('created_at', '<', now()->subDays($webhookDays))
            ->delete();

        $this->info("Prune: {$runs} run otomatis, {$batches} batch, {$logs} log webhook dihapus.");

        return self::SUCCESS;
    }
}
