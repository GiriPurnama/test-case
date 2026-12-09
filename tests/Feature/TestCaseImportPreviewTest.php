<?php

namespace Tests\Feature;

use App\Models\TestCase as TestCaseModel;
use App\Models\TestProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TestCaseImportPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_does_not_save_and_confirm_saves(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $project = TestProject::factory()->create();

        $csv = implode("\n", [
            'No,Modul,Test ID,Type Test,Script Test (Skenario Uji),Test Result,Nama Tester,Tanggal Uji',
            '1,Modul Preview,PREV-01,Positif,Uji pratinjau import,Passed,QA Preview,09/12/2026',
            '2,Modul Preview,PREV-02,Negatif,Uji pratinjau kedua,Failed,QA Preview,09/12/2026',
        ]);

        $response = $this->actingAs($user)->post(route('test-cases.import.preview'), [
            'file' => UploadedFile::fake()->createWithContent('preview.csv', $csv),
            'test_project_id' => $project->id,
            'test_date' => '2026-12-09',
        ]);

        $response->assertOk()
            ->assertSee('Pratinjau Import')
            ->assertSee('PREV-01')
            ->assertSee('PREV-02')
            ->assertSee('Baris Baru');

        $this->assertSame(0, TestCaseModel::count(), 'Pratinjau tidak boleh menyimpan data.');

        preg_match('/name="token" value="([^"]+)"/', $response->getContent(), $match);
        $this->assertNotEmpty($match[1] ?? null);

        $this->assertTrue(Storage::disk('local')->exists('imports/'.$match[1]));

        $this->actingAs($user)->post(route('test-cases.import.confirm'), [
            'token' => $match[1],
            'test_project_id' => $project->id,
            'test_date' => '2026-12-09',
            'mode' => 'create',
        ])->assertRedirect(route('test-cases.index'));

        $this->assertDatabaseHas('test_cases', ['test_id' => 'PREV-01', 'result' => TestCaseModel::RESULT_PASSED]);
        $this->assertDatabaseHas('test_cases', ['test_id' => 'PREV-02', 'result' => TestCaseModel::RESULT_FAILED]);
        $this->assertFalse(Storage::disk('local')->exists('imports/'.$match[1]));
    }

    public function test_preview_marks_existing_rows_for_update(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $project = TestProject::factory()->create();

        TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'UPD-PREV',
            'module' => 'Modul Lama',
            'result' => TestCaseModel::RESULT_NOT_RUN,
        ]);

        $csv = implode("\n", [
            'No,Modul,Test ID,Type Test,Script Test (Skenario Uji),Test Result,Nama Tester,Tanggal Uji',
            '1,Modul Baru,UPD-PREV,Positif,Uji update pratinjau,Passed,QA Preview,09/12/2026',
            '2,Modul Baru,UPD-PREV-NEW,Positif,Baris baru,Failed,QA Preview,09/12/2026',
        ]);

        $response = $this->actingAs($user)->post(route('test-cases.import.preview'), [
            'file' => UploadedFile::fake()->createWithContent('preview-update.csv', $csv),
            'test_project_id' => $project->id,
            'mode' => 'update',
        ]);

        $response->assertOk()
            ->assertSee('Diperbarui')
            ->assertSee('Akan Diperbarui');

        preg_match('/name="token" value="([^"]+)"/', $response->getContent(), $match);

        $this->actingAs($user)->post(route('test-cases.import.confirm'), [
            'token' => $match[1],
            'test_project_id' => $project->id,
            'mode' => 'update',
        ])->assertRedirect(route('test-cases.index'));

        $this->assertDatabaseHas('test_cases', [
            'test_id' => 'UPD-PREV',
            'module' => 'Modul Baru',
            'result' => TestCaseModel::RESULT_PASSED,
        ]);
        $this->assertDatabaseHas('test_cases', ['test_id' => 'UPD-PREV-NEW']);
    }

    public function test_confirm_rejects_missing_preview_file(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();

        $this->actingAs($user)->post(route('test-cases.import.confirm'), [
            'token' => 'tidak-ada.csv',
            'test_project_id' => $project->id,
        ])->assertRedirect(route('test-cases.import'))
            ->assertSessionHasErrors('file');

        $this->assertSame(0, TestCaseModel::count());
    }
}
