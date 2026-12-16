<?php

namespace App\Jobs;

use App\Models\TestCaseAutomationBatch;
use App\Models\TestCaseAutomationRun;
use App\Models\TestCaseRecording;
use App\Services\TestCaseAutomationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Jalankan proses Node (perekam/penjalan Playwright) lewat antrean agar
 * request web tidak menahan proses. Bila proses gagal dijalankan, status
 * rekaman/run/batch langsung ditutup gagal.
 */
class RunAutomationProcess implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    /**
     * @param  array<int, string>  $command
     */
    public function __construct(
        public array $command,
        public ?int $runId = null,
        public ?int $batchId = null,
        public ?int $recordingId = null,
    ) {}

    public function handle(TestCaseAutomationService $automation): void
    {
        try {
            $automation->runProcess($this->command);
        } catch (Throwable $exception) {
            $message = 'Tidak dapat menjalankan browser otomatis: '.$exception->getMessage();

            if ($this->runId) {
                TestCaseAutomationRun::query()
                    ->whereKey($this->runId)
                    ->where('status', TestCaseAutomationRun::STATUS_RUNNING)
                    ->update([
                        'status' => TestCaseAutomationRun::STATUS_FAILED,
                        'message' => $message,
                    ]);
            }

            if ($this->batchId) {
                $batch = TestCaseAutomationBatch::query()->find($this->batchId);
                if ($batch) {
                    $batch->runs()->where('status', TestCaseAutomationRun::STATUS_RUNNING)->update([
                        'status' => TestCaseAutomationRun::STATUS_FAILED,
                        'message' => $message,
                    ]);
                    $batch->update(['status' => TestCaseAutomationBatch::STATUS_COMPLETED]);
                }
            }

            if ($this->recordingId) {
                TestCaseRecording::query()
                    ->whereKey($this->recordingId)
                    ->where('status', TestCaseRecording::STATUS_RECORDING)
                    ->update([
                        'status' => TestCaseRecording::STATUS_FAILED,
                        'error' => $message,
                    ]);
            }

            Log::error('Proses otomasi gagal: '.$exception->getMessage());
        }
    }
}
