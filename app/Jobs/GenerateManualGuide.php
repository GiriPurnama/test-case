<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\ManualGuideGenerator;
use App\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GenerateManualGuide implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public int $userId,
        public array $data,
    ) {}

    public function handle(ManualGuideGenerator $generator, NotificationService $notifications): void
    {
        $user = User::find($this->userId);

        if (! $user) {
            return;
        }

        try {
            $export = $generator->generate($user, $this->data);

            $notifications->notify(
                $user,
                'digest',
                'Manual guide selesai dibuat',
                $export->title.' ('.$export->formatLabel().') siap diunduh.',
                route('manual-guide.history'),
            );
        } catch (\Throwable $exception) {
            Log::error('Gagal membuat manual guide di background: '.$exception->getMessage());

            $notifications->notify(
                $user,
                'digest',
                'Gagal membuat manual guide',
                $exception->getMessage(),
                route('manual-guide.index'),
            );
        }
    }
}
