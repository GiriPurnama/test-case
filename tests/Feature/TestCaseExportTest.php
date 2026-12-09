<?php

namespace Tests\Feature;

use App\Models\TestCase as TestCaseModel;
use App\Models\TestProject;
use App\Models\User;
use App\Support\PeriodRange;
use App\Support\UatReportSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class TestCaseExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_page_is_accessible(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('export.index', ['period' => 'weekly', 'date' => '2026-12-09']))
            ->assertOk()
            ->assertSee('Export Hasil Test Case');
    }

    public function test_export_without_period_contains_every_test_case(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();

        TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'ALL-01',
            'test_date' => '2026-11-26',
        ]);

        TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'ALL-02',
            'test_date' => '2026-12-09',
        ]);

        $response = $this->actingAs($user)->get(route('export.download', ['project_id' => $project->id]));

        $response->assertOk();
        $this->assertStringContainsString(
            'hasil-test-case-semua-periode.xlsx',
            (string) $response->headers->get('content-disposition')
        );

        $path = $response->baseResponse->getFile()->getPathname();
        $sheet = IOFactory::load($path)->getSheet(0);

        $testIds = [];

        for ($row = 7; $row <= $sheet->getHighestDataRow(); $row++) {
            $testIds[] = $sheet->getCell("E{$row}")->getValue();
        }

        $this->assertContains('ALL-01', $testIds);
        $this->assertContains('ALL-02', $testIds);
    }

    public function test_export_page_previews_the_test_cases_to_be_exported(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();

        TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'PREVIEW-01',
            'test_date' => '2026-11-26',
        ]);

        TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'PREVIEW-02',
            'test_date' => '2026-12-09',
        ]);

        $response = $this->actingAs($user)->get(route('export.index', ['project_id' => $project->id]));

        $response->assertOk();
        $response->assertSee('Pratinjau Data');
        $response->assertSee('PREVIEW-01');
        $response->assertSee('PREVIEW-02');
        $response->assertSee('Semua tanggal');
    }

    public function test_daily_export_contains_filtered_test_case(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create([
            'application_name' => 'Aplikasi Export',
            'work_order' => 'WO-EXPORT',
        ]);

        TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'EXP-DAILY',
            'test_date' => '2026-12-09',
            'result' => TestCaseModel::RESULT_PASSED,
        ]);

        TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'EXP-OTHER-DAY',
            'test_date' => '2026-12-08',
            'result' => TestCaseModel::RESULT_FAILED,
        ]);

        $response = $this->actingAs($user)->get(route('export.download', [
            'period' => 'daily',
            'date' => '2026-12-09',
            'project_id' => $project->id,
        ]));

        $response->assertOk();
        $this->assertStringContainsString(
            'hasil-test-case-harian-2026-12-09.xlsx',
            (string) $response->headers->get('content-disposition')
        );

        $path = $response->baseResponse->getFile()->getPathname();
        $spreadsheet = IOFactory::load($path);

        $this->assertSame('Hasil Test Case', $spreadsheet->getSheet(0)->getTitle());
        $this->assertSame('EXP-DAILY', $spreadsheet->getSheet(0)->getCell('E7')->getValue());
        $this->assertSame(7, $spreadsheet->getSheet(0)->getHighestDataRow());
        $this->assertSame('Ringkasan', $spreadsheet->getSheet(1)->getTitle());
    }

    public function test_pdf_export_contains_report_and_filtered_test_case(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create([
            'application_name' => 'Aplikasi Export PDF',
            'work_order' => 'WO-PDF',
        ]);

        TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'PDF-DAILY',
            'test_date' => '2026-12-09',
            'result' => TestCaseModel::RESULT_PASSED,
        ]);

        TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'PDF-OTHER-DAY',
            'test_date' => '2026-12-08',
            'result' => TestCaseModel::RESULT_FAILED,
        ]);

        $response = $this->actingAs($user)->get(route('export.pdf', [
            'period' => 'daily',
            'date' => '2026-12-09',
            'project_id' => $project->id,
        ]));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringContainsString(
            'laporan-uat-harian-2026-12-09.pdf',
            (string) $response->headers->get('content-disposition')
        );

        $content = (string) $response->streamedContent();

        $this->assertStringStartsWith('%PDF-', $content);
        $this->assertGreaterThan(1000, strlen($content));
    }

    public function test_pdf_export_can_be_opened_inline_for_preview(): void
    {
        $user = User::factory()->create();

        TestCaseModel::factory()->create([
            'test_id' => 'INLINE-01',
            'test_date' => '2026-12-09',
        ]);

        $response = $this->actingAs($user)->get(route('export.pdf', [
            'inline' => 1,
            'project_id' => null,
        ]));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringContainsString(
            'inline',
            (string) $response->headers->get('content-disposition')
        );
        $this->assertStringStartsWith('%PDF-', (string) $response->streamedContent());
    }

    public function test_pdf_export_with_signoff_and_evidence_sections(): void
    {
        $user = User::factory()->create(['name' => 'Admin Laporan']);
        $project = TestProject::factory()->create();

        $case = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'SIGN-01',
            'test_date' => '2026-12-09',
            'result' => TestCaseModel::RESULT_FAILED,
            'evidence' => 'https://contoh.test/bukti',
        ]);

        $case->evidences()->create([
            'path' => 'evidence/'.$case->id.'/bukti.png',
            'original_name' => 'bukti.png',
        ]);

        $response = $this->actingAs($user)->get(route('export.pdf', [
            'period' => 'daily',
            'date' => '2026-12-09',
            'project_id' => $project->id,
            'include_signoff' => 1,
            'include_evidence' => 1,
            'signoff_prepared_by' => 'Admin Laporan',
            'signoff_prepared_position' => 'QA Lead',
            'signoff_tested_by' => 'Tester Satu',
            'signoff_tested_position' => 'QA Engineer',
            'signoff_approved_by' => 'Manager UAT',
            'signoff_approved_position' => 'IT Manager',
        ]));

        $response->assertOk();

        $content = (string) $response->streamedContent();
        $this->assertStringStartsWith('%PDF-', $content);

        $html = view('exports.pdf', [
            'cases' => TestCaseModel::where('test_id', 'SIGN-01')->get(),
            'range' => PeriodRange::make('daily', Carbon::parse('2026-12-09')),
            'meta' => [
                'application' => 'Aplikasi Signoff',
                'work_order' => 'WO-SIGN',
                'environment' => 'UAT',
                'period_label' => 'Harian · 9 Desember 2026',
                'exported_at' => '09/12/2026 17:00',
                'exported_by' => $user->name,
            ],
            'summary' => new UatReportSummary(TestCaseModel::where('test_id', 'SIGN-01')->get()),
            'signoff' => [
                ['role' => 'Disusun oleh', 'name' => 'Admin Laporan', 'position' => 'QA Lead'],
                ['role' => 'Diuji oleh', 'name' => 'Tester Satu', 'position' => 'QA Engineer'],
                ['role' => 'Disetujui oleh', 'name' => 'Manager UAT', 'position' => 'IT Manager'],
            ],
            'includeEvidence' => true,
        ])->render();

        $this->assertStringContainsString('LEMBAR PENGESAHAN', $html);
        $this->assertStringContainsString('QA Lead', $html);
        $this->assertStringContainsString('Daftar Evidence', $html);
        $this->assertStringContainsString('bukti.png', $html);
    }
}
