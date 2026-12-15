<?php

namespace Tests\Feature;

use App\Models\ModuleApproval;
use App\Models\TestCase as TestCaseModel;
use App\Models\UatCycle;
use App\Models\UatFinding;
use App\Models\User;
use App\Services\TestCaseRunRecorder;
use App\Support\EscalationPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GovernanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_escalation_uses_priority_matrix_before_severity(): void
    {
        $assignee = User::factory()->create();
        $owner = User::factory()->create();
        $case = TestCaseModel::factory()->create();

        $finding = UatFinding::create([
            'test_case_id' => $case->id,
            'title' => 'Blocker',
            'severity' => 'rendah',
            'priority' => 'blocker',
            'status' => 'terbuka',
            'assignee_id' => $assignee->id,
            'created_by' => $owner->id,
            'due_date' => now()->subDays(3),
        ]);

        $recipientIds = EscalationPolicy::recipients($finding)->pluck('id')->all();

        $this->assertContains($assignee->id, $recipientIds);
        $this->assertContains($owner->id, $recipientIds);
    }

    public function test_run_records_build_and_environment(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create([
            'build_version' => 'v2.3.0',
            'environment' => 'staging',
        ]);

        $run = app(TestCaseRunRecorder::class)->record($case, ['result' => TestCaseModel::RESULT_PASSED], $user);

        $this->assertDatabaseHas('test_case_runs', [
            'id' => $run->id,
            'build_version' => 'v2.3.0',
            'environment' => 'staging',
        ]);
    }

    public function test_closed_cycle_blocks_non_admin_edits_when_freezing(): void
    {
        config(['uat.freeze_closed_cycles' => true]);

        $tester = User::factory()->create();
        $case = TestCaseModel::factory()->create([
            'module' => 'Auth',
            'test_id' => 'TC-FREEZE',
            'type' => TestCaseModel::TYPES[0],
            'script_test' => 'Langkah uji',
            'result' => TestCaseModel::RESULT_NOT_RUN,
        ]);
        $cycle = UatCycle::create([
            'name' => 'Round Tutup',
            'status' => 'ditutup',
            'closed_at' => now(),
        ]);
        $cycle->testCases()->attach($case->id);

        $this->actingAs($tester)
            ->from(route('test-cases.show', $case))
            ->put(route('test-cases.update', $case), [
                'module' => 'Auth',
                'test_id' => 'TC-FREEZE',
                'type' => TestCaseModel::TYPES[0],
                'script_test' => 'Langkah uji diubah',
                'result' => TestCaseModel::RESULT_NOT_RUN,
            ])
            ->assertSessionHasErrors('change');

        $this->assertSame('Langkah uji', $case->fresh()->script_test);
    }

    public function test_admin_can_edit_closed_cycle_when_freezing(): void
    {
        config(['uat.freeze_closed_cycles' => true]);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $case = TestCaseModel::factory()->create([
            'module' => 'Auth',
            'test_id' => 'TC-FREEZE-ADMIN',
            'type' => TestCaseModel::TYPES[0],
            'script_test' => 'Langkah uji',
            'result' => TestCaseModel::RESULT_NOT_RUN,
        ]);
        $cycle = UatCycle::create([
            'name' => 'Round Tutup Admin',
            'status' => 'ditutup',
            'closed_at' => now(),
        ]);
        $cycle->testCases()->attach($case->id);

        $this->actingAs($admin)
            ->put(route('test-cases.update', $case), [
                'module' => 'Auth',
                'test_id' => 'TC-FREEZE-ADMIN',
                'type' => TestCaseModel::TYPES[0],
                'script_test' => 'Langkah uji diperbaiki',
                'result' => TestCaseModel::RESULT_NOT_RUN,
            ])
            ->assertRedirect();

        $this->assertSame('Langkah uji diperbaiki', $case->fresh()->script_test);
    }

    public function test_approval_records_who_approved(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->post(route('approvals.store'), [
                'module' => 'Pembayaran',
                'approver_name' => 'Budi',
                'status' => 'disetujui',
            ])
            ->assertRedirect();

        $approval = ModuleApproval::where('module', 'Pembayaran')->firstOrFail();

        $this->assertSame($admin->id, $approval->approved_by);
        $this->assertNotNull($approval->approved_at);
    }
}
