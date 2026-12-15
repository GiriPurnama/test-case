<?php

namespace Tests\Unit;

use App\Support\SlaCalculator;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SlaCalculatorTest extends TestCase
{
    public function test_due_date_uses_configured_days_for_severity(): void
    {
        config(['uat.sla_days.sedang' => 5, 'uat.business_hours.enabled' => false]);

        $due = SlaCalculator::dueDate('sedang', Carbon::parse('2026-12-01'));

        $this->assertSame('2026-12-06', $due->toDateString());
    }

    public function test_due_date_returns_null_without_configured_days(): void
    {
        config(['uat.sla_days.kritis' => 0]);

        $this->assertNull(SlaCalculator::dueDate('kritis', Carbon::parse('2026-12-01')));
    }

    public function test_due_date_skips_weekends_when_business_hours_enabled(): void
    {
        config([
            'uat.business_hours.enabled' => true,
            'uat.business_hours.days' => [1, 2, 3, 4, 5],
            'uat.business_hours.holidays' => [],
        ]);

        // 2026-12-01 (Selasa) + 3 hari kerja = 2026-12-04 (Jumat).
        $due = SlaCalculator::dueDate('sedang', Carbon::parse('2026-12-01'), 3);

        $this->assertSame('2026-12-04', $due->toDateString());
    }

    public function test_due_date_skips_configured_holidays(): void
    {
        config([
            'uat.business_hours.enabled' => true,
            'uat.business_hours.days' => [1, 2, 3, 4, 5],
            'uat.business_hours.holidays' => ['2026-12-02'],
        ]);

        $due = SlaCalculator::dueDate('sedang', Carbon::parse('2026-12-01'), 2);

        $this->assertSame('2026-12-04', $due->toDateString());
    }

    public function test_due_date_from_mandays_uses_working_days(): void
    {
        config([
            'uat.business_hours.enabled' => true,
            'uat.business_hours.days' => [1, 2, 3, 4, 5],
            'uat.business_hours.holidays' => [],
        ]);

        $due = SlaCalculator::dueDateFromMandays(2.4, Carbon::parse('2026-12-01'));

        $this->assertSame('2026-12-04', $due->toDateString());
    }

    public function test_due_date_from_mandays_returns_null_for_zero(): void
    {
        $this->assertNull(SlaCalculator::dueDateFromMandays(0));
    }
}
