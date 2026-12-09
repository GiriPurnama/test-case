<?php

namespace Tests\Feature;

use App\Models\TestCase as TestCaseModel;
use App\Models\TestCaseAudit;
use App\Models\TestProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestCaseBulkUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_update_changes_results_and_writes_audit(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();
        $cases = TestCaseModel::factory()->count(2)->create([
            'test_project_id' => $project->id,
            'result' => TestCaseModel::RESULT_NOT_RUN,
            'test_date' => null,
        ]);

        $this->actingAs($user)->post(route('test-cases.bulk-update'), [
            'ids' => $cases->pluck('id')->all(),
            'result' => TestCaseModel::RESULT_PASSED,
            'tester_name' => 'QA Bulk',
            'test_date' => '2026-12-09',
        ])->assertRedirect();

        foreach ($cases as $case) {
            $case->refresh();
            $this->assertSame(TestCaseModel::RESULT_PASSED, $case->result);
            $this->assertSame('QA Bulk', $case->tester_name);
            $this->assertSame('2026-12-09', $case->test_date->toDateString());
        }

        $this->assertSame(2, TestCaseAudit::where('action', TestCaseAudit::ACTION_BULK_UPDATED)->count());
        $audit = TestCaseAudit::where('test_case_id', $cases->first()->id)->firstOrFail();
        $this->assertArrayHasKey('result', $audit->changes);
    }

    public function test_bulk_copy_duplicates_cases_as_not_run(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();
        $cases = TestCaseModel::factory()->count(2)->create([
            'test_project_id' => $project->id,
            'test_id' => 'CP-01',
            'result' => TestCaseModel::RESULT_PASSED,
            'actual_result' => 'Hasil lama',
            'tester_name' => 'QA Lama',
            'test_date' => '2026-12-01',
        ]);

        $this->actingAs($user)->post(route('test-cases.bulk-copy'), [
            'ids' => $cases->pluck('id')->all(),
            'copy_date' => '2026-12-10',
        ])->assertRedirect();

        $copies = TestCaseModel::where('test_id', 'CP-01-COPY')->get();
        $this->assertCount(2, $copies);

        foreach ($copies as $copy) {
            $this->assertSame(TestCaseModel::RESULT_NOT_RUN, $copy->result);
            $this->assertNull($copy->actual_result);
            $this->assertNull($copy->tester_name);
            $this->assertSame('2026-12-10', $copy->test_date->toDateString());
        }
    }

    public function test_bulk_delete_removes_selected_cases_only(): void
    {
        $user = User::factory()->create();
        $cases = TestCaseModel::factory()->count(2)->create();
        $keep = TestCaseModel::factory()->create();

        $this->actingAs($user)->post(route('test-cases.bulk-delete'), [
            'ids' => $cases->pluck('id')->all(),
        ])->assertRedirect();

        foreach ($cases as $case) {
            $this->assertDatabaseMissing('test_cases', ['id' => $case->id]);
        }

        $this->assertDatabaseHas('test_cases', ['id' => $keep->id]);
    }

    public function test_bulk_update_requires_at_least_one_change(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();

        $this->actingAs($user)
            ->post(route('test-cases.bulk-update'), ['ids' => [$case->id]])
            ->assertSessionHasErrors('bulk');

        $this->assertSame(TestCaseModel::RESULT_NOT_RUN, $case->fresh()->result);
    }

    public function test_bulk_update_with_select_all_updates_every_case_matching_the_filter(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();

        $matching = TestCaseModel::factory()->count(3)->create([
            'test_project_id' => $project->id,
            'module' => 'Login',
            'result' => TestCaseModel::RESULT_NOT_RUN,
            'test_date' => null,
        ]);

        $other = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'module' => 'Invoice',
            'result' => TestCaseModel::RESULT_NOT_RUN,
            'test_date' => null,
        ]);

        $this->actingAs($user)->post(route('test-cases.bulk-update'), [
            'select_all' => 1,
            'ids' => [],
            'filter' => ['module' => 'Login'],
            'result' => TestCaseModel::RESULT_PASSED,
        ])->assertRedirect();

        foreach ($matching as $case) {
            $this->assertSame(TestCaseModel::RESULT_PASSED, $case->fresh()->result);
        }

        $this->assertSame(TestCaseModel::RESULT_NOT_RUN, $other->fresh()->result);
    }

    public function test_bulk_update_with_select_all_follows_the_active_search(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();

        $found = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'TC-FOUND',
            'result' => TestCaseModel::RESULT_NOT_RUN,
            'test_date' => null,
        ]);

        $missing = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'TC-OTHER',
            'result' => TestCaseModel::RESULT_NOT_RUN,
            'test_date' => null,
        ]);

        $this->actingAs($user)->post(route('test-cases.bulk-update'), [
            'select_all' => 1,
            'ids' => [],
            'filter' => ['q' => 'FOUND'],
            'result' => TestCaseModel::RESULT_PASSED,
        ])->assertRedirect();

        $this->assertSame(TestCaseModel::RESULT_PASSED, $found->fresh()->result);
        $this->assertSame(TestCaseModel::RESULT_NOT_RUN, $missing->fresh()->result);
    }

    public function test_bulk_update_with_manual_selection_only_updates_checked_cases(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();

        $checked = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'module' => 'Login',
            'result' => TestCaseModel::RESULT_NOT_RUN,
            'test_date' => null,
        ]);

        $unchecked = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'module' => 'Login',
            'result' => TestCaseModel::RESULT_NOT_RUN,
            'test_date' => null,
        ]);

        $this->actingAs($user)->post(route('test-cases.bulk-update'), [
            'select_all' => 0,
            'ids' => [$checked->id],
            'filter' => ['module' => 'Login'],
            'result' => TestCaseModel::RESULT_PASSED,
        ])->assertRedirect();

        $this->assertSame(TestCaseModel::RESULT_PASSED, $checked->fresh()->result);
        $this->assertSame(TestCaseModel::RESULT_NOT_RUN, $unchecked->fresh()->result);
    }

    public function test_bulk_delete_with_select_all_removes_every_case_matching_the_filter(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();

        $matching = TestCaseModel::factory()->count(2)->create([
            'test_project_id' => $project->id,
            'module' => 'Login',
        ]);

        $keep = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'module' => 'Invoice',
        ]);

        $this->actingAs($user)->post(route('test-cases.bulk-delete'), [
            'select_all' => 1,
            'ids' => [],
            'filter' => ['module' => 'Login'],
        ])->assertRedirect();

        foreach ($matching as $case) {
            $this->assertDatabaseMissing('test_cases', ['id' => $case->id]);
        }

        $this->assertDatabaseHas('test_cases', ['id' => $keep->id]);
    }
}
