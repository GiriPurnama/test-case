<?php

namespace Tests\Feature;

use App\Models\TestCase as TestCaseModel;
use App\Models\UatCycle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UatCycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_cycle_can_be_created(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('cycles.store'), [
            'name' => 'UAT Round 2',
            'description' => 'Pengujian putaran kedua',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'status' => 'aktif',
        ])->assertRedirect(route('cycles.index'));

        $this->assertDatabaseHas('uat_cycles', ['name' => 'UAT Round 2', 'status' => 'aktif']);
    }

    public function test_test_cases_can_be_assigned_to_a_cycle(): void
    {
        $user = User::factory()->create();
        $cycle = UatCycle::create(['name' => 'Round 1', 'status' => 'aktif']);
        $cases = TestCaseModel::factory()->count(2)->create();

        $this->actingAs($user)->post(route('cycles.assign', $cycle), [
            'ids' => $cases->pluck('id')->all(),
        ])->assertRedirect();

        $this->assertSame(2, $cycle->fresh()->testCases()->count());
    }

    public function test_bulk_action_can_add_selected_cases_to_a_cycle(): void
    {
        $user = User::factory()->create();
        $cycle = UatCycle::create(['name' => 'Round 3', 'status' => 'aktif']);
        $selected = TestCaseModel::factory()->create(['test_id' => 'CYCLE-01']);
        $other = TestCaseModel::factory()->create(['test_id' => 'CYCLE-02']);

        $this->actingAs($user)->post(route('test-cases.bulk-assign-cycle'), [
            'ids' => [$selected->id],
            'cycle_id' => $cycle->id,
        ])->assertRedirect();

        $this->assertTrue($cycle->fresh()->testCases->contains($selected));
        $this->assertFalse($cycle->fresh()->testCases->contains($other));
    }

    public function test_cycle_progress_is_shown_on_the_index(): void
    {
        $user = User::factory()->create();
        $cycle = UatCycle::create(['name' => 'Round Progres', 'status' => 'aktif']);

        TestCaseModel::factory()->create(['result' => TestCaseModel::RESULT_PASSED]);
        TestCaseModel::factory()->create(['result' => TestCaseModel::RESULT_FAILED]);
        TestCaseModel::factory()->create(['result' => TestCaseModel::RESULT_NOT_RUN]);

        $cycle->testCases()->attach(
            TestCaseModel::query()->pluck('id')->all()
        );

        $this->actingAs($user)
            ->get(route('cycles.index'))
            ->assertOk()
            ->assertSee('Round Progres')
            ->assertSee('66.7%');
    }

    public function test_test_case_list_can_be_filtered_by_cycle(): void
    {
        $user = User::factory()->create();
        $cycle = UatCycle::create(['name' => 'Round Filter', 'status' => 'aktif']);

        $linked = TestCaseModel::factory()->create(['test_id' => 'IN-CYCLE']);
        $linked->cycles()->attach($cycle->id);
        TestCaseModel::factory()->create(['test_id' => 'NOT-IN-CYCLE']);

        $this->actingAs($user)
            ->get(route('test-cases.index', ['cycle_id' => $cycle->id]))
            ->assertOk()
            ->assertSee('IN-CYCLE')
            ->assertDontSee('NOT-IN-CYCLE');
    }
}
