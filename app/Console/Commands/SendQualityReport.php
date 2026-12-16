<?php

namespace App\Console\Commands;

use App\Mail\QualityReportMail;
use App\Models\User;
use App\Services\QualityMetricsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendQualityReport extends Command
{
    protected $signature = 'uat:quality-report {--send : Kirim email ke admin dan business owner}';

    protected $description = 'Hitung metrik kualitas UAT dan kirim laporan terjadwal';

    public function handle(QualityMetricsService $metrics): int
    {
        $summary = $metrics->summary();

        $this->info(sprintf(
            'Test case %d (pass rate %s%%), coverage lulus %s%%, temuan terbuka %d, automation pass rate %s%%.',
            $summary['cases']['total'],
            $summary['cases']['pass_rate'],
            $summary['coverage']['percent_passed'],
            $summary['findings']['open'],
            $summary['automation']['pass_rate']
        ));

        if (! $this->option('send')) {
            return self::SUCCESS;
        }

        $recipients = User::query()
            ->where('is_active', true)
            ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_STAKEHOLDER])
            ->get();

        foreach ($recipients as $user) {
            Mail::to($user->email)->queue(new QualityReportMail($summary));
        }

        $this->info("Laporan kualitas dikirim ke {$recipients->count()} penerima.");

        return self::SUCCESS;
    }
}
