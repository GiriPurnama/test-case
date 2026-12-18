<?php

namespace Tests\Feature;

use App\Models\Release;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestCaseDuplicateIgnore;
use App\Models\TestProject;
use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NewSuggestions2Test extends TestCase
{
    use RefreshDatabase;

    public function test_quick_run_page_and_json_quick_update(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();
        $case = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'QR-01',
            'module' => 'Login',
            'result' => TestCaseModel::RESULT_NOT_RUN,
        ]);

        $this->actingAs($user)->get(route('test-cases.quick-run', ['project_id' => $project->id]))
            ->assertOk()
            ->assertSee('Sesi Eksekusi Uji Cepat')
            ->assertSee('QR-01');

        $this->actingAs($user)->patchJson(route('test-cases.quick-update', $case), [
            'result' => TestCaseModel::RESULT_PASSED,
            'actual_result' => 'Berhasil masuk.',
            'test_date' => '2026-12-18',
        ])->assertOk()->assertJsonPath('result', TestCaseModel::RESULT_PASSED);

        $case->refresh();
        $this->assertSame(TestCaseModel::RESULT_PASSED, $case->result);
        $this->assertSame('Berhasil masuk.', $case->actual_result);
    }

    public function test_risk_page_prioritizes_high_risk_test_case(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();
        $risky = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'RISK-01',
            'module' => 'Checkout',
            'risk_level' => 'high',
            'regression_flag' => true,
            'result' => TestCaseModel::RESULT_FAILED,
        ]);
        TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'SAFE-01',
            'module' => 'Profil',
            'risk_level' => 'low',
            'regression_flag' => false,
            'result' => TestCaseModel::RESULT_PASSED,
        ]);

        UatFinding::create([
            'test_case_id' => $risky->id,
            'test_project_id' => $project->id,
            'title' => 'Temuan kritis checkout',
            'severity' => 'kritis',
            'status' => 'terbuka',
        ]);

        $this->actingAs($user)->get(route('test-cases.risk'))
            ->assertOk()
            ->assertSee('Prioritas Uji Berbasis Risiko')
            ->assertSee('RISK-01')
            ->assertSee('SAFE-01')
            ->assertSee('Kritis');
    }

    public function test_finding_auto_assign_picks_developer_with_lowest_workload(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $busy = User::factory()->create(['role' => User::ROLE_DEVELOPER, 'name' => 'Dev Sibuk']);
        $free = User::factory()->create(['role' => User::ROLE_DEVELOPER, 'name' => 'Dev Longgar']);

        UatFinding::create([
            'title' => 'Temuan lama',
            'severity' => 'sedang',
            'status' => 'terbuka',
            'assignee_id' => $busy->id,
        ]);

        $finding = UatFinding::create([
            'title' => 'Temuan baru',
            'severity' => 'tinggi',
            'priority' => 'high',
            'status' => 'terbuka',
        ]);

        $this->actingAs($admin)->get(route('findings.show', $finding))
            ->assertOk()
            ->assertSee('Tugaskan Otomatis');

        $this->actingAs($admin)->post(route('findings.auto-assign', $finding))
            ->assertRedirect(route('findings.show', $finding));

        $this->assertSame($free->id, $finding->fresh()->assignee_id);
    }

    public function test_release_readiness_page_shows_score_breakdown_and_trend(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $project = TestProject::factory()->create();
        $passed = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'result' => TestCaseModel::RESULT_PASSED,
        ]);
        TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'result' => TestCaseModel::RESULT_FAILED,
        ]);

        $requirement = Requirement::create([
            'test_project_id' => $project->id,
            'code' => 'REQ-READY',
            'title' => 'Kebutuhan kesiapan',
        ]);
        $requirement->testCases()->attach($passed->id);

        UatFinding::create([
            'test_case_id' => $passed->id,
            'test_project_id' => $project->id,
            'title' => 'Temuan kritis',
            'severity' => 'kritis',
            'status' => 'terbuka',
        ]);

        $release = Release::create([
            'test_project_id' => $project->id,
            'name' => 'Rilis Kesiapan',
            'status' => 'draft',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)->get(route('releases.readiness.show', $release))
            ->assertOk()
            ->assertSee('Skor Kesiapan')
            ->assertSee('Belum Siap')
            ->assertSee('Tren Kesiapan Antar-Rilis')
            ->assertSee('Hasil Uji');
    }

    public function test_duplicate_detection_merge_and_ignore(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();

        $a = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'DUP-A',
            'module' => 'Login',
            'function_name' => 'Login valid',
            'script_test' => 'Buka halaman login lalu isi email dan password lalu klik masuk',
        ]);
        $b = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'DUP-B',
            'module' => 'Login',
            'function_name' => 'Login valid',
            'script_test' => 'Buka halaman login lalu isi email dan password lalu klik masuk',
        ]);
        $c = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'DUP-C',
            'module' => 'Login',
            'function_name' => 'Reset password',
            'script_test' => 'Buka halaman reset password lalu isi email lalu kirim',
        ]);
        $d = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => 'DUP-D',
            'module' => 'Login',
            'function_name' => 'Reset password',
            'script_test' => 'Buka halaman reset password lalu isi email lalu kirim',
        ]);

        $finding = UatFinding::create([
            'test_case_id' => $b->id,
            'test_project_id' => $project->id,
            'title' => 'Temuan pada duplikat',
            'severity' => 'sedang',
            'status' => 'terbuka',
        ]);

        $this->actingAs($user)->get(route('test-cases.duplicates', ['project_id' => $project->id]))
            ->assertOk()
            ->assertSee('DUP-A')
            ->assertSee('DUP-B');

        $this->actingAs($user)->post(route('test-cases.duplicates.merge'), [
            'keep_id' => $a->id,
            'duplicate_id' => $b->id,
        ])->assertRedirect();

        $this->assertSoftDeleted('test_cases', ['id' => $b->id]);
        $this->assertSame($a->id, $finding->fresh()->test_case_id);

        $this->actingAs($user)->post(route('test-cases.duplicates.ignore'), [
            'a_id' => $c->id,
            'b_id' => $d->id,
        ])->assertRedirect();

        $this->assertTrue(TestCaseDuplicateIgnore::where('test_case_a_id', $c->id)
            ->where('test_case_b_id', $d->id)
            ->exists());
    }
}
