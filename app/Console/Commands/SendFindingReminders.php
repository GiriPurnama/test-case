<?php

namespace App\Console\Commands;

use App\Mail\FindingReminder;
use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

class SendFindingReminders extends Command
{
    protected $signature = 'uat:finding-reminders
        {--date= : Tanggal acuan (Y-m-d), default hari ini}
        {--days=2 : Kirim untuk temuan yang jatuh tempo dalam N hari ke depan}';

    protected $description = 'Kirim pengingat SLA temuan UAT yang mendekati atau melewati target';

    public function handle(): int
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

        $admins = User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->get();

        $sent = 0;

        $escalateAfter = max(0, (int) config('uat.escalate_after_days', 2));

        foreach ($findings->groupBy('assignee_id') as $assigneeId => $group) {
            $assignee = $assigneeId ? User::find($assigneeId) : null;

            $escalated = $group->contains(fn (UatFinding $finding) => $finding->due_date
                && $finding->due_date->lt($date->copy()->subDays($escalateAfter)));

            $recipients = $assignee?->is_active
                ? collect([$assignee->email])
                : collect();

            if ($escalated) {
                $recipients = $recipients->merge($admins->pluck('email'));
            }

            if ($recipients->isEmpty()) {
                $recipients = $admins->pluck('email');
            }

            $recipients = $recipients->filter()->unique()->values();

            if ($recipients->isEmpty()) {
                continue;
            }

            Mail::to($recipients->all())->send(new FindingReminder($group, $date, $escalated));
            $sent++;
        }

        $this->info("Pengingat temuan dikirim untuk {$findings->count()} temuan ({$sent} email).");

        return self::SUCCESS;
    }
}
