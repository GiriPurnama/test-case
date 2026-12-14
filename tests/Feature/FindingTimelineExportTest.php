<?php

namespace Tests\Feature;

use App\Exports\FindingsExport;
use App\Models\UatFinding;
use App\Models\User;
use App\Support\SlaCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class FindingTimelineExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_date_is_calculated_from_estimated_mandays(): void
    {
        $tester = User::factory()->create(['role' => User::ROLE_TESTER]);

        $this->actingAs($tester)->post(route('findings.store'), [
            'title' => 'Perbaikan besar',
            'severity' => 'sedang',
            'priority' => 'medium',
            'status' => 'terbuka',
            'estimated_mandays' => 3,
        ])->assertRedirect();

        $finding = UatFinding::firstOrFail();

        $this->assertNotNull($finding->due_date);
        $this->assertSame(
            SlaCalculator::dueDateFromMandays(3)->toDateString(),
            $finding->due_date->toDateString()
        );
    }

    public function test_due_date_falls_back_to_priority_sla(): void
    {
        $tester = User::factory()->create(['role' => User::ROLE_TESTER]);

        $this->actingAs($tester)->post(route('findings.store'), [
            'title' => 'Issue tanpa estimasi',
            'severity' => 'sedang',
            'priority' => 'high',
            'status' => 'terbuka',
        ])->assertRedirect();

        $finding = UatFinding::firstOrFail();

        $this->assertSame(
            SlaCalculator::dueDate('sedang', null, (int) config('uat.priority_sla_days.high'))->toDateString(),
            $finding->due_date->toDateString()
        );
    }

    public function test_manual_due_date_is_respected(): void
    {
        $tester = User::factory()->create(['role' => User::ROLE_TESTER]);

        $this->actingAs($tester)->post(route('findings.store'), [
            'title' => 'Issue dengan target manual',
            'severity' => 'sedang',
            'priority' => 'low',
            'status' => 'terbuka',
            'due_date' => '2026-05-20',
        ])->assertRedirect();

        $this->assertSame('2026-05-20', UatFinding::firstOrFail()->due_date->toDateString());
    }

    public function test_excel_export_contains_priority_and_mandays_columns(): void
    {
        $finding = UatFinding::create([
            'title' => 'Temuan ekspor',
            'severity' => 'tinggi',
            'priority' => 'blocker',
            'status' => 'terbuka',
            'estimated_mandays' => 2.5,
            'due_date' => now()->addDays(3)->toDateString(),
        ]);

        $export = new FindingsExport(
            new Collection([$finding]),
            [
                'filter_label' => 'Semua temuan',
                'exported_at' => now()->format('d/m/Y H:i'),
                'exported_by' => 'Tester',
                'summary' => '1 temuan',
            ]
        );

        $rows = $export->array();

        $this->assertContains('Prioritas', $rows[5]);
        $this->assertContains('Estimasi (md)', $rows[5]);
        $this->assertContains('Sisa Waktu (hari)', $rows[5]);

        $row = collect($rows[6]);

        $this->assertSame('Blocker', $row[4]);
        $this->assertSame('2,5', $row[12]);
        $this->assertSame(3, $row[11]);
    }

    public function test_pdf_export_is_available_for_findings(): void
    {
        $tester = User::factory()->create(['role' => User::ROLE_TESTER]);

        UatFinding::create([
            'title' => 'Temuan PDF',
            'severity' => 'tinggi',
            'priority' => 'high',
            'status' => 'terbuka',
        ]);

        $response = $this->actingAs($tester)->get(route('findings.export.pdf'));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
    }
}
