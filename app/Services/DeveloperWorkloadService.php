<?php

namespace App\Services;

use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rekap beban kerja issue per developer.
 */
class DeveloperWorkloadService
{
    /**
     * @return Collection<int, object>
     */
    public function forViewer(?User $viewer = null): Collection
    {
        return UatFinding::query()
            ->when($viewer, fn (Builder $query) => $query->visibleTo($viewer))
            ->whereNotNull('assignee_id')
            ->whereHas('assignee', fn (Builder $query) => $query->where('role', User::ROLE_DEVELOPER))
            ->select('assignee_id', DB::raw('count(*) as total'))
            ->selectRaw("sum(case when uat_findings.status in ('terbuka','proses') then 1 else 0 end) as active")
            ->selectRaw("sum(case when uat_findings.status = 'siap_uji' then 1 else 0 end) as ready")
            ->selectRaw("sum(case when uat_findings.status in ('terbuka','proses','siap_uji') and uat_findings.due_date < current_date then 1 else 0 end) as overdue")
            ->selectRaw("sum(case when uat_findings.priority = 'blocker' then 1 else 0 end) as blocker")
            ->selectRaw("sum(case when uat_findings.priority = 'high' then 1 else 0 end) as high")
            ->selectRaw("sum(case when uat_findings.priority = 'medium' then 1 else 0 end) as medium")
            ->selectRaw("sum(case when uat_findings.priority = 'low' then 1 else 0 end) as low")
            ->groupBy('assignee_id')
            ->orderByDesc('total')
            ->get()
            ->map(function ($row) {
                $row->developer = User::find($row->assignee_id);

                return $row;
            });
    }
}
