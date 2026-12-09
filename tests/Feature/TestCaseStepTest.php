<?php

namespace Tests\Feature;

use App\Models\TestCase as TestCaseModel;
use App\Models\TestCaseStep;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestCaseStepTest extends TestCase
{
    use RefreshDatabase;

    public function test_steps_can_be_added_from_the_steps_page(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();

        $this->actingAs($user)
            ->get(route('test-case-steps.index', $case))
            ->assertOk()
            ->assertSee('Langkah Eksekusi');

        $this->actingAs($user)->post(route('test-case-steps.store', $case), [
            'step' => 'Login dengan akun UAT',
            'expected' => 'Dashboard tampil',
        ])->assertRedirect();

        $step = TestCaseStep::where('test_case_id', $case->id)->firstOrFail();

        $this->assertSame('Login dengan akun UAT', $step->step);
        $this->assertSame('Dashboard tampil', $step->expected);
        $this->assertSame(1, $step->position);
        $this->assertSame('pending', $step->status);
    }

    public function test_step_status_and_content_can_be_updated(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();
        $step = $case->steps()->create(['position' => 1, 'step' => 'Login', 'expected' => 'Berhasil']);

        $this->actingAs($user)->put(route('test-case-steps.update', $step), [
            'step' => 'Login dengan akun UAT',
            'expected' => 'Dashboard tampil',
            'status' => 'passed',
            'note' => 'Sukses',
        ])->assertRedirect();

        $step->refresh();

        $this->assertSame('Login dengan akun UAT', $step->step);
        $this->assertSame('passed', $step->status);
        $this->assertSame('Sukses', $step->note);
    }

    public function test_steps_are_renumbered_after_deletion(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();

        $first = $case->steps()->create(['position' => 1, 'step' => 'Satu']);
        $second = $case->steps()->create(['position' => 2, 'step' => 'Dua']);
        $third = $case->steps()->create(['position' => 3, 'step' => 'Tiga']);

        $this->actingAs($user)->delete(route('test-case-steps.destroy', $second))->assertRedirect();

        $this->assertSame(1, $first->fresh()->position);
        $this->assertSame(2, $third->fresh()->position);
    }

    public function test_step_status_must_be_valid(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();
        $step = $case->steps()->create(['position' => 1, 'step' => 'Login']);

        $this->actingAs($user)
            ->put(route('test-case-steps.update', $step), [
                'step' => 'Login',
                'status' => 'ngawur',
            ])
            ->assertSessionHasErrors('status');
    }
}
