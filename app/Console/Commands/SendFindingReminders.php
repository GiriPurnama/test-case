<?php

namespace App\Console\Commands;

use App\Models\UatFinding;
use App\Models\User;
use App\Services\NotificationService;
use App\Support\EscalationPolicy;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendFindingReminders extends Command
{
    protected $signature = 'uat:finding-reminders
        {--date= : Tanggal acuan (Y-m-d), default hari ini}
        {--days=2 : Kirim untuk temuan yang jatuh tempo dalam N hari ke depan}';

    protected $description = 'Kirim pengingat SLA temuan UAT yang mendekati atau melewati target, beserta eskalasi ke lead proyek';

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
        $escalateAfterDays = max(0, (int) config('uat.escalate_after_days', 2));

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

        $reminded = 0;
        $escalated = 0;

        foreach ($findings as $finding) {
            $isOverdue = $finding->due_date->lt($date);
            $overdueDays = $isOverdue ? (int) $finding->due_date->diffInDays($date) : 0;

            if (! $isOverdue) {
                continue;
            }

            // 1) Pengingat ke assignee (maksimal sekali per hari).
            $alreadyRemindedToday = $finding->sla_reminded_at
                && $finding->sla_reminded_at->copy()->startOfDay()->equalTo($date);

            if (! $alreadyRemindedToday && $finding->assignee) {
                $notifications->notify(
                    $finding->assignee,
                    'sla_reminder',
                    'Temuan melewati target: '.$finding->title,
                    'Terlambat '.$overdueDays.' hari dari target '.$finding->due_date->format('d/m/Y').'. Segera tindak lanjuti.',
                    route('findings.show', $finding),
                );

                $finding->forceFill(['sla_reminded_at' => now()])->saveQuietly();
                $reminded++;
            }

            // 2) Eskalasi ke lead proyek dan admin setelah melewati batas eskalasi.
            if ($overdueDays > $escalateAfterDays && ! $finding->sla_escalated_at) {
                $admins = User::query()->where('role', User::ROLE_ADMIN)->where('is_active', true)->get();
                $recipients = EscalationPolicy::projectLeads($finding)->merge($admins)->unique('id')->values();

                if ($recipients->isNotEmpty()) {
                    $notifications->notifyMany(
                        $recipients,
                        'sla_escalation',
                        'Eskalasi SLA: '.$finding->title,
                        'Temuan terlambat '.$overdueDays.' hari (target '.$finding->due_date->format('d/m/Y').'). PIC: '.($finding->assignee?->name ?? '-').'.',
                        route('findings.show', $finding),
                    );

                    $finding->forceFill(['sla_escalated_at' => now()])->saveQuietly();
                    $escalated++;
                }
            }
        }

        $this->info("Pengingat SLA dikirim untuk {$findings->count()} temuan ({$reminded} pengingat, {$escalated} eskalasi).");

        return self::SUCCESS;
    }
}
