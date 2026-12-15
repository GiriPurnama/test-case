<?php

namespace Tests\Feature;

use App\Models\ChangeLog;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestProject;
use App\Models\UatCycle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    public function test_observer_records_creation_update_and_deletion(): void
    {
        $requirement = Requirement::create([
            'code' => 'REQ-AUDIT-1',
            'title' => 'Requirement awal',
            'description' => 'Deskripsi awal',
        ]);

        $this->assertDatabaseHas('change_logs', [
            'auditable_type' => Requirement::class,
            'auditable_id' => $requirement->id,
            'action' => ChangeLog::ACTION_CREATED,
        ]);

        $requirement->update(['title' => 'Requirement diperbarui']);

        $log = ChangeLog::query()
            ->where('auditable_type', Requirement::class)
            ->where('auditable_id', $requirement->id)
            ->where('action', ChangeLog::ACTION_UPDATED)
            ->firstOrFail();

        $this->assertSame('Requirement awal', $log->changes['title']['old'] ?? null);
        $this->assertSame('Requirement diperbarui', $log->changes['title']['new'] ?? null);

        $requirement->delete();

        $this->assertDatabaseHas('change_logs', [
            'auditable_type' => Requirement::class,
            'auditable_id' => $requirement->id,
            'action' => ChangeLog::ACTION_DELETED,
        ]);
    }

    public function test_observer_ignores_sensitive_columns(): void
    {
        $case = TestCaseModel::factory()->create();

        $case->update(['module' => 'Auth']);

        $log = ChangeLog::query()
            ->where('auditable_type', TestCaseModel::class)
            ->where('auditable_id', $case->id)
            ->where('action', ChangeLog::ACTION_UPDATED)
            ->firstOrFail();

        $this->assertArrayNotHasKey('password', $log->changes ?? []);
        $this->assertArrayNotHasKey('remember_token', $log->changes ?? []);
    }

    public function test_admin_can_open_audit_trail_page(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Requirement::create(['code' => 'REQ-AUDIT-2', 'title' => 'Requirement audit']);

        $this->actingAs($admin)
            ->get(route('audit-trail.index'))
            ->assertOk()
            ->assertSee('Jejak Audit')
            ->assertSee('Requirement');
    }

    public function test_non_admin_cannot_open_audit_trail_page(): void
    {
        $tester = User::factory()->create(['role' => User::ROLE_TESTER]);

        $this->actingAs($tester)
            ->get(route('audit-trail.index'))
            ->assertForbidden();
    }

    public function test_change_during_active_cycle_notifies_cycle_participants(): void
    {
        $tester = User::factory()->create(['role' => User::ROLE_TESTER]);
        $project = TestProject::factory()->create();
        $project->members()->attach($tester->id, ['role' => 'tester']);

        $case = TestCaseModel::factory()->create(['test_project_id' => $project->id]);

        $cycle = UatCycle::create([
            'name' => 'Ronde Aktif',
            'status' => 'aktif',
            'created_by' => $tester->id,
        ]);
        $cycle->testCases()->attach($case->id);

        $this->actingAs($tester)
            ->put(route('test-cases.update', $case), [
                'module' => $case->module,
                'test_id' => $case->test_id,
                'type' => $case->type,
                'script_test' => 'Langkah uji diubah saat ronde berjalan',
                'result' => $case->result,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $tester->id,
            'type' => 'change',
        ]);
    }
}
