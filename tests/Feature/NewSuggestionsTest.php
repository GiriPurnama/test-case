<?php

namespace Tests\Feature;

use App\Mail\UserDigest;
use App\Models\Release;
use App\Models\ReleaseBaseline;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestProject;
use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NewSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_release_test_plan_flow(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $project = TestProject::factory()->create();
        $case = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'module' => 'Login',
            'result' => TestCaseModel::RESULT_PASSED,
        ]);
        $release = Release::create([
            'test_project_id' => $project->id,
            'name' => 'Rilis Rencana',
            'status' => 'draft',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)->get(route('releases.test-plan.show', $release))
            ->assertOk()
            ->assertSee('Rencana Uji');

        $this->actingAs($admin)->post(route('releases.test-plan.store', $release), [
            'ids' => [$case->id],
            'notes' => 'Fokus login',
        ])->assertRedirect(route('releases.test-plan.show', $release));

        $plan = $release->fresh()->testPlan;
        $this->assertNotNull($plan);
        $this->assertSame('draft', $plan->status);
        $this->assertTrue($plan->testCases()->whereKey($case->id)->exists());

        $this->actingAs($admin)->put(route('releases.test-plan.status', $release), ['status' => 'aktif'])
            ->assertRedirect(route('releases.test-plan.show', $release));
        $this->assertSame('aktif', $plan->fresh()->status);

        $this->actingAs($admin)->delete(route('releases.test-plan.remove', [$release, $case]))
            ->assertRedirect(route('releases.test-plan.show', $release));
        $this->assertFalse($plan->testCases()->whereKey($case->id)->exists());
    }

    public function test_coverage_gap_page_and_draft_test_case_creation(): void
    {
        $tester = User::factory()->create();
        $project = TestProject::factory()->create();
        $requirement = Requirement::create([
            'test_project_id' => $project->id,
            'code' => 'BRD-GAP',
            'title' => 'Fitur belum tercover',
            'description' => 'Pengguna dapat login.',
        ]);

        $this->actingAs($tester)->get(route('requirements.gaps', ['project_id' => $project->id]))
            ->assertOk()
            ->assertSee('BRD-GAP');

        $this->actingAs($tester)->post(route('requirements.draft-test-case', $requirement))
            ->assertRedirect();

        $case = TestCaseModel::where('function_name', 'Fitur belum tercover')->firstOrFail();
        $this->assertSame(TestCaseModel::APPROVAL_DRAFT, $case->approval_status);
        $this->assertSame(TestCaseModel::RESULT_NOT_RUN, $case->result);
        $this->assertTrue($case->requirements()->whereKey($requirement->id)->exists());
    }

    public function test_release_regression_detects_and_creates_finding_once(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $project = TestProject::factory()->create();
        $case = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'module' => 'Checkout',
            'function_name' => 'Bayar',
            'test_id' => 'REG-01',
            'result' => TestCaseModel::RESULT_FAILED,
        ]);
        $from = Release::create([
            'test_project_id' => $project->id,
            'name' => 'Rilis Lama',
            'status' => 'dirilis',
            'created_by' => $admin->id,
        ]);
        $to = Release::create([
            'test_project_id' => $project->id,
            'name' => 'Rilis Baru',
            'status' => 'draft',
            'created_by' => $admin->id,
            'version' => 'v2',
        ]);

        ReleaseBaseline::create([
            'release_id' => $from->id,
            'test_case_id' => $case->id,
            'test_id' => $case->test_id,
            'module' => $case->module,
            'function_name' => $case->function_name,
            'result' => TestCaseModel::RESULT_PASSED,
            'version' => 1,
            'approval_status' => TestCaseModel::APPROVAL_APPROVED,
            'snapshot' => [],
        ]);
        ReleaseBaseline::create([
            'release_id' => $to->id,
            'test_case_id' => $case->id,
            'test_id' => $case->test_id,
            'module' => $case->module,
            'function_name' => $case->function_name,
            'result' => TestCaseModel::RESULT_FAILED,
            'version' => 2,
            'approval_status' => TestCaseModel::APPROVAL_APPROVED,
            'snapshot' => [],
        ]);

        $this->actingAs($admin)->get(route('releases.compare', ['from' => $from->id, 'to' => $to->id]))
            ->assertOk()
            ->assertSee('Regresi')
            ->assertSee('REG-01');

        $this->actingAs($admin)->post(route('releases.regression.store', $to), [
            'test_case_id' => $case->id,
            'from_release_id' => $from->id,
        ])->assertRedirect();

        $finding = UatFinding::where('test_case_id', $case->id)->firstOrFail();
        $this->assertStringStartsWith('Regresi', $finding->title);
        $this->assertSame('tinggi', $finding->severity);

        $this->actingAs($admin)->post(route('releases.regression.store', $to), [
            'test_case_id' => $case->id,
            'from_release_id' => $from->id,
        ])->assertRedirect(route('findings.show', $finding));

        $this->assertSame(1, UatFinding::where('test_case_id', $case->id)->count());
    }

    public function test_findings_kanban_board_is_accessible_from_sidebar(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('findings.board'))
            ->assertOk()
            ->assertSee('Papan Temuan')
            ->assertSee(route('findings.board'), false);
    }

    public function test_daily_digest_includes_retest_tasks(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'digest-retest@example.test']);

        $finding = UatFinding::create([
            'title' => 'Retest tombol simpan',
            'severity' => 'sedang',
            'status' => 'siap_uji',
            'assignee_id' => $user->id,
            'retest_assignee_id' => $user->id,
        ]);

        $this->artisan('uat:user-digest')->assertSuccessful();

        Mail::assertQueued(UserDigest::class, function (UserDigest $mail) use ($user, $finding) {
            return $mail->hasTo($user->email)
                && $mail->findings->contains('id', $finding->id)
                && $mail->retests->contains('id', $finding->id);
        });
    }
}
