<?php

namespace Tests\Unit;

use App\Support\PeriodRange;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PeriodRangeTest extends TestCase
{
    public function test_daily_range_uses_selected_date(): void
    {
        $range = PeriodRange::make('daily', Carbon::parse('2026-12-09'));

        $this->assertSame('2026-12-09', $range->start->toDateString());
        $this->assertSame('2026-12-09', $range->end->toDateString());
        $this->assertSame('harian-2026-12-09', $range->slug);
    }

    public function test_weekly_range_runs_monday_to_sunday(): void
    {
        $range = PeriodRange::make('weekly', Carbon::parse('2026-12-09'));

        $this->assertSame('2026-12-07', $range->start->toDateString());
        $this->assertSame('2026-12-13', $range->end->toDateString());
        $this->assertSame('mingguan-2026-12-07', $range->slug);
    }

    public function test_monthly_range_covers_full_month(): void
    {
        $range = PeriodRange::make('monthly', Carbon::parse('2026-12-09'));

        $this->assertSame('2026-12-01', $range->start->toDateString());
        $this->assertSame('2026-12-31', $range->end->toDateString());
        $this->assertSame('bulanan-2026-12', $range->slug);
    }
}
