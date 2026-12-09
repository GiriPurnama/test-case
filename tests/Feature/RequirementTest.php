<?php

namespace Tests\Feature;

use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RequirementTest extends TestCase
{
    use RefreshDatabase;

    public function test_requirement_can_be_created(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('requirements.store'), [
            'code' => 'BRD-001',
            'title' => 'Login dengan OTP',
            'description' => 'Pengguna menerima kode OTP satu kali.',
        ])->assertRedirect(route('requirements.index'));

        $this->assertDatabaseHas('requirements', ['code' => 'BRD-001', 'title' => 'Login dengan OTP']);
    }

    public function test_requirement_can_be_linked_to_a_test_case(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();
        $requirement = Requirement::create(['code' => 'BRD-002', 'title' => 'Validasi OTP']);

        $this->actingAs($user)
            ->post(route('test-cases.requirements.store', $case), ['requirement_id' => $requirement->id])
            ->assertRedirect();

        $this->assertTrue($case->fresh()->requirements->contains($requirement));
    }

    public function test_requirement_link_can_be_removed(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();
        $requirement = Requirement::create(['code' => 'BRD-003', 'title' => 'Link']);
        $case->requirements()->attach($requirement->id);

        $this->actingAs($user)
            ->delete(route('test-cases.requirements.destroy', [$case, $requirement]))
            ->assertRedirect();

        $this->assertFalse($case->fresh()->requirements->contains($requirement));
    }

    public function test_coverage_matrix_shows_covered_and_uncovered_requirements(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();

        $covered = Requirement::create(['code' => 'BRD-100', 'title' => 'Tercakup']);
        $uncovered = Requirement::create(['code' => 'BRD-200', 'title' => 'Belum Tercakup']);
        $case->requirements()->attach($covered->id);

        $this->actingAs($user)
            ->get(route('requirements.index'))
            ->assertOk()
            ->assertSee('BRD-100')
            ->assertSee('BRD-200')
            ->assertSee('Tercover')
            ->assertSee('Belum');
    }

    public function test_test_case_list_can_be_filtered_by_requirement(): void
    {
        $user = User::factory()->create();
        $requirement = Requirement::create(['code' => 'BRD-300', 'title' => 'Filter']);

        $linked = TestCaseModel::factory()->create(['test_id' => 'LINKED-01']);
        $linked->requirements()->attach($requirement->id);

        TestCaseModel::factory()->create(['test_id' => 'UNLINKED-01']);

        $this->actingAs($user)
            ->get(route('test-cases.index', ['requirement_id' => $requirement->id]))
            ->assertOk()
            ->assertSee('LINKED-01')
            ->assertDontSee('UNLINKED-01');
    }
}
