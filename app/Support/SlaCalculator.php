<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class SlaCalculator
{
    public static function dueDate(string $severity, ?Carbon $from = null, ?int $days = null): ?Carbon
    {
        $days = $days ?? (int) config('uat.sla_days.'.$severity, 0);

        if ($days <= 0) {
            return null;
        }

        $from = ($from ?? now())->copy();

        if (! config('uat.business_hours.enabled', true)) {
            return $from->addDays($days);
        }

        $holidays = collect(config('uat.business_hours.holidays', []))->all();
        $added = 0;

        while ($added < $days) {
            $from->addDay();

            if ($from->isWeekend()) {
                continue;
            }

            if (in_array($from->toDateString(), $holidays, true)) {
                continue;
            }

            $added++;
        }

        return $from;
    }

    /**
     * Batas timeline berdasarkan estimasi pengerjaan (man days).
     *
     * Satu manday dianggap satu hari kerja.
     */
    public static function dueDateFromMandays(float $mandays, ?Carbon $from = null): ?Carbon
    {
        if ($mandays <= 0) {
            return null;
        }

        return self::dueDate('sedang', $from, (int) ceil($mandays));
    }
}
