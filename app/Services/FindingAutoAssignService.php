<?php

namespace App\Services;

use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Pilih developer untuk penugasan otomatis berdasarkan:
 * 1. pengalaman pada modul yang sama,
 * 2. jumlah temuan terbuka paling sedikit.
 */
class FindingAutoAssignService
{
    public function pick(UatFinding $finding): ?User
    {
        $developers = User::query()
            ->where('role', User::ROLE_DEVELOPER)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        if ($developers->isEmpty()) {
            return null;
        }

        $ids = $developers->pluck('id')->all();

        $openCounts = UatFinding::query()
            ->whereIn('assignee_id', $ids)
            ->whereIn('status', UatFinding::OPEN_STATUSES)
            ->select('assignee_id', DB::raw('count(*) as total'))
            ->groupBy('assignee_id')
            ->pluck('total', 'assignee_id');

        $module = $finding->testCase?->module;
        $moduleCounts = collect();
        if ($module) {
            $moduleCounts = UatFinding::query()
                ->whereIn('assignee_id', $ids)
                ->whereHas('testCase', fn ($query) => $query->where('module', $module))
                ->select('assignee_id', DB::raw('count(*) as total'))
                ->groupBy('assignee_id')
                ->pluck('total', 'assignee_id');
        }

        return $developers
            ->map(function (User $developer) use ($openCounts, $moduleCounts) {
                $developer->setAttribute('open_total', (int) ($openCounts[$developer->id] ?? 0));
                $developer->setAttribute('module_total', (int) ($moduleCounts[$developer->id] ?? 0));

                return $developer;
            })
            ->sort(function (User $a, User $b) {
                return [$b->module_total, $a->open_total, $a->id] <=> [$a->module_total, $b->open_total, $b->id];
            })
            ->first();
    }
}
