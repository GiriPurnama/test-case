<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackupCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_backup_archives_database_dump_and_evidence(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('evidence/1/bukti.png', 'isi-bukti');

        $directory = storage_path('framework/testing/backups-'.uniqid());
        config([
            'backup.path' => $directory,
            'backup.retention_days' => 0,
            'database.default' => 'pgsql',
            'database.connections.pgsql' => [
                'driver' => 'pgsql',
                'host' => '127.0.0.1',
                'port' => '5432',
                'database' => 'testcase_db',
                'username' => 'postgres',
                'password' => 'postgres',
            ],
        ]);

        File::ensureDirectoryExists($directory);

        Process::fake();

        try {
            $this->artisan('uat:backup')->assertSuccessful();

            $archives = glob($directory.'/uat-backup-*.zip');
            $this->assertCount(1, $archives);

            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($archives[0]));
            $this->assertNotFalse($zip->locateName('database.sql'));
            $this->assertNotFalse($zip->locateName('backup-info.txt'));
            $this->assertNotFalse($zip->locateName('evidence/1/bukti.png'));
            $this->assertStringContainsString('TestFlow UAT backup', (string) $zip->getFromName('backup-info.txt'));
            $zip->close();

            Process::assertRan(fn ($process) => str_contains(implode(' ', $process->command), '--dbname=testcase_db'));
        } finally {
            config(['database.default' => 'sqlite']);
            File::deleteDirectory($directory);
        }
    }

    public function test_skip_options_produce_files_only_archive(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('evidence/1/bukti.png', 'isi-bukti');

        $directory = storage_path('framework/testing/backups-'.uniqid());
        config(['backup.path' => $directory, 'backup.retention_days' => 0]);
        File::ensureDirectoryExists($directory);

        Process::fake();

        try {
            $this->artisan('uat:backup', ['--skip-database' => true])->assertSuccessful();

            $archives = glob($directory.'/uat-backup-*.zip');
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($archives[0]));
            $this->assertFalse($zip->locateName('database.sql'));
            $this->assertNotFalse($zip->locateName('evidence/1/bukti.png'));
            $zip->close();

            Process::assertNothingRan();
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_backup_fails_when_database_is_not_postgres(): void
    {
        Storage::fake('local');

        $directory = storage_path('framework/testing/backups-'.uniqid());
        config(['backup.path' => $directory, 'backup.retention_days' => 0]);
        File::ensureDirectoryExists($directory);

        try {
            $this->artisan('uat:backup')->assertFailed();
            $this->assertCount(0, glob($directory.'/uat-backup-*.zip') ?: []);
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
