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

    public function test_updating_a_requirement_raises_its_version(): void
    {
        $user = User::factory()->create();
        $requirement = Requirement::create(['code' => 'BRD-400', 'title' => 'Awal']);

        $this->actingAs($user)->put(route('requirements.update', $requirement), [
            'code' => 'BRD-400',
            'title' => 'Judul Baru',
        ])->assertRedirect(route('requirements.index'));

        $this->assertSame(2, (int) $requirement->fresh()->version);
        $this->assertSame('Judul Baru', $requirement->fresh()->title);
    }

    public function test_requirement_cannot_be_its_own_parent(): void
    {
        $user = User::factory()->create();
        $requirement = Requirement::create(['code' => 'BRD-500', 'title' => 'Hierarki']);

        $this->actingAs($user)
            ->put(route('requirements.update', $requirement), [
                'code' => 'BRD-500',
                'title' => 'Hierarki',
                'parent_id' => $requirement->id,
            ])
            ->assertSessionHasErrors('parent_id');
    }

    public function test_requirement_can_have_a_parent(): void
    {
        $user = User::factory()->create();
        $parent = Requirement::create(['code' => 'BRD-600', 'title' => 'Induk']);
        $child = Requirement::create(['code' => 'BRD-601', 'title' => 'Anak']);

        $this->actingAs($user)->put(route('requirements.update', $child), [
            'code' => 'BRD-601',
            'title' => 'Anak',
            'parent_id' => $parent->id,
        ])->assertRedirect(route('requirements.index'));

        $this->assertSame($parent->id, $child->fresh()->parent_id);
        $this->assertTrue($parent->fresh()->children->contains($child));
    }

    public function test_traceability_matrix_renders(): void
    {
        $user = User::factory()->create();
        $requirement = Requirement::create(['code' => 'BRD-700', 'title' => 'Trace']);
        $case = TestCaseModel::factory()->create(['test_id' => 'TRACE-01']);
        $case->requirements()->attach($requirement->id);

        $this->actingAs($user)
            ->get(route('requirements.rtm'))
            ->assertOk()
            ->assertSee('BRD-700')
            ->assertSee('TRACE-01');
    }
}
