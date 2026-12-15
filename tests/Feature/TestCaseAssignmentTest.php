<?php

namespace Tests\Feature;

use App\Mail\TestCaseAssigned;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TestCaseAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_test_case_can_be_assigned_to_a_tester(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $tester = User::factory()->create(['name' => 'Tester Satu']);
        $case = TestCaseModel::factory()->create(['tester_id' => null, 'tester_name' => null]);

        $this->actingAs($user)->patch(route('test-cases.assign', $case), [
            'tester_id' => $tester->id,
        ])->assertRedirect();

        $case->refresh();

        $this->assertSame($tester->id, $case->tester_id);
        $this->assertSame('Tester Satu', $case->tester_name);
        $this->assertNotNull($case->assigned_at);

        Mail::assertQueued(TestCaseAssigned::class);
    }

    public function test_assignment_can_be_released(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $tester = User::factory()->create();
        $case = TestCaseModel::factory()->create(['tester_id' => $tester->id, 'tester_name' => $tester->name]);

        $this->actingAs($user)->patch(route('test-cases.assign', $case), [
            'tester_id' => null,
        ])->assertRedirect();

        $case->refresh();

        $this->assertNull($case->tester_id);
        $this->assertNull($case->tester_name);
    }

    public function test_bulk_update_can_assign_a_tester(): void
    {
        $user = User::factory()->create();
        $tester = User::factory()->create(['name' => 'QA Bulk']);
        $cases = TestCaseModel::factory()->count(2)->create(['tester_id' => null]);

        $this->actingAs($user)->post(route('test-cases.bulk-update'), [
            'ids' => $cases->pluck('id')->all(),
            'tester_id' => $tester->id,
        ])->assertRedirect();

        foreach ($cases as $case) {
            $case->refresh();

            $this->assertSame($tester->id, $case->tester_id);
            $this->assertSame('QA Bulk', $case->tester_name);
        }
    }

    public function test_test_case_list_can_be_filtered_by_tester(): void
    {
        $user = User::factory()->create();
        $tester = User::factory()->create();

        $owned = TestCaseModel::factory()->create(['test_id' => 'OWNED-01', 'tester_id' => $tester->id]);
        TestCaseModel::factory()->create(['test_id' => 'OTHER-01']);

        $this->actingAs($user)
            ->get(route('test-cases.index', ['tester_id' => $tester->id]))
            ->assertOk()
            ->assertSee('OWNED-01')
            ->assertDontSee('OTHER-01');
    }
}
