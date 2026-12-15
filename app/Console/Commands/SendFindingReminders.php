<?php

namespace App\Console\Commands;

use App\Mail\FindingReminder;
use App\Models\UatFinding;
use App\Services\NotificationService;
use App\Support\EscalationPolicy;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendFindingReminders extends Command
{
    protected $signature = 'uat:finding-reminders
        {--date= : Tanggal acuan (Y-m-d), default hari ini}
        {--days=2 : Kirim untuk temuan yang jatuh tempo dalam N hari ke depan}';

    protected $description = 'Kirim pengingat SLA temuan UAT yang mendekati atau melewati target';

    public function handle(NotificationService $notifications): int
    {
        try {
            $date = $this->option('date')
                ? Carbon::parse((string) $this->option('date'))->startOfDay()
                : Carbon::today();
        } catch (\Throwable) {
            $this->error('Format tanggal tidak valid. Gunakan Y-m-d.');

            return self::FAILURE;
        }

        $threshold = $date->copy()->addDays(max(0, (int) $this->option('days')));

        $findings = UatFinding::query()
            ->open()
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', $threshold->toDateString())
            ->with(['assignee', 'testCase', 'project'])
            ->orderBy('due_date')
            ->get();

        if ($findings->isEmpty()) {
            $this->info('Tidak ada temuan yang mendekati atau melewati target.');

            return self::SUCCESS;
        }

        $sent = 0;

        foreach ($findings->groupBy('assignee_id') as $group) {
            $recipients = $group
                ->flatMap(fn (UatFinding $finding) => EscalationPolicy::recipients($finding, $date))
                ->unique('id')
                ->values();

            if ($recipients->isEmpty()) {
                continue;
            }

            $escalateAfterDays = max(0, (int) config('uat.escalate_after_days', 2));

            $escalated = $group->contains(fn (UatFinding $finding) => $finding->due_date
                && $finding->due_date->lt($date->copy()->subDays($escalateAfterDays)));

            $notifications->notifyMany(
                $recipients,
                'digest',
                'Pengingat SLA temuan UAT',
                $group->count().' temuan mendekati atau melewati target.',
                route('findings.index', ['status' => 'terbuka']),
                new FindingReminder($group, $date, $escalated),
            );

            $sent++;
        }

        $this->info("Pengingat temuan dikirim untuk {$findings->count()} temuan ({$sent} grup).");

        return self::SUCCESS;
    }
}
