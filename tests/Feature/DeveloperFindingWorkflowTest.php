<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\TestProject;
use App\Models\UatFinding;
use App\Models\User;
use App\Support\SlaCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeveloperFindingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function developer(): User
    {
        return User::factory()->create(['role' => User::ROLE_DEVELOPER]);
    }

    private function tester(): User
    {
        return User::factory()->create(['role' => User::ROLE_TESTER]);
    }

    public function test_developer_only_sees_findings_assigned_to_them(): void
    {
        $developer = $this->developer();
        $other = $this->developer();

        $mine = UatFinding::create([
            'title' => 'Temuan milik saya',
            'severity' => 'tinggi',
            'priority' => 'high',
            'status' => 'terbuka',
            'assignee_id' => $developer->id,
        ]);

        UatFinding::create([
            'title' => 'Temuan milik rekan',
            'severity' => 'tinggi',
            'priority' => 'high',
            'status' => 'terbuka',
            'assignee_id' => $other->id,
        ]);

        $this->actingAs($developer)
            ->get(route('findings.index'))
            ->assertOk()
            ->assertSee('Temuan milik saya')
            ->assertDontSee('Temuan milik rekan');

        $this->actingAs($developer)
            ->get(route('findings.show', $mine))
            ->assertOk();

        $this->actingAs($developer)
            ->get(route('findings.show', UatFinding::where('title', 'Temuan milik rekan')->firstOrFail()))
            ->assertForbidden();
    }

    public function test_developer_cannot_open_findings_of_others_through_the_board(): void
    {
        $developer = $this->developer();
        $finding = UatFinding::create([
            'title' => 'Temuan milik rekan',
            'severity' => 'tinggi',
            'status' => 'terbuka',
            'assignee_id' => $this->developer()->id,
        ]);

        $this->actingAs($developer)
            ->get(route('findings.board'))
            ->assertOk()
            ->assertDontSee('Temuan milik rekan');
    }

    public function test_assigning_a_developer_makes_them_a_project_member(): void
    {
        $project = TestProject::factory()->create();
        $developer = $this->developer();

        $this->actingAs($this->tester())->post(route('findings.store'), [
            'test_project_id' => $project->id,
            'title' => 'Halaman login error',
            'severity' => 'tinggi',
            'priority' => 'high',
            'status' => 'terbuka',
            'assignee_id' => $developer->id,
        ])->assertRedirect();

        $finding = UatFinding::firstOrFail();

        $this->assertSame($developer->id, $finding->assignee_id);
        $this->assertTrue($project->isMember($developer));
        $this->assertSame('developer', $project->members()->find($developer->id)?->pivot?->role);
    }

    public function test_developer_can_mark_a_finding_as_ready_to_test(): void
    {
        $developer = $this->developer();
        $finding = UatFinding::create([
            'title' => 'Tombol simpan mati',
            'severity' => 'tinggi',
            'priority' => 'high',
            'status' => 'proses',
            'assignee_id' => $developer->id,
        ]);

        $this->actingAs($developer)
            ->patch(route('findings.status', $finding), ['status' => 'siap_uji'])
            ->assertRedirect();

        $finding->refresh();

        $this->assertSame('siap_uji', $finding->status);
        $this->assertNotNull($finding->ready_at);
    }

    public function test_developer_cannot_close_a_finding_without_review(): void
    {
        $developer = $this->developer();
        $finding = UatFinding::create([
            'title' => 'Tombol simpan mati',
            'severity' => 'tinggi',
            'status' => 'proses',
            'assignee_id' => $developer->id,
        ]);

        $this->actingAs($developer)
            ->patch(route('findings.status', $finding), ['status' => 'selesai'])
            ->assertSessionHasErrors('status');

        $this->assertSame('proses', $finding->refresh()->status);
    }

    public function test_ready_to_test_finding_is_sent_to_tester_and_admin(): void
    {
        $project = TestProject::factory()->create();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $tester = $this->tester();
        $developer = $this->developer();

        $project->members()->attach($tester->id, ['role' => 'tester']);

        $finding = UatFinding::create([
            'title' => 'Notifikasi tidak muncul',
            'severity' => 'sedang',
            'priority' => 'medium',
            'status' => 'proses',
            'test_project_id' => $project->id,
            'assignee_id' => $developer->id,
        ]);

        $this->actingAs($developer)
            ->patch(route('findings.status', $finding), ['status' => 'siap_uji'])
            ->assertRedirect();

        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $tester->id,
            'type' => 'ready_to_test',
        ]);

        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $admin->id,
            'type' => 'ready_to_test',
        ]);

        $this->assertSame(
            'Temuan siap diuji: Notifikasi tidak muncul',
            AppNotification::where('type', 'ready_to_test')->firstOrFail()->title
        );
    }

    public function test_tester_can_verify_and_reject_a_ready_to_test_finding(): void
    {
        $tester = $this->tester();
        $finding = UatFinding::create([
            'title' => 'Filter tanggal salah',
            'severity' => 'sedang',
            'status' => 'siap_uji',
            'assignee_id' => $this->developer()->id,
        ]);

        $this->actingAs($tester)
            ->patch(route('findings.status', $finding), ['status' => 'selesai'])
            ->assertRedirect();

        $finding->refresh();

        $this->assertSame('selesai', $finding->status);
        $this->assertNotNull($finding->closed_at);
    }

    public function test_tester_can_send_the_finding_back_to_the_developer(): void
    {
        $tester = $this->tester();
        $developer = $this->developer();
        $finding = UatFinding::create([
            'title' => 'Filter tanggal salah',
            'severity' => 'sedang',
            'status' => 'siap_uji',
            'assignee_id' => $developer->id,
        ]);

        $this->actingAs($tester)
            ->patch(route('findings.status', $finding), ['status' => 'proses'])
            ->assertRedirect();

        $this->assertSame('proses', $finding->refresh()->status);

        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $developer->id,
            'type' => 'status',
        ]);
    }

    public function test_findings_are_sorted_by_priority_work_time_and_deadline_for_developer(): void
    {
        $developer = $this->developer();

        $low = UatFinding::create([
            'title' => 'Prioritas rendah',
            'severity' => 'rendah',
            'priority' => 'low',
            'status' => 'terbuka',
            'assignee_id' => $developer->id,
            'estimated_mandays' => 1,
            'due_date' => now()->addDay(),
        ]);

        $blocker = UatFinding::create([
            'title' => 'Prioritas bloker',
            'severity' => 'kritis',
            'priority' => 'blocker',
            'status' => 'terbuka',
            'assignee_id' => $developer->id,
            'estimated_mandays' => 8,
            'due_date' => now()->addMonth(),
        ]);

        $highFast = UatFinding::create([
            'title' => 'Prioritas tinggi singkat',
            'severity' => 'tinggi',
            'priority' => 'high',
            'status' => 'terbuka',
            'assignee_id' => $developer->id,
            'estimated_mandays' => 1,
            'due_date' => now()->addWeek(),
        ]);

        $highLong = UatFinding::create([
            'title' => 'Prioritas tinggi lama',
            'severity' => 'tinggi',
            'priority' => 'high',
            'status' => 'terbuka',
            'assignee_id' => $developer->id,
            'estimated_mandays' => 5,
            'due_date' => now()->addDays(2),
        ]);

        $response = $this->actingAs($developer)->get(route('findings.index'))->assertOk();

        $response->assertSeeInOrder([
            'Prioritas bloker',
            'Prioritas tinggi singkat',
            'Prioritas tinggi lama',
            'Prioritas rendah',
        ]);

        $this->assertTrue($blocker->exists);
        $this->assertTrue($highFast->exists);
        $this->assertTrue($highLong->exists);
        $this->assertTrue($low->exists);
    }

    public function test_creating_a_finding_uses_priority_for_the_default_timeline(): void
    {
        $this->actingAs($this->tester())->post(route('findings.store'), [
            'title' => 'Gagal menyimpan data',
            'severity' => 'sedang',
            'priority' => 'blocker',
            'status' => 'terbuka',
        ])->assertRedirect();

        $finding = UatFinding::firstOrFail();

        $this->assertSame('blocker', $finding->priority);
        $this->assertNotNull($finding->due_date);
        $this->assertSame(
            SlaCalculator::dueDate('sedang', null, 1)->toDateString(),
            $finding->due_date->toDateString()
        );
    }

    public function test_developer_cannot_change_priority_or_reassign_a_finding(): void
    {
        $developer = $this->developer();
        $finding = UatFinding::create([
            'title' => 'Temuan',
            'severity' => 'sedang',
            'priority' => 'medium',
            'status' => 'terbuka',
            'assignee_id' => $developer->id,
        ]);

        $this->actingAs($developer)
            ->put(route('findings.update', $finding), [
                'title' => 'Temuan',
                'severity' => 'sedang',
                'priority' => 'blocker',
                'status' => 'terbuka',
                'assignee_id' => $this->developer()->id,
            ])
            ->assertSessionHasErrors(['priority', 'assignee_id']);

        $this->assertSame('medium', $finding->refresh()->priority);
    }

    public function test_developer_pages_render_without_error(): void
    {
        $developer = $this->developer();
        $project = TestProject::factory()->create();

        $finding = UatFinding::create([
            'title' => 'Halaman login gagal',
            'severity' => 'tinggi',
            'priority' => 'high',
            'status' => 'proses',
            'test_project_id' => $project->id,
            'assignee_id' => $developer->id,
            'estimated_mandays' => 2,
            'due_date' => now()->addDays(3)->toDateString(),
        ]);

        $project->phases()->create([
            'name' => 'Perbaikan Modul Login',
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->startOfMonth()->addDays(4)->toDateString(),
            'mandays' => 3,
            'status' => 'berjalan',
        ]);

        $this->actingAs($developer)->get(route('dashboard'))->assertOk();
        $this->actingAs($developer)->get(route('findings.index'))->assertOk();
        $this->actingAs($developer)->get(route('findings.board'))->assertOk();
        $this->actingAs($developer)->get(route('findings.create'))->assertOk();
        $this->actingAs($developer)->get(route('findings.edit', $finding))->assertOk();
        $this->actingAs($developer)->get(route('projects.index'))->assertOk();
        $this->actingAs($developer)->get(route('projects.gantt', $project))->assertOk();
        $this->actingAs($developer)->get(route('profile.edit'))->assertOk();
    }

    public function test_sync_command_adds_developers_to_the_project_of_their_findings(): void
    {
        $developer = $this->developer();
        $project = TestProject::factory()->create();

        $finding = new UatFinding([
            'title' => 'Temuan lama',
            'severity' => 'sedang',
            'status' => 'terbuka',
            'test_project_id' => $project->id,
            'assignee_id' => $developer->id,
        ]);

        $finding->saveQuietly();

        $this->assertFalse($project->isMember($developer));

        $this->artisan('uat:sync-developer-memberships')->assertSuccessful();

        $this->assertTrue($project->fresh()->isMember($developer));
    }
}
