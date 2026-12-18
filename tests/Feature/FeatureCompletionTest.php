<?php

namespace Tests\Feature;

use App\Jobs\SendFindingWebhook;
use App\Mail\PasswordResetLink;
use App\Mail\TestCaseMention;
use App\Mail\UserDigest;
use App\Mail\UserInvitation;
use App\Models\FileAccessLog;
use App\Models\LoginHistory;
use App\Models\Release;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestCaseComment;
use App\Models\TestCaseEvidence;
use App\Models\TestProject;
use App\Models\TestSuite;
use App\Models\UatFinding;
use App\Models\User;
use App\Services\FindingIssueTracker;
use App\Support\WebhookSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FeatureCompletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_reset_flow_sends_link_and_updates_password(): void
    {
        Mail::fake();
        $user = User::factory()->create(['password' => 'password-lama']);

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('status');

        Mail::assertQueued(PasswordResetLink::class);

        $token = Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'password-baru-123',
            'password_confirmation' => 'password-baru-123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(password_verify('password-baru-123', $user->fresh()->password));
    }

    public function test_user_invitation_acceptance_creates_active_user(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->post(route('users.invite'), [
            'name' => 'Undangan Baru',
            'email' => 'undangan@example.test',
            'role' => User::ROLE_TESTER,
        ])->assertRedirect(route('users.index'));

        $token = null;
        Mail::assertQueued(UserInvitation::class, function (UserInvitation $mail) use (&$token) {
            $token = $mail->plainToken;

            return true;
        });

        $this->get(route('invitation.accept', ['token' => $token]))->assertOk();

        $this->post(route('invitation.accept.store', ['token' => $token]), [
            'password' => 'password-undangan-123',
            'password_confirmation' => 'password-undangan-123',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
        $invited = User::where('email', 'undangan@example.test')->firstOrFail();
        $this->assertFalse($invited->must_change_password);
    }

    public function test_sso_login_creates_and_authenticates_user(): void
    {
        config([
            'services.oidc.client_id' => 'client-id',
            'services.oidc.issuer' => 'https://issuer.example',
            'services.oidc.authorize_url' => 'https://issuer.example/authorize',
            'services.oidc.token_url' => 'https://issuer.example/token',
            'services.oidc.userinfo_url' => 'https://issuer.example/userinfo',
            'services.oidc.redirect' => 'https://app.test/auth/sso/callback',
        ]);

        Http::fake([
            'https://issuer.example/token' => Http::response(['access_token' => 'access-token'], 200),
            'https://issuer.example/userinfo' => Http::response([
                'sub' => 'sso-user-1',
                'email' => 'sso@example.test',
                'email_verified' => true,
                'name' => 'SSO User',
            ], 200),
        ]);

        $this->get(route('auth.sso.redirect'))->assertRedirect();

        $state = session('sso.state');

        $this->get(route('auth.sso.callback', ['state' => $state, 'code' => 'authorization-code']))
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'sso@example.test']);
    }

    public function test_suite_hierarchy_and_parameterized_datasets_work(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $project = TestProject::factory()->create();

        $this->actingAs($admin)->post(route('projects.suites.store', $project), [
            'name' => 'Suite A',
        ])->assertRedirect(route('projects.show', $project));

        $suite = TestSuite::firstOrFail();

        $this->actingAs($admin)->post(route('test-cases.store'), [
            'test_project_id' => $project->id,
            'test_suite_id' => $suite->id,
            'module' => 'Modul Uji',
            'test_id' => 'SUITE-01',
            'type' => 'Positif',
            'script_test' => 'Skenario uji',
            'result' => 'Belum Diuji',
            'datasets_text' => "Login valid: email=admin@testcase.test, password=rahasia\nLogin kosong: email=, password=",
        ])->assertRedirect();

        $case = TestCaseModel::firstOrFail();
        $this->assertSame($suite->id, $case->test_suite_id);
        $this->assertCount(2, $case->datasets);

        $this->actingAs($admin)->get(route('test-cases.show', $case))
            ->assertOk()
            ->assertSee('Login valid');

        $this->actingAs($admin)->delete(route('projects.suites.destroy', [$project, $suite]))
            ->assertRedirect(route('projects.show', $project));

        $this->assertNull($case->fresh()->test_suite_id);
    }

    public function test_release_gate_blocks_unready_release_for_non_admin_and_records_snapshot(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $tester = User::factory()->create(['role' => User::ROLE_TESTER]);
        $project = TestProject::factory()->create();

        $case = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'result' => TestCaseModel::RESULT_FAILED,
        ]);

        $release = Release::create([
            'test_project_id' => $project->id,
            'name' => 'Rilis Uji',
            'status' => 'draft',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($tester)->post(route('releases.release', $release))
            ->assertForbidden();

        $this->actingAs($admin)->post(route('releases.release', $release))
            ->assertRedirect(route('releases.index', ['project_id' => $project->id]));

        $release->refresh();
        $this->assertSame('dirilis', $release->status);
        $this->assertNotNull($release->gate_snapshot);

        $case->update(['result' => TestCaseModel::RESULT_PASSED]);

        $readyRelease = Release::create([
            'test_project_id' => $project->id,
            'name' => 'Rilis Siap',
            'status' => 'draft',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($tester)->post(route('releases.release', $readyRelease))
            ->assertRedirect(route('releases.index', ['project_id' => $project->id]));

        $this->assertSame('dirilis', $readyRelease->fresh()->status);
    }

    public function test_requirement_coverage_export_includes_traceability_and_findings(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();
        $case = TestCaseModel::factory()->create(['test_project_id' => $project->id]);
        $requirement = Requirement::create([
            'code' => 'BRD-TRACE',
            'title' => 'Lacak temuan',
            'test_project_id' => $project->id,
        ]);
        $requirement->testCases()->attach($case->id);

        UatFinding::create([
            'title' => 'Bug Trace',
            'severity' => 'tinggi',
            'status' => 'terbuka',
            'test_case_id' => $case->id,
            'test_project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)
            ->get(route('requirements.coverage.export', ['project_id' => $project->id]))
            ->assertOk();

        $content = $response->streamedContent();
        $this->assertStringContainsString('Jumlah Temuan', $content);
        $this->assertStringContainsString('Bug Trace', $content);
        $this->assertStringContainsString('BRD-TRACE', $content);
    }

    public function test_jira_and_azure_issue_tracker_push_and_native_webhooks_work(): void
    {
        $project = TestProject::factory()->create(['tracker_project_key' => 'PROJ']);
        $case = TestCaseModel::factory()->create(['test_project_id' => $project->id]);
        $finding = UatFinding::create([
            'title' => 'Temuan Tracker',
            'severity' => 'tinggi',
            'status' => 'terbuka',
            'test_case_id' => $case->id,
            'test_project_id' => $project->id,
        ]);

        config([
            'uat.tracker_provider' => 'jira',
            'uat.tracker_base_url' => 'https://jira.example',
            'uat.issue_tracker_url' => 'https://jira.example',
            'uat.issue_tracker_token' => 'jira-token',
            'uat.jira_email' => 'admin@example.com',
        ]);

        Http::fake([
            'https://jira.example/rest/api/2/issue' => Http::response(['key' => 'PROJ-1', 'self' => 'https://jira.example/rest/api/2/issue/1'], 200),
        ]);

        $result = app(FindingIssueTracker::class)->push($finding);
        $this->assertSame('PROJ-1', $result['key']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/rest/api/2/issue')
            && $request['fields']['project']['key'] === 'PROJ');

        config([
            'uat.tracker_provider' => 'azure',
            'uat.tracker_base_url' => 'https://dev.azure.com/org',
            'uat.issue_tracker_url' => 'https://dev.azure.com/org',
        ]);

        Http::fake([
            'https://dev.azure.com/org/PROJ/_apis/wit/workitems/$Bug*' => Http::response(['id' => 42, '_links' => ['html' => ['href' => 'https://dev.azure.com/org/_workitems/edit/42']]], 200),
        ]);

        $result = app(FindingIssueTracker::class)->push($finding);
        $this->assertSame('42', $result['key']);

        config(['uat.api_token' => 'secret-token', 'uat.webhook_secret' => 'webhook-secret']);

        $finding->update(['issue_key' => 'PROJ-1', 'status' => 'siap_uji']);

        $jiraPayload = ['issue' => ['key' => 'PROJ-1', 'fields' => ['status' => ['name' => 'Done']]]];

        $this->withHeaders([
            'X-Api-Token' => 'secret-token',
            'X-Uat-Signature' => WebhookSigner::signature(json_encode($jiraPayload), 'webhook-secret'),
        ])
            ->postJson('/api/integrations/tracker/webhook', $jiraPayload)
            ->assertOk();

        $this->assertSame('selesai', $finding->fresh()->status);

        $azureFinding = UatFinding::create([
            'title' => 'Temuan Azure',
            'severity' => 'sedang',
            'status' => 'terbuka',
            'test_case_id' => $case->id,
            'test_project_id' => $project->id,
            'issue_key' => '99',
        ]);

        $azurePayload = ['resource' => ['id' => 99, 'fields' => ['System.State' => 'Active']]];

        $this->withHeaders([
            'X-Api-Token' => 'secret-token',
            'X-Uat-Signature' => WebhookSigner::signature(json_encode($azurePayload), 'webhook-secret'),
        ])
            ->postJson('/api/integrations/tracker/webhook', $azurePayload)
            ->assertOk();

        $this->assertSame('proses', $azureFinding->fresh()->status);
    }

    public function test_test_case_comment_mention_notifies_user(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'name' => 'Admin Utama']);
        $budi = User::factory()->create(['role' => User::ROLE_TESTER, 'name' => 'Budi', 'email' => 'budi@example.test']);
        $case = TestCaseModel::factory()->create();

        $this->actingAs($admin)->post(route('test-cases.comments.store', $case), [
            'body' => 'Halo @budi tolong cek skenario ini',
        ])->assertRedirect();

        $comment = TestCaseComment::firstOrFail();
        $this->assertContains($budi->id, $comment->mentions ?? []);

        Mail::assertQueued(TestCaseMention::class);
    }

    public function test_user_digest_command_sends_mail_to_users_with_items(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'digest@example.test']);
        TestCaseModel::factory()->create(['tester_id' => $user->id, 'result' => 'Belum Diuji']);

        $this->artisan('uat:user-digest')->assertSuccessful();

        Mail::assertQueued(UserDigest::class, fn (UserDigest $mail) => $mail->hasTo('digest@example.test'));
    }

    public function test_project_activity_feed_records_and_displays_changes(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $outsider = User::factory()->create(['role' => User::ROLE_TESTER]);
        $project = TestProject::factory()->create();
        $case = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'module' => 'Modul Aktivitas',
            'test_id' => 'ACT-01',
            'type' => 'Positif',
            'script_test' => 'Skenario',
            'result' => 'Belum Diuji',
        ]);

        $this->actingAs($admin)->put(route('test-cases.update', $case), [
            'test_project_id' => $project->id,
            'module' => 'Modul Aktivitas',
            'test_id' => 'ACT-01',
            'type' => 'Positif',
            'script_test' => 'Skenario diperbarui',
            'result' => 'Belum Diuji',
            'datasets_text' => '',
        ])->assertRedirect();

        $this->actingAs($admin)->get(route('projects.activity', $project))
            ->assertOk()
            ->assertSee('ACT-01');

        $this->actingAs($outsider)->get(route('projects.activity', $project))
            ->assertForbidden();
    }

    public function test_openapi_endpoints_are_available(): void
    {
        $this->get('/api/openapi.json')
            ->assertOk()
            ->assertJsonPath('openapi', '3.0.3');

        $this->get('/api/docs')->assertOk()->assertSee('Dokumentasi API');
    }

    public function test_prune_pii_anonymizes_old_login_history_and_file_logs(): void
    {
        $oldLogin = (new LoginHistory())->forceFill([
            'email' => 'lama@example.test',
            'ip_address' => '1.2.3.4',
            'user_agent' => 'Old Browser',
            'successful' => true,
            'reason' => 'success',
            'created_at' => now()->subDays(400),
        ]);
        $oldLogin->save();

        $oldLog = (new FileAccessLog())->forceFill([
            'action' => 'download',
            'file_name' => 'lama.txt',
            'created_at' => now()->subDays(800),
        ]);
        $oldLog->save();

        $this->artisan('uat:prune-pii', ['--days' => 365, '--file-log-days' => 730])
            ->assertSuccessful();

        $this->assertNull($oldLogin->fresh()->ip_address);
        $this->assertDatabaseMissing('file_access_logs', ['id' => $oldLog->id]);
    }

    public function test_file_access_audit_logs_downloads_and_restricts_admin_page(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('evidence/audit.txt', 'isi');

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $tester = User::factory()->create(['role' => User::ROLE_TESTER]);
        $case = TestCaseModel::factory()->create();
        $evidence = TestCaseEvidence::create([
            'test_case_id' => $case->id,
            'path' => 'evidence/audit.txt',
            'original_name' => 'audit.txt',
            'size' => 4,
        ]);

        $this->actingAs($admin)
            ->get(route('test-cases.evidence.download', [$case, $evidence]))
            ->assertOk();

        $this->assertDatabaseHas('file_access_logs', [
            'file_name' => 'audit.txt',
            'action' => 'download',
        ]);

        $this->actingAs($admin)->get(route('settings.file-access'))->assertOk();
        $this->actingAs($tester)->get(route('settings.file-access'))->assertForbidden();
    }

    public function test_developer_does_not_see_bulk_form_and_theme_toggle_exists(): void
    {
        $developer = User::factory()->create(['role' => User::ROLE_DEVELOPER]);

        $this->actingAs($developer)->get(route('test-cases.index'))
            ->assertOk()
            ->assertDontSee('id="bulkForm"');

        $this->actingAs($developer)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('themeToggle');
    }
}
