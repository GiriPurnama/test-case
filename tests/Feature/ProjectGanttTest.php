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
}
