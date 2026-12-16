<?php

namespace App\Console\Commands;

use App\Models\FileAccessLog;
use App\Models\LoginHistory;
use Illuminate\Console\Command;

class PrunePii extends Command
{
    protected $signature = 'uat:prune-pii
        {--days= : Retensi riwayat login sebelum dianonimkan}
        {--file-log-days= : Retensi log akses file}';

    protected $description = 'Anonimkan data pribadi (PII) pada riwayat login lama dan bersihkan log akses file sesuai retensi';

    public function handle(): int
    {
        $days = max(1, (int) ($this->option('days') ?: config('uat.pii_retention_days', 365)));
        $fileDays = max(1, (int) ($this->option('file-log-days') ?: config('uat.file_access_log_retention_days', 730)));

        $cutoff = now()->subDays($days);

        $logins = LoginHistory::query()
            ->where('created_at', '<', $cutoff)
            ->where(function ($query) {
                $query->where('email', 'not like', 'anon-%@example.invalid')
                    ->orWhereNotNull('ip_address')
                    ->orWhereNotNull('user_agent');
            })
            ->get();

        foreach ($logins as $login) {
            $login->forceFill([
                'email' => 'anon-'.$login->id.'@example.invalid',
                'ip_address' => null,
                'user_agent' => null,
            ])->saveQuietly();
        }

        $files = FileAccessLog::query()
            ->where('created_at', '<', now()->subDays($fileDays))
            ->delete();

        $this->info("Prune PII: {$logins->count()} riwayat login dianonimkan, {$files} log akses file dihapus.");

        return self::SUCCESS;
    }
}
