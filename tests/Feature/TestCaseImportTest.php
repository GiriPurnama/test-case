<?php

namespace Tests\Feature;

use App\Models\TestCase as TestCaseModel;
use App\Models\TestProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class TestCaseImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_csv_import_maps_values_and_result(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();

        $csv = implode("\n", [
            'No,Modul,Test ID,Type Test,Script Test (Skenario Uji),Test Result,Nama Tester,Tanggal Uji',
            '1,Modul Import,IMP-01,Negatif,Uji import CSV,Failed,QA Import,09/12/2026',
        ]);

        $file = UploadedFile::fake()->createWithContent('cases.csv', $csv);

        $this->actingAs($user)->post(route('test-cases.import.store'), [
            'file' => $file,
            'test_project_id' => $project->id,
            'test_date' => '2026-12-09',
        ])->assertRedirect(route('test-cases.index'));

        $case = TestCaseModel::where('test_id', 'IMP-01')->firstOrFail();

        $this->assertSame('Modul Import', $case->module);
        $this->assertSame('Negatif', $case->type);
        $this->assertSame(TestCaseModel::RESULT_FAILED, $case->result);
        $this->assertSame('QA Import', $case->tester_name);
        $this->assertSame('2026-12-09', $case->test_date->toDateString());
    }

    public function test_update_mode_updates_existing_case_by_test_id(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();

        $existing = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'UPD-01',
            'module' => 'Modul Lama',
            'result' => TestCaseModel::RESULT_NOT_RUN,
            'tester_name' => null,
            'no' => 7,
        ]);

        $csv = implode("\n", [
            'No,Modul,Test ID,Type Test,Script Test (Skenario Uji),Test Result,Nama Tester,Tanggal Uji',
            '99,Modul Baru,UPD-01,Positif,Uji update by Test ID,Passed,QA Update,09/12/2026',
            '100,Modul Baru,UPD-02,Positif,Baris baru saat update,Passed,QA Update,09/12/2026',
        ]);

        $this->actingAs($user)->post(route('test-cases.import.store'), [
            'file' => UploadedFile::fake()->createWithContent('update.csv', $csv),
            'test_project_id' => $project->id,
            'test_date' => '2026-12-09',
            'mode' => 'update',
        ])->assertRedirect(route('test-cases.index'));

        $existing->refresh();
        $this->assertSame('Modul Baru', $existing->module);
        $this->assertSame(TestCaseModel::RESULT_PASSED, $existing->result);
        $this->assertSame('QA Update', $existing->tester_name);
        $this->assertSame('Modul Baru', $existing->module);
        $this->assertSame(7, $existing->no, 'Nomor lama dipertahankan saat update.');

        $this->assertSame(1, TestCaseModel::where('test_id', 'UPD-01')->count());
        $this->assertDatabaseHas('test_cases', ['test_id' => 'UPD-02', 'module' => 'Modul Baru']);
    }

    public function test_excel_with_title_rows_above_header_is_imported(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['DOKUMEN TEST CASE & RINGKASAN UAT'],
            ['Aplikasi: QA App | Work Order: WO-001'],
            [],
            ['No', 'Modul', 'Test ID', 'Type Test', 'Script Test (Skenario Uji)', 'Test Result', 'Nama Tester', 'Tanggal Uji'],
            [1, 'Modul Excel', 'XLS-01', 'Positif', 'Uji import Excel', 'Passed', 'QA Excel', '09/12/2026'],
        ]);

        $tempBase = tempnam(sys_get_temp_dir(), 'uat_');
        $path = $tempBase.'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        try {
            $file = new UploadedFile(
                $path,
                'dokumen-uat.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            );

            $this->actingAs($user)->post(route('test-cases.import.store'), [
                'file' => $file,
                'test_project_id' => $project->id,
                'test_date' => '2026-12-09',
            ])->assertRedirect(route('test-cases.index'));

            $this->assertDatabaseHas('test_cases', [
                'test_id' => 'XLS-01',
                'module' => 'Modul Excel',
                'result' => TestCaseModel::RESULT_PASSED,
            ]);
        } finally {
            @unlink($path);
            @unlink($tempBase);
        }
    }
}
