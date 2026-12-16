<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use ZipArchive;

class VerifyBackup extends Command
{
    protected $signature = 'uat:verify-backup';

    protected $description = 'Periksa integritas arsip backup terbaru (uji restore dasar)';

    public function handle(): int
    {
        $directory = (string) config('backup.path');
        $files = glob(rtrim($directory, '/\\').DIRECTORY_SEPARATOR.'uat-backup-*.zip') ?: [];

        if ($files === []) {
            $this->error('Belum ada file backup untuk diverifikasi.');

            return self::FAILURE;
        }

        rsort($files);
        $latest = $files[0];
        $zip = new ZipArchive;

        if ($zip->open($latest) !== true) {
            $this->error('Arsip backup rusak atau tidak dapat dibuka: '.$latest);

            return self::FAILURE;
        }

        $hasInfo = $zip->locateName('backup-info.txt') !== false;
        $hasDatabase = $zip->locateName('database.sql') !== false;
        $entries = $zip->numFiles;
        $zip->close();

        if (! $hasInfo) {
            $this->error('Arsip backup tidak berisi backup-info.txt: '.$latest);

            return self::FAILURE;
        }

        $this->info("Backup terbaru valid: {$latest} ({$entries} entri, database dump: ".($hasDatabase ? 'ada' : 'tidak ada').').');

        return self::SUCCESS;
    }
}
