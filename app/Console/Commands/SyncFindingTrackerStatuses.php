<?php

namespace App\Console\Commands;

use App\Models\UatFinding;
use App\Models\UatFindingAudit;
use App\Support\UatFindingAuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class SyncFindingTrackerStatuses extends Command
{
    protected $signature = 'uat:sync-findings {--limit=100 : Jumlah tiket yang diperiksa}';

    protected $description = 'Sinkronkan status temuan dari issue tracker eksternal';

    public function handle(): int
    {
        $url = (string) config('uat.issue_tracker_status_url');

        if ($url === '') {
            $this->warn('UAT_ISSUE_TRACKER_STATUS_URL belum diisi. Sinkronisasi dilewati.');

            return self::SUCCESS;
        }

        $findings = UatFinding::query()
            ->whereNotNull('issue_key')
            ->orderByDesc('issue_pushed_at')
            ->limit(max(1, (int) $this->option('limit')))
            ->get();

        $updated = 0;

        foreach ($findings as $finding) {
            try {
                $request = Http::acceptJson()->timeout(15);

                if ((string) config('uat.issue_tracker_token') !== '') {
                    $request = $request->withToken((string) config('uat.issue_tracker_token'));
                }

                $response = $request->get(str_replace('{key}', rawurlencode((string) $finding->issue_key), $url))->throw();

                $trackerStatus = strtolower((string) ($response->json('status') ?? $response->json('state') ?? ''));

                $status = match (true) {
                    in_array($trackerStatus, ['done', 'closed', 'resolved', 'fixed'], true) => 'selesai',
                    in_array($trackerStatus, ['in_progress', 'in progress', 'doing', 'progress', 'proses'], true) => 'proses',
                    in_array($trackerStatus, ['open', 'todo', 'to_do', 'reopened', 'terbuka'], true) => 'terbuka',
                    default => null,
                };

                if ($status === null || $status === $finding->status) {
                    continue;
                }

                $changes = UatFindingAuditLogger::diff($finding, [
                    'status' => $status,
                    'closed_at' => in_array($status, ['selesai', 'ditutup'], true) ? now() : null,
                ]);

                $finding->update([
                    'status' => $status,
                    'closed_at' => in_array($status, ['selesai', 'ditutup'], true) ? now() : null,
                ]);

                UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_UPDATED, $changes);
                $updated++;
            } catch (\Throwable $exception) {
                $this->warn('Gagal sinkron '.$finding->issue_key.': '.$exception->getMessage());
            }
        }

        $this->info("Sinkronisasi selesai: {$updated} temuan diperbarui dari {$findings->count()} tiket.");

        return self::SUCCESS;
    }
}
