<?php

namespace App\Support;

use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class EscalationPolicy
{
    /**
     * Kumpulkan penerima berdasarkan level eskalasi yang sudah terlewati.
     *
     * @return Collection<int, User>
     */
    public static function recipients(UatFinding $finding, ?Carbon $date = null): Collection
    {
        $date = $date ?? now();
        $overdueDays = $finding->due_date && $finding->due_date->isPast()
            ? (int) $finding->due_date->diffInDays($date)
            : 0;

        $priorityMatrix = config('uat.escalation_priority_matrix', []);
        $levels = $priorityMatrix[$finding->priority]
            ?? config('uat.escalation_matrix.'.$finding->severity, [
                ['after_days' => 0, 'notify' => ['assignee']],
            ]);

        $roles = collect();

        foreach ($levels as $level) {
            if ($overdueDays >= (int) ($level['after_days'] ?? 0)) {
                $roles = $roles->merge($level['notify'] ?? []);
            }
        }

        $users = collect();

        foreach ($roles->unique() as $role) {
            $users = match ($role) {
                'assignee' => $users->push($finding->assignee),
                'owner' => $users->push(User::find($finding->created_by)),
                'admin' => $users->merge(
                    User::query()->where('role', User::ROLE_ADMIN)->where('is_active', true)->get()
                ),
                'lead' => $users->merge(self::projectLeads($finding)),
                default => $users,
            };
        }

        if ($users->filter()->isEmpty()) {
            $users = User::query()->where('role', User::ROLE_ADMIN)->where('is_active', true)->get();
        }

        return $users->filter()->unique('id')->values();
    }

    /**
     * Lead proyek: anggota proyek dengan peran admin atau approver.
     *
     * @return Collection<int, User>
     */
    public static function projectLeads(UatFinding $finding): Collection
    {
        $project = $finding->effectiveProject();

        if (! $project) {
            return collect();
        }

        return $project->members()
            ->wherePivotIn('role', ['admin', 'approver'])
            ->where('users.is_active', true)
            ->get();
    }
}
