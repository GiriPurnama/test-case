<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PruneOrphanEvidence extends Command
{
    protected $signature = 'uat:prune-orphan-evidence {--force : Hapus file yang tidak tercatat di database}';

    protected $description = 'Temukan dan bersihkan file evidence yatim (tidak direferensikan database)';

    public function handle(): int
    {
        $paths = collect()
            ->merge(DB::table('test_case_evidence')->pluck('path'))
            ->merge(DB::table('uat_finding_attachments')->pluck('path'))
            ->filter()
            ->map(fn ($path) => ltrim((string) $path, '/'))
            ->flip();

        $files = collect(Storage::disk('local')->allFiles('evidence'))
            ->filter(fn ($path) => ! $paths->has($path));

        if ($files->isEmpty()) {
            $this->info('Tidak ada file evidence yatim.');

            return self::SUCCESS;
        }

        if (! $this->option('force')) {
            $this->warn($files->count().' file evidence yatim ditemukan. Jalankan dengan --force untuk menghapus.');

            return self::SUCCESS;
        }

        foreach ($files as $path) {
            Storage::disk('local')->delete($path);
        }

        $this->info($files->count().' file evidence yatim dihapus.');

        return self::SUCCESS;
    }
}
