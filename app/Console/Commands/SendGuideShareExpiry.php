<?php

namespace App\Console\Commands;

use App\Mail\GuideShareExpiring;
use App\Models\ManualGuideExport;
use App\Services\NotificationService;
use Illuminate\Console\Command;

class SendGuideShareExpiry extends Command
{
    protected $signature = 'uat:guide-share-expiry {--days=2 : Kirim pengingat N hari sebelum link kedaluwarsa}';

    protected $description = 'Ingatkan pembuat manual guide bahwa link publik akan segera kedaluwarsa';

    public function handle(NotificationService $notifications): int
    {
        $limit = now()->addDays(max(1, (int) $this->option('days')));

        $exports = ManualGuideExport::query()
            ->with('user')
            ->whereNotNull('share_token')
            ->whereNotNull('share_expires_at')
            ->whereNull('share_expiry_notified_at')
            ->whereBetween('share_expires_at', [now(), $limit])
            ->get();

        $sent = 0;

        foreach ($exports as $export) {
            if ($export->user) {
                $notifications->notify(
                    $export->user,
                    'share_expiry',
                    'Link manual guide akan kedaluwarsa',
                    $export->title.' · berakhir '.$export->share_expires_at?->format('d/m/Y H:i'),
                    route('manual-guide.history'),
                    new GuideShareExpiring($export),
                );
                $sent++;
            }

            $export->update(['share_expiry_notified_at' => now()]);
        }

        $this->info("Pengingat kedaluwarsa link dikirim untuk {$sent} export.");

        return self::SUCCESS;
    }
}
