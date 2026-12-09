<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

class BackupUatData extends Command
{
    protected $signature = 'uat:backup
        {--skip-database : Lewati dump database}
        {--skip-files : Lewati file evidence}';

    protected $description = 'Buat arsip ZIP berisi dump database dan file evidence UAT';

    public function handle(): int
    {
        $directory = (string) config('backup.path');
        File::ensureDirectoryExists($directory);

        $filename = 'uat-backup-'.now()->format('Ymd-His').'.zip';
        $archivePath = rtrim($directory, '/\\').DIRECTORY_SEPARATOR.$filename;

        $zip = new ZipArchive;

        if ($zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->error('Gagal membuat arsip backup.');

            return self::FAILURE;
        }

        $databaseDump = null;

        if (! $this->option('skip-database')) {
            try {
                $databaseDump = $this->dumpDatabase();
            } catch (\Throwable $exception) {
                $zip->close();
                @unlink($archivePath);

                $this->error('Backup database gagal: '.$exception->getMessage());

                return self::FAILURE;
            }

            $zip->addFromString('database.sql', $databaseDump);
        }

        $fileCount = 0;

        if (! $this->option('skip-files')) {
            foreach (Storage::disk('local')->allFiles('evidence') as $path) {
                $absolute = Storage::disk('local')->path($path);

                if (is_file($absolute)) {
                    $zip->addFile($absolute, $path);
                    $fileCount++;
                }
            }
        }

        $zip->addFromString('backup-info.txt', implode("\n", [
            'TestFlow UAT backup',
            'Dibuat: '.now()->format('Y-m-d H:i:s'),
            'Database: '.config('database.connections.pgsql.database'),
            'File evidence: '.$fileCount,
            'Database dump: '.($databaseDump === null ? 'tidak disertakan' : 'database.sql'),
        ]));

        $zip->close();

        $this->pruneOldBackups($directory);

        $this->info("Backup dibuat: {$archivePath} (".$this->humanSize(filesize($archivePath)).", {$fileCount} file evidence).");

        return self::SUCCESS;
    }

    private function dumpDatabase(): string
    {
        $connection = config('database.connections.pgsql');

        if (config('database.default') !== 'pgsql') {
            throw new \RuntimeException('Backup database hanya mendukung koneksi PostgreSQL.');
        }

        $result = Process::timeout(600)
            ->env(['PGPASSWORD' => (string) $connection['password']])
            ->run([
                (string) config('backup.pg_dump', 'pg_dump'),
                '--host='.$connection['host'],
                '--port='.$connection['port'],
                '--username='.$connection['username'],
                '--dbname='.$connection['database'],
                '--no-owner',
                '--no-privileges',
            ]);

        if (! $result->successful()) {
            throw new \RuntimeException(Str::limit(trim($result->errorOutput() ?: $result->output()), 300));
        }

        return $result->output();
    }

    private function pruneOldBackups(string $directory): void
    {
        $days = (int) config('backup.retention_days', 14);

        if ($days <= 0) {
            return;
        }

        $threshold = now()->subDays($days)->getTimestamp();

        foreach (glob(rtrim($directory, '/\\').DIRECTORY_SEPARATOR.'uat-backup-*.zip') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < $threshold) {
                @unlink($file);
            }
        }
    }

    private function humanSize(int $bytes): string
    {
        return $bytes >= 1048576
            ? number_format($bytes / 1048576, 1, ',', '.').' MB'
            : number_format(max(1, (int) round($bytes / 1024)), 0, ',', '.').' KB';
    }
}
