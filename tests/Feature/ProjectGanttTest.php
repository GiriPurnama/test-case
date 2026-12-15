<?php

namespace Tests\Feature;

use App\Models\ProjectPhase;
use App\Models\TestProject;
use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectGanttTest extends TestCase
{
    use RefreshDatabase;

    public function test_gantt_page_shows_phases_issues_and_mandays(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $project = TestProject::factory()->create(['name' => 'Proyek Gantt']);

        $project->phases()->create([
            'name' => 'Development Modul Login',
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->startOfMonth()->addDays(9)->toDateString(),
            'mandays' => 5,
            'status' => 'berjalan',
            'sort_order' => 1,
        ]);

        UatFinding::create([
            'title' => 'Gagal login',
            'severity' => 'tinggi',
            'priority' => 'high',
            'status' => 'proses',
            'test_project_id' => $project->id,
            'estimated_mandays' => 2,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        $this->actingAs($admin)
            ->get(route('projects.gantt', $project))
            ->assertOk()
            ->assertSee('Gantt Chart')
            ->assertSee('Development Modul Login')
            ->assertSee('Gagal login')
            ->assertSee('5,0 md');
    }

    public function test_phase_can_be_created_and_removed(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $project = TestProject::factory()->create();

        $this->actingAs($admin)
            ->post(route('projects.phases.store', $project), [
                'name' => 'Testing',
                'start_date' => '2026-01-05',
                'end_date' => '2026-01-09',
                'mandays' => 3,
                'status' => 'belum_mulai',
            ])
            ->assertRedirect(route('projects.gantt', $project));

        $phase = $project->phases()->firstOrFail();

        $this->assertSame('Testing', $phase->name);
        $this->assertSame(3.0, (float) $phase->mandays);

        $this->actingAs($admin)
            ->delete(route('projects.phases.destroy', [$project, $phase]))
            ->assertRedirect(route('projects.gantt', $project));

        $this->assertDatabaseMissing('project_phases', ['id' => $phase->id]);
    }

    public function test_phase_dates_must_be_ordered(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $project = TestProject::factory()->create();

        $this->actingAs($admin)
            ->post(route('projects.phases.store', $project), [
                'name' => 'Testing',
                'start_date' => '2026-01-09',
                'end_date' => '2026-01-05',
                'status' => 'belum_mulai',
            ])
            ->assertSessionHasErrors('end_date');
    }

    public function test_developer_cannot_manage_phases(): void
    {
        $developer = User::factory()->create(['role' => User::ROLE_DEVELOPER]);
        $project = TestProject::factory()->create();

        $this->actingAs($developer)
            ->post(route('projects.phases.store', $project), [
                'name' => 'Testing',
                'start_date' => '2026-01-05',
                'end_date' => '2026-01-09',
                'status' => 'belum_mulai',
            ])
            ->assertForbidden();
    }

    public function test_gantt_page_is_not_visible_to_users_outside_the_project(): void
    {
        $developer = User::factory()->create(['role' => User::ROLE_DEVELOPER]);
        $project = TestProject::factory()->create();
        $project->members()->attach(User::factory()->create()->id, ['role' => 'tester']);

        $this->actingAs($developer)
            ->get(route('projects.gantt', $project))
            ->assertForbidden();
    }

    public function test_phase_duration_and_overdue_state(): void
    {
        $phase = new ProjectPhase([
            'start_date' => '2026-01-05',
            'end_date' => '2026-01-09',
            'status' => 'berjalan',
        ]);

        $this->assertSame(5, $phase->durationInDays());
        $this->assertTrue($phase->isOverdue());
    }

    public function test_only_project_members_can_manage_phases(): void
    {
        $project = TestProject::factory()->create();
        $member = User::factory()->create(['role' => User::ROLE_TESTER]);
        $outsider = User::factory()->create(['role' => User::ROLE_TESTER]);

        $project->members()->attach($member->id, ['role' => 'tester']);

        $this->actingAs($member)
            ->post(route('projects.phases.store', $project), [
                'name' => 'Fase oleh anggota',
                'start_date' => '2026-01-05',
                'end_date' => '2026-01-09',
                'status' => 'belum_mulai',
            ])
            ->assertRedirect(route('projects.gantt', $project));

        $this->actingAs($outsider)
            ->post(route('projects.phases.store', $project), [
                'name' => 'Fase oleh non anggota',
                'start_date' => '2026-01-05',
                'end_date' => '2026-01-09',
                'status' => 'belum_mulai',
            ])
            ->assertForbidden();
    }

    public function test_gantt_shows_baseline_and_critical_phases(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $project = TestProject::factory()->create();

        $project->phases()->create([
            'name' => 'Fase Kritis',
            'start_date' => '2026-01-05',
            'end_date' => '2026-01-09',
            'baseline_start_date' => '2026-01-05',
            'baseline_end_date' => '2026-01-07',
            'mandays' => 3,
            'status' => 'berjalan',
            'sort_order' => 1,
        ]);

        $project->phases()->create([
            'name' => 'Fase Berikutnya',
            'start_date' => '2026-01-09',
            'end_date' => '2026-01-15',
            'mandays' => 4,
            'status' => 'belum_mulai',
            'sort_order' => 2,
        ]);

        $this->actingAs($admin)
            ->get(route('projects.gantt', $project))
            ->assertOk()
            ->assertSee('Kritis')
            ->assertSee('Melewati rencana')
            ->assertSee('Rencana Awal');
    }

    public function test_gantt_can_be_exported_as_pdf(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $project = TestProject::factory()->create();

        $project->phases()->create([
            'name' => 'Fase PDF',
            'start_date' => '2026-01-05',
            'end_date' => '2026-01-09',
            'mandays' => 3,
            'status' => 'berjalan',
        ]);

        $response = $this->actingAs($admin)->get(route('projects.gantt.export.pdf', $project));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
    }

    public function test_phase_can_store_baseline_dates(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $project = TestProject::factory()->create();

        $this->actingAs($admin)
            ->post(route('projects.phases.store', $project), [
                'name' => 'Fase dengan baseline',
                'start_date' => '2026-01-05',
                'end_date' => '2026-01-09',
                'baseline_start_date' => '2026-01-01',
                'baseline_end_date' => '2026-01-05',
                'status' => 'belum_mulai',
            ])
            ->assertRedirect(route('projects.gantt', $project));

        $phase = $project->phases()->firstOrFail();

        $this->assertTrue($phase->hasBaseline());
        $this->assertTrue($phase->isSlipped());
    }

    public function test_phase_can_store_owner_dependency_and_actuals(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $project = TestProject::factory()->create();
        $owner = User::factory()->create();

        $first = $project->phases()->create([
            'name' => 'Fase Pertama',
            'start_date' => '2026-01-05',
            'end_date' => '2026-01-09',
            'mandays' => 3,
            'status' => 'berjalan',
            'sort_order' => 1,
        ]);

        $this->actingAs($admin)
            ->post(route('projects.phases.store', $project), [
                'name' => 'Fase Kedua',
                'start_date' => '2026-01-10',
                'end_date' => '2026-01-15',
                'owner_id' => $owner->id,
                'depends_on_id' => $first->id,
                'actual_start_date' => '2026-01-10',
                'actual_end_date' => '2026-01-16',
                'actual_mandays' => 5,
                'mandays' => 3,
                'status' => 'selesai',
            ])
            ->assertRedirect(route('projects.gantt', $project));

        $phase = $project->phases()->where('name', 'Fase Kedua')->firstOrFail();

        $this->assertSame($owner->id, $phase->owner_id);
        $this->assertSame($first->id, $phase->depends_on_id);
        $this->assertSame(2.0, $phase->mandayVariance());
    }

    public function test_phase_cannot_depend_on_itself(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $project = TestProject::factory()->create();
        $phase = $project->phases()->create([
            'name' => 'Fase',
            'start_date' => '2026-01-05',
            'end_date' => '2026-01-09',
            'status' => 'berjalan',
        ]);

        $this->actingAs($admin)
            ->put(route('projects.phases.update', [$project, $phase]), [
                'name' => 'Fase',
                'start_date' => '2026-01-05',
                'end_date' => '2026-01-09',
                'depends_on_id' => $phase->id,
                'status' => 'berjalan',
            ])
            ->assertSessionHasErrors('depends_on_id');
    }

    public function test_gantt_shows_today_marker_and_zoom_controls(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $project = TestProject::factory()->create();

        $project->phases()->create([
            'name' => 'Fase Hari Ini',
            'start_date' => now()->subDays(3)->toDateString(),
            'end_date' => now()->addDays(3)->toDateString(),
            'mandays' => 3,
            'status' => 'berjalan',
        ]);

        $this->actingAs($admin)
            ->get(route('projects.gantt', ['project' => $project, 'zoom' => 'compact']))
            ->assertOk()
            ->assertSee('gantt-today', false)
            ->assertSee('Padat')
            ->assertSee('gantt-compact', false);
    }
}
