<?php

namespace App\Console\Commands;

use App\Models\UatFinding;
use Illuminate\Console\Command;

class SyncDeveloperProjectMemberships extends Command
{
    protected $signature = 'uat:sync-developer-memberships';

    protected $description = 'Tambahkan developer yang menerima penugasan temuan sebagai anggota proyek terkait';

    public function handle(): int
    {
        $findings = UatFinding::query()
            ->whereNotNull('assignee_id')
            ->with(['assignee', 'project', 'testCase.project'])
            ->get();

        $attached = 0;

        foreach ($findings as $finding) {
            $assignee = $finding->assignee;

            if (! $assignee?->isDeveloper()) {
                continue;
            }

            $project = $finding->project ?: $finding->testCase?->project;

            if (! $project) {
                continue;
            }

            if ($project->isMember($assignee)) {
                continue;
            }

            $project->members()->syncWithoutDetaching([
                $assignee->id => ['role' => 'developer'],
            ]);

            $attached++;
        }

        $this->info("Sinkronisasi selesai: {$attached} developer ditambahkan sebagai anggota proyek.");

        return self::SUCCESS;
    }
}
