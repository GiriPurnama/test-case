<?php

namespace App\Console\Commands;

use App\Models\TestCaseAutomationBatch;
use App\Models\TestCaseAutomationRun;
use App\Models\TestCaseRecording;
use Illuminate\Console\Command;

/**
 * Tutup run/rekaman otomatis yang macet (mis. proses Node mati mendadak)
 * agar tidak menggantung berstatus running/recording selamanya.
 */
class RunAutomationWatchdog extends Command
{
    protected $signature = 'automation:watchdog {--run-timeout= : Batas waktu run (menit)} {--recording-timeout= : Batas waktu rekaman (menit)}';

    protected $description = 'Tutup uji otomatis dan rekaman yang macet karena melewati batas waktu';

    public function handle(): int
    {
        $runTimeout = max(1, (int) ($this->option('run-timeout') ?: config('uat.automation_run_timeout_minutes', 15)));
        $recordingTimeout = max(1, (int) ($this->option('recording-timeout') ?: config('uat.automation_recording_timeout_minutes', 30)));

        $cutoff = now()->subMinutes($runTimeout);
        $stuckRuns = TestCaseAutomationRun::query()
            ->where('status', TestCaseAutomationRun::STATUS_RUNNING)
            ->where('created_at', '<=', $cutoff)
            ->get();

        foreach ($stuckRuns as $run) {
            $run->update([
                'status' => TestCaseAutomationRun::STATUS_FAILED,
                'message' => 'Dihentikan otomatis: melewati batas waktu '.$runTimeout.' menit tanpa hasil.',
            ]);

            if ($run->batch_id) {
                $batch = $run->batch;
                if ($batch && $batch->isRunning() && ! $batch->runs()->where('status', TestCaseAutomationRun::STATUS_RUNNING)->exists()) {
                    $batch->update(['status' => TestCaseAutomationBatch::STATUS_COMPLETED]);
                }
            }
        }

        $stuckRecordings = TestCaseRecording::query()
            ->where('status', TestCaseRecording::STATUS_RECORDING)
            ->where('updated_at', '<=', now()->subMinutes($recordingTimeout))
            ->update([
                'status' => TestCaseRecording::STATUS_FAILED,
                'error' => 'Perekaman dihentikan otomatis: melewati batas waktu '.$recordingTimeout.' menit.',
            ]);

        $this->info("Watchdog: {$stuckRuns->count()} run macet, {$stuckRecordings} rekaman macet ditutup.");

        return self::SUCCESS;
    }
}
