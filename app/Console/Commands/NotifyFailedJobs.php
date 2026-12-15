<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class NotifyFailedJobs extends Command
{
    protected $signature = 'uat:notify-failed-jobs';

    protected $description = 'Kabarikan administrator mengenai job antrean yang gagal diproses';

    public function handle(NotificationService $notifications): int
    {
        if (! Schema::hasTable('failed_jobs')) {
            $this->info('Tabel failed_jobs belum tersedia. Tidak ada job gagal.');

            return self::SUCCESS;
        }

        $failed = DB::table('failed_jobs')->count();

        if ($failed === 0) {
            $this->info('Tidak ada job antrean yang gagal.');

            return self::SUCCESS;
        }

        $admins = User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->get();

        if ($admins->isEmpty()) {
            $this->warn('Tidak ada administrator aktif. Job gagal belum dilaporkan.');

            return self::SUCCESS;
        }

        $notifications->notifyMany(
            $admins,
            'critical',
            'Ada '.$failed.' job antrean yang gagal',
            'Periksa dengan: php artisan queue:failed lalu php artisan queue:retry <id>.',
            null,
        );

        $this->warn("{$failed} job antrean gagal dilaporkan ke {$admins->count()} administrator.");

        return self::SUCCESS;
    }
}
