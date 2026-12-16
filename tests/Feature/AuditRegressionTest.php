<?php

namespace Tests\Feature;

use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestCaseComment;
use App\Models\TestProject;
use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function hiddenProjectPair(): array
    {
        $tester = User::factory()->create();
        $other = User::factory()->create();

        $visible = TestProject::factory()->create(['name' => 'Proyek Terlihat']);
        $visible->members()->attach($tester->id, ['role' => 'tester']);

        $hidden = TestProject::factory()->create(['name' => 'Proyek Rahasia']);
        $hidden->members()->attach($other->id, ['role' => 'tester']);

        return [$tester, $visible, $hidden];
    }

    public function test_viewer_cannot_quick_update_test_case(): void
    {
        $viewer = User::factory()->create();
        $project = TestProject::factory()->create();
        $project->members()->attach($viewer->id, ['role' => 'viewer']);
        $case = TestCaseModel::factory()->create(['test_project_id' => $project->id]);

        $this->actingAs($viewer)
            ->patch(route('test-cases.quick-update', $case), ['field' => 'result', 'value' => TestCaseModel::RESULT_PASSED])
            ->assertForbidden();
    }

    public function test_search_and_requirements_hide_cases_from_hidden_project(): void
    {
        [$tester, $visible, $hidden] = $this->hiddenProjectPair();

        TestCaseModel::factory()->create(['test_project_id' => $visible->id, 'module' => 'ModulTerlihatXYZ']);
        TestCaseModel::factory()->create(['test_project_id' => $hidden->id, 'module' => 'ModulRahasiaXYZ']);

        $hiddenCase = TestCaseModel::where('test_project_id', $hidden->id)->first();
        UatFinding::create([
            'test_case_id' => $hiddenCase->id,
            'test_project_id' => $hidden->id,
            'title' => 'Temuan rahasia XYZ',
            'severity' => 'tinggi',
            'status' => 'terbuka',
        ]);

        Requirement::create(['test_project_id' => $hidden->id, 'code' => 'REQ-RAHASIA', 'title' => 'Rahasia XYZ']);
        Requirement::create(['test_project_id' => $visible->id, 'code' => 'REQ-TERLIHAT', 'title' => 'Terlihat XYZ']);

        $this->actingAs($tester)->get(route('search', ['q' => 'XYZ']))
            ->assertOk()
            ->assertSee('ModulTerlihatXYZ')
            ->assertDontSee('ModulRahasiaXYZ')
            ->assertDontSee('Temuan rahasia XYZ');

        $this->actingAs($tester)->get(route('requirements.index'))
            ->assertOk()
            ->assertSee('REQ-TERLIHAT')
            ->assertDontSee('REQ-RAHASIA');
    }

    public function test_comment_can_only_be_deleted_by_author_or_admin(): void
    {
        $author = User::factory()->create();
        $other = User::factory()->create();
        $case = TestCaseModel::factory()->create();

        $comment = TestCaseComment::create([
            'test_case_id' => $case->id,
            'user_id' => $author->id,
            'body' => 'Komentar',
        ]);

        $this->actingAs($other)
            ->delete(route('test-cases.comments.destroy', [$case, $comment]))
            ->assertForbidden();

        $this->assertNotNull($comment->fresh());

        $this->actingAs($author)
            ->delete(route('test-cases.comments.destroy', [$case, $comment]))
            ->assertRedirect();

        $this->assertNull($comment->fresh());
    }

    public function test_two_factor_verification_is_rate_limited(): void
    {
        $user = User::factory()->create([
            'two_factor_secret' => (new \PragmaRX\Google2FA\Google2FA)->generateSecretKey(),
            'two_factor_confirmed_at' => now(),
        ]);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('two-factor.challenge'));

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('two-factor.verify'), ['code' => '000000'])
                ->assertSessionHasErrors('code');
        }

        $this->post(route('two-factor.verify'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->assertStringContainsString('Terlalu banyak percobaan', session('errors')->first('code'));
    }

    public function test_role_change_revokes_active_sessions(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $target = User::factory()->create(['role' => User::ROLE_TESTER]);

        DB::table('sessions')->insert([
            'id' => 'session-target',
            'user_id' => $target->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => '',
            'last_activity' => time(),
        ]);

        $this->actingAs($admin)->put(route('users.update', $target), [
            'name' => $target->name,
            'email' => $target->email,
            'role' => User::ROLE_DEVELOPER,
            'is_active' => 1,
        ])->assertRedirect(route('users.index'));

        $this->assertSame(User::ROLE_DEVELOPER, $target->fresh()->role);
        $this->assertDatabaseMissing('sessions', ['id' => 'session-target']);
    }
}
