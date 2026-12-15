<?php

namespace App\Console\Commands;

use App\Mail\DailyUatRecap;
use App\Models\TestCase;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

class SendDailyUatRecap extends Command
{
    protected $signature = 'uat:daily-recap {date? : Tanggal rekap dalam format Y-m-d (default hari ini)}';

    protected $description = 'Kirim rekap harian hasil UAT ke seluruh administrator aktif';

    public function handle(): int
    {
        try {
            $date = $this->argument('date')
                ? Carbon::parse((string) $this->argument('date'))->startOfDay()
                : Carbon::today();
        } catch (\Throwable) {
            $this->error('Format tanggal tidak valid. Gunakan Y-m-d.');

            return self::FAILURE;
        }

        $cases = TestCase::query()
            ->whereDate('test_date', $date)
            ->orderBy('module')
            ->orderBy('no')
            ->get();

        $admins = User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->get();

        if ($admins->isEmpty()) {
            $this->warn('Tidak ada administrator aktif. Rekap tidak dikirim.');

            return self::SUCCESS;
        }

        foreach ($admins as $admin) {
            Mail::to($admin->email)->queue(new DailyUatRecap($date, $cases));
        }

        $this->info("Rekap UAT {$date->format('d/m/Y')} dikirim ke {$admins->count()} administrator ({$cases->count()} test case).");

        return self::SUCCESS;
    }
}
