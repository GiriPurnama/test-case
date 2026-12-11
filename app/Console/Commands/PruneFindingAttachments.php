<?php

namespace App\Console\Commands;

use App\Models\UatFindingAttachment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneFindingAttachments extends Command
{
    protected $signature = 'uat:prune-attachments {--days= : Umur maksimal lampiran (hari), default dari konfigurasi}';

    protected $description = 'Hapus lampiran temuan yang melewati masa retensi';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('uat.attachment_retention_days', 0));

        if ($days <= 0) {
            $this->info('Retensi lampiran nonaktif (UAT_ATTACHMENT_RETENTION_DAYS=0).');

            return self::SUCCESS;
        }

        $attachments = UatFindingAttachment::query()
            ->where('created_at', '<', now()->subDays($days))
            ->get();

        foreach ($attachments as $attachment) {
            Storage::disk('local')->delete($attachment->path);
            $attachment->delete();
        }

        $this->info("{$attachments->count()} lampiran lama dihapus.");

        return self::SUCCESS;
    }
}
