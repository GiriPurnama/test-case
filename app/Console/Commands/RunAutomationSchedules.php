<?php

namespace App\Console\Commands;

use App\Models\TestCaseAutomationSchedule;
use App\Services\TestCaseAutomationService;
use Illuminate\Console\Command;
use RuntimeException;

class RunAutomationSchedules extends Command
{
    protected $signature = 'automation:run-schedules';

    protected $description = 'Jalankan uji otomatis massal sesuai jadwal yang aktif';

    public function handle(TestCaseAutomationService $automation): int
    {
        $schedules = TestCaseAutomationSchedule::query()
            ->where('enabled', true)
            ->where(function ($query) {
                $query->whereNull('next_run_at')->orWhere('next_run_at', '<=', now());
            })
            ->with('creator')
            ->get();

        if ($schedules->isEmpty()) {
            $this->info('Tidak ada jadwal uji massal yang jatuh tempo.');

            return self::SUCCESS;
        }

        foreach ($schedules as $schedule) {
            $next = now()->addMinutes(max(5, (int) $schedule->interval_minutes));

            try {
                $batch = $automation->startBatch($schedule->creator, $schedule->test_project_id, null, $schedule->suite_id, null, 'schedule');
                $schedule->update(['last_run_at' => now(), 'next_run_at' => $next]);
                $this->info("Jadwal #{$schedule->id}: batch #{$batch->id} dijalankan ({$batch->total} test case).");
            } catch (RuntimeException $e) {
                $schedule->update(['next_run_at' => $next]);
                $this->warn("Jadwal #{$schedule->id} dilewati: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
