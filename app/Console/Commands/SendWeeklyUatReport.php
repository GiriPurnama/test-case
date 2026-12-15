<?php

namespace App\Console\Commands;

use App\Exports\TestCaseResultsExport;
use App\Mail\WeeklyUatReport;
use App\Models\TestCase;
use App\Models\UatFinding;
use App\Models\User;
use App\Support\PeriodRange;
use App\Support\UatReportSummary;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class SendWeeklyUatReport extends Command
{
    protected $signature = 'uat:weekly-report
        {--date= : Tanggal acuan (Y-m-d), default hari ini}
        {--period=weekly : Periode laporan (all|daily|weekly|monthly)}
        {--send : Kirim laporan ke administrator via email}';

    protected $description = 'Susun laporan hasil UAT terjadwal (Excel) dan simpan / kirim ke administrator';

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

        $period = (string) $this->option('period');
        $period = array_key_exists($period, PeriodRange::PERIODS) ? $period : 'weekly';
        $range = PeriodRange::make($period, $date);

        $cases = TestCase::query()
            ->with(['project', 'evidences'])
            ->when($range->hasRange(), fn ($query) => $query
                ->whereDate('test_date', '>=', $range->start->toDateString())
                ->whereDate('test_date', '<=', $range->end->toDateString()))
            ->orderBy('module')
            ->orderBy('no')
            ->get();

        if ($cases->isEmpty()) {
            $this->warn('Tidak ada test case pada periode ini. Laporan tidak dibuat.');

            return self::SUCCESS;
        }

        $project = $cases->first()->project;
        $summary = new UatReportSummary($cases);
        $dates = $cases->pluck('test_date')->filter()->sort();

        $meta = [
            'application' => $project?->application_name ?: ($project?->name ?? 'Semua Aplikasi'),
            'work_order' => $project?->work_order ?: '-',
            'environment' => $project?->environment ?: '-',
            'period_label' => $range->label,
            'exported_at' => Carbon::now()->format('d/m/Y H:i'),
            'exported_by' => 'Sistem (Laporan Terjadwal)',
            'cover_color' => $project?->coverColor() ?? '#1E3A5F',
            'logo_src' => null,
            'logo_path' => null,
        ];

        $directory = 'reports/'.now()->format('Y-m');
        Storage::disk('local')->makeDirectory($directory);

        $filename = 'hasil-test-case-'.$range->slug.'.xlsx';
        $path = $directory.'/'.$filename;

        Excel::store(new TestCaseResultsExport($cases, $meta), $path, 'local');

        $this->info('Laporan tersimpan: '.Storage::disk('local')->path($path)." ({$cases->count()} test case).");

        if ($this->option('send')) {
            $admins = User::query()
                ->where('role', User::ROLE_ADMIN)
                ->where('is_active', true)
                ->get();

            if ($admins->isEmpty()) {
                $this->warn('Tidak ada administrator aktif. Laporan tidak dikirim.');

                return self::SUCCESS;
            }

            $attachment = Storage::disk('local')->path($path);

            $openFindings = UatFinding::query()
                ->open()
                ->with(['testCase', 'assignee'])
                ->orderBy('due_date')
                ->get();

            foreach ($admins as $admin) {
                Mail::to($admin->email)
                    ->queue(new WeeklyUatReport($range->label, $cases, $attachment, $filename, $dates, $openFindings));
            }

            $this->info("Laporan dijadwalkan ke {$admins->count()} administrator.");
        }

        return self::SUCCESS;
    }
}
