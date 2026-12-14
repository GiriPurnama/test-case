<?php

namespace App\Console\Commands;

use App\Models\UatFinding;
use App\Services\FindingReviewNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendReadyForTestReminders extends Command
{
    protected $signature = 'uat:ready-for-test-reminders
        {--hours=24 : Umur minimum menunggu verifikasi (jam)}
        {--escalate-hours=72 : Umur sebelum eskalasi ke admin (jam)}';

    protected $description = 'Kirim pengingat dan eskalasi untuk temuan yang menunggu verifikasi ulang (Siap Diuji)';

    public function handle(FindingReviewNotifier $notifier): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $escalateHours = max($hours, (int) $this->option('escalate-hours'));

        $threshold = Carbon::now()->subHours($hours);

        $findings = UatFinding::query()
            ->where('status', 'siap_uji')
            ->whereNotNull('ready_at')
            ->where('ready_at', '<=', $threshold)
            ->with(['assignee', 'testCase', 'project'])
            ->orderBy('ready_at')
            ->get();

        if ($findings->isEmpty()) {
            $this->info('Tidak ada temuan yang menunggu verifikasi ulang.');

            return self::SUCCESS;
        }

        $reminded = 0;
        $escalated = 0;

        foreach ($findings as $finding) {
            $reminded += $notifier->remind($finding);

            $waitingHours = (int) $finding->ready_at->diffInHours(Carbon::now());

            if ($waitingHours >= $escalateHours && ! $notifier->hasEscalation($finding)) {
                $escalated += $notifier->escalate($finding);
            }
        }

        $this->info("Pengingat verifikasi ulang dikirim untuk {$findings->count()} temuan ({$reminded} penerima, {$escalated} eskalasi).");

        return self::SUCCESS;
    }
}
