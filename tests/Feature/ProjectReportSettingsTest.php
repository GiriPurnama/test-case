<?php

namespace Tests\Feature;

use App\Models\TestProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjectReportSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_report_color_logo_and_signoff_are_saved(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $project = TestProject::factory()->create();

        $this->actingAs($user)->put(route('projects.update', $project), [
            'name' => $project->name,
            'application_name' => 'Aplikasi Laporan',
            'cover_color' => '#123456',
            'logo_file' => UploadedFile::fake()->image('logo.png', 300, 120),
            'signoff_prepared_name' => 'Dewi Penyusun',
            'signoff_prepared_position' => 'QA Lead',
            'signoff_tested_name' => 'Budi Penguji',
            'signoff_tested_position' => 'QA Engineer',
            'signoff_approved_name' => 'Sari Manajer',
            'signoff_approved_position' => 'IT Manager',
        ])->assertRedirect(route('projects.index'));

        $project->refresh();

        $this->assertSame('#123456', $project->cover_color);
        $this->assertSame('#123456', $project->coverColor());
        $this->assertSame('Dewi Penyusun', $project->signoffPerson('prepared', 'name'));
        $this->assertSame('QA Lead', $project->signoffPerson('prepared', 'position'));
        $this->assertSame('Budi Penguji', $project->signoffPerson('tested', 'name'));
        $this->assertSame('Sari Manajer', $project->signoffPerson('approved', 'name'));
        $this->assertNotNull($project->logo_path);
        Storage::disk('local')->assertExists($project->logo_path);

        $this->actingAs($user)
            ->get(route('projects.edit', $project))
            ->assertOk()
            ->assertSee('Pengaturan Laporan')
            ->assertSee('#123456')
            ->assertSee('Dewi Penyusun');
    }

    public function test_invalid_cover_color_is_rejected(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();

        $this->actingAs($user)->put(route('projects.update', $project), [
            'name' => $project->name,
            'cover_color' => 'biru',
        ])->assertSessionHasErrors('cover_color');
    }

    public function test_pdf_export_uses_project_signoff_defaults(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $project = TestProject::factory()->create([
            'cover_color' => '#654321',
            'signoff' => [
                'prepared' => ['name' => 'Dewi Penyusun', 'position' => 'QA Lead'],
                'tested' => ['name' => 'Budi Penguji', 'position' => 'QA Engineer'],
                'approved' => ['name' => 'Sari Manajer', 'position' => 'IT Manager'],
            ],
        ]);

        $response = $this->actingAs($user)->get(route('export.pdf', [
            'period' => 'daily',
            'date' => '2026-12-09',
            'project_id' => $project->id,
            'include_signoff' => 1,
        ]));

        $response->assertOk();
        $content = (string) $response->streamedContent();
        $this->assertStringStartsWith('%PDF-', $content);
    }
}
