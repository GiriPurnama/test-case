<?php

namespace Tests\Feature;

use App\Models\TestCase as TestCaseModel;
use App\Models\TestProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestCaseIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_lists_test_cases_ordered_by_number(): void
    {
        $user = User::factory()->create();

        TestCaseModel::factory()->create(['no' => 5, 'test_id' => 'TC-005', 'test_date' => '2026-12-05']);
        TestCaseModel::factory()->create(['no' => 1, 'test_id' => 'TC-001', 'test_date' => '2026-12-09']);
        TestCaseModel::factory()->create(['no' => 3, 'test_id' => 'TC-003', 'test_date' => '2026-12-01']);

        $response = $this->actingAs($user)->get(route('test-cases.index'));

        $response->assertOk();
        $response->assertSeeInOrder(['TC-001', 'TC-003', 'TC-005']);
    }

    public function test_index_keeps_number_order_when_filtered(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();

        TestCaseModel::factory()->create(['no' => 4, 'test_id' => 'TC-A', 'test_project_id' => $project->id]);
        TestCaseModel::factory()->create(['no' => 2, 'test_id' => 'TC-B', 'test_project_id' => $project->id]);
        TestCaseModel::factory()->create(['no' => 9, 'test_id' => 'TC-C', 'test_project_id' => $project->id]);

        $response = $this->actingAs($user)->get(route('test-cases.index', ['project_id' => $project->id]));

        $response->assertOk();
        $response->assertSeeInOrder(['TC-B', 'TC-A', 'TC-C']);
    }

    public function test_index_places_cases_without_number_at_the_end(): void
    {
        $user = User::factory()->create();

        TestCaseModel::factory()->create(['no' => 7, 'test_id' => 'TC-NUMBERED']);
        TestCaseModel::factory()->create(['no' => null, 'test_id' => 'TC-UNNUMBERED']);

        $response = $this->actingAs($user)->get(route('test-cases.index'));

        $response->assertOk();
        $response->assertSeeInOrder(['TC-NUMBERED', 'TC-UNNUMBERED']);
    }

    public function test_index_exposes_the_filtered_total_for_select_all(): void
    {
        $user = User::factory()->create();

        TestCaseModel::factory()->count(3)->create(['module' => 'Login']);
        TestCaseModel::factory()->count(2)->create(['module' => 'Invoice']);

        $response = $this->actingAs($user)->get(route('test-cases.index', ['module' => 'Login']));

        $response->assertOk();
        $response->assertSee('data-total="3"', false);
    }

    public function test_bulk_form_carries_the_active_filter_for_select_all(): void
    {
        $user = User::factory()->create();

        TestCaseModel::factory()->create(['module' => 'Login']);

        $response = $this->actingAs($user)->get(route('test-cases.index', [
            'module' => 'Login',
            'q' => 'pencarian',
        ]));

        $response->assertOk();
        $response->assertSee('name="select_all" id="bulkSelectAll" value="0"', false);
        $response->assertSee('name="filter[module]" value="Login"', false);
        $response->assertSee('name="filter[q]" value="pencarian"', false);
    }

    public function test_bulk_toolbar_is_laid_out_in_header_and_fields_rows(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('test-cases.index'));

        $response->assertOk();
        $response->assertSee('class="bulk-head"', false);
        $response->assertSee('class="bulk-fields"', false);
        $response->assertSee('class="bulk-actions"', false);
    }
}
