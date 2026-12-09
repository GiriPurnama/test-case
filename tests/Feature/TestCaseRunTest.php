<?php

namespace Tests\Feature;

use App\Models\TestCase as TestCaseModel;
use App\Models\TestCaseRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestCaseRunTest extends TestCase
{
    use RefreshDatabase;

    public function test_quick_update_records_an_execution_run(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create([
            'result' => TestCaseModel::RESULT_NOT_RUN,
            'test_date' => null,
        ]);

        $this->actingAs($user)->patch(route('test-cases.quick-update', $case), [
            'result' => TestCaseModel::RESULT_FAILED,
            'test_date' => '2026-12-09',
        ])->assertRedirect(route('test-cases.show', $case));

        $run = TestCaseRun::where('test_case_id', $case->id)->firstOrFail();

        $this->assertSame(1, $run->attempt);
        $this->assertSame(TestCaseModel::RESULT_FAILED, $run->result);
        $this->assertSame('2026-12-09', $run->test_date->toDateString());
    }

    public function test_quick_update_without_changes_does_not_record_a_run(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create([
            'result' => TestCaseModel::RESULT_PASSED,
            'test_date' => '2026-12-09',
        ]);

        $this->actingAs($user)->patch(route('test-cases.quick-update', $case), [
            'result' => TestCaseModel::RESULT_PASSED,
            'test_date' => '2026-12-09',
        ])->assertRedirect();

        $this->assertSame(0, TestCaseRun::where('test_case_id', $case->id)->count());
    }

    public function test_manual_run_increments_the_attempt_number(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create([
            'result' => TestCaseModel::RESULT_FAILED,
            'test_date' => '2026-12-08',
        ]);

        $this->actingAs($user)->post(route('test-cases.runs.store', $case), [
            'result' => TestCaseModel::RESULT_PASSED,
            'test_date' => '2026-12-09',
            'notes' => 'Sudah diperbaiki di environment UAT.',
        ])->assertRedirect();

        $runs = TestCaseRun::where('test_case_id', $case->id)->orderBy('attempt')->get();

        $this->assertCount(1, $runs);
        $this->assertSame(1, $runs->first()->attempt);
        $this->assertSame(TestCaseModel::RESULT_PASSED, $runs->first()->result);
        $this->assertSame('Sudah diperbaiki di environment UAT.', $runs->first()->notes);

        $this->assertSame(TestCaseModel::RESULT_PASSED, $case->fresh()->result);
    }

    public function test_detail_page_lists_the_execution_history(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();

        $case->runs()->create([
            'attempt' => 1,
            'result' => TestCaseModel::RESULT_FAILED,
            'test_date' => '2026-12-08',
        ]);

        $this->actingAs($user)
            ->get(route('test-cases.show', $case))
            ->assertOk()
            ->assertSee('Riwayat Eksekusi')
            ->assertSee('Attempt #1');
    }
}
