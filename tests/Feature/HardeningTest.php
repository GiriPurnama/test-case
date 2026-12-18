<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\ChangeLog;
use App\Models\ProjectEnvironment;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestCaseAutomationRun;
use App\Models\TestCaseRecording;
use App\Models\TestCaseRecordingVersion;
use App\Models\TestProject;
use App\Models\UatCycle;
use App\Models\UatFinding;
use App\Models\UatFindingAudit;
use App\Models\User;
use App\Models\WebhookLog;
use App\Services\QualityMetricsService;
use App\Services\TestCaseAutomationService;
use App\Support\WebhookSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use RefreshDatabase;

    private function makeRecording(TestCaseModel $case, array $overrides = []): TestCaseRecording
    {
        return TestCaseRecording::create(array_merge([
            'test_case_id' => $case->id,
            'token' => str_repeat('h', 48),
            'start_url' => 'https://app.example/login',
            'steps' => [['action' => 'click', 'selector' => '#login']],
            'status' => TestCaseRecording::STATUS_RECORDED,
        ], $overrides));
    }

    public function test_finding_cannot_be_created_with_closed_status(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('findings.store'), [
                'title' => 'Temuan baru',
                'severity' => 'sedang',
                'status' => 'ditutup',
            ])
            ->assertSessionHasErrors('status');

        $this->assertSame(0, UatFinding::count());
    }

    public function test_retest_requires_ready_status_and_failure_returns_to_rework(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();
        $finding = UatFinding::create([
            'test_case_id' => $case->id,
            'title' => 'Temuan',
            'severity' => 'sedang',
            'status' => 'proses',
        ]);

        $this->actingAs($user)
            ->post(route('findings.retest', $finding), ['result' => TestCaseModel::RESULT_PASSED])
            ->assertSessionHasErrors('retest');

        $this->assertSame('proses', $finding->fresh()->status);
        $this->assertSame(0, TestCaseModel::find($case->id)->runs()->count());

        $finding->update(['status' => 'siap_uji']);

        $this->actingAs($user)
            ->post(route('findings.retest', $finding), [
                'result' => TestCaseModel::RESULT_FAILED,
                'notes' => 'Masih gagal di build baru',
                'attachments' => [\Illuminate\Http\UploadedFile::fake()->create('bukti.png', 10, 'image/png')],
            ])
            ->assertRedirect();

        $finding->refresh();
        $this->assertSame('perlu_diperbaiki', $finding->status);
        $this->assertSame('gagal', $finding->retest_outcome);
        $this->assertSame('Masih gagal di build baru', $finding->rejection_reason);
        $this->assertSame(1, $finding->attachments()->count());
    }

    public function test_bulk_update_cannot_close_finding_before_ready(): void
    {
        $user = User::factory()->create();
        $finding = UatFinding::create(['title' => 'Temuan', 'severity' => 'sedang', 'status' => 'terbuka']);

        $this->actingAs($user)
            ->post(route('findings.bulk-update'), [
                'ids' => [$finding->id],
                'status' => 'selesai',
            ])
            ->assertRedirect(route('findings.index'));

        $this->assertSame('terbuka', $finding->fresh()->status);
    }

    public function test_tracker_webhook_cannot_close_finding_before_ready(): void
    {
        config(['uat.api_token' => 'secret-token', 'uat.webhook_secret' => 'webhook-secret']);

        $finding = UatFinding::create([
            'title' => 'Temuan',
            'severity' => 'sedang',
            'status' => 'terbuka',
            'issue_key' => 'JIRA-1',
        ]);

        $payload = ['issue_key' => 'JIRA-1', 'status' => 'closed'];
        $headers = [
            'X-Api-Token' => 'secret-token',
            'X-Uat-Signature' => WebhookSigner::signature(json_encode($payload), 'webhook-secret'),
        ];

        $this->withHeaders($headers)
            ->postJson(route('api.integrations.tracker.webhook'), $payload)
            ->assertOk()
            ->assertJsonPath('warning', 'Status ditutup dari tracker diabaikan: temuan belum berstatus Siap Diuji.');

        $this->assertSame('terbuka', $finding->fresh()->status);

        $finding->update(['status' => 'siap_uji']);

        $this->withHeaders($headers)
            ->postJson(route('api.integrations.tracker.webhook'), $payload)
            ->assertOk();

        $this->assertSame('selesai', $finding->fresh()->status);
    }

    public function test_locked_cycle_blocks_mutations_and_force_close_is_admin_only(): void
    {
        $tester = User::factory()->create();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $case = TestCaseModel::factory()->create();

        $cycle = UatCycle::create([
            'name' => 'Ronde Terkunci',
            'status' => 'ditutup',
            'locked' => true,
            'closed_at' => now(),
        ]);
        $cycle->testCases()->attach($case->id);

        $this->actingAs($tester)
            ->post(route('cycles.assign', $cycle), ['ids' => [$case->id]])
            ->assertSessionHasErrors('cycle');

        $this->actingAs($tester)
            ->delete(route('cycles.test-cases.remove', [$cycle, $case]))
            ->assertSessionHasErrors('cycle');

        $this->actingAs($tester)
            ->delete(route('cycles.destroy', $cycle))
            ->assertSessionHasErrors('cycle');

        $this->actingAs($tester)
            ->post(route('cycles.close', $cycle), ['force' => 1])
            ->assertSessionHasErrors('cycle');

        $this->actingAs($admin)
            ->post(route('cycles.unlock', $cycle), ['reason' => 'Koreksi data'])
            ->assertRedirect();

        $this->assertFalse($cycle->fresh()->locked);
        $this->assertTrue(ChangeLog::query()
            ->where('auditable_type', UatCycle::class)
            ->where('auditable_id', $cycle->id)
            ->where('user_id', $admin->id)
            ->exists());
    }

    public function test_signoff_only_for_stakeholder_or_admin_and_snapshot_is_complete(): void
    {
        $tester = User::factory()->create();
        $stakeholder = User::factory()->create(['role' => User::ROLE_STAKEHOLDER]);
        $case = TestCaseModel::factory()->create(['result' => TestCaseModel::RESULT_PASSED]);

        $cycle = UatCycle::create(['name' => 'Ronde Sign-off', 'status' => 'aktif']);
        $cycle->testCases()->attach($case->id);

        $this->actingAs($tester)
            ->post(route('cycles.signoff', $cycle), ['decision' => 'accepted'])
            ->assertSessionHasErrors('decision');

        $this->assertFalse($cycle->fresh()->locked);

        $this->actingAs($stakeholder)
            ->post(route('cycles.signoff', $cycle), ['decision' => 'accepted', 'notes' => 'Disetujui'])
            ->assertRedirect();

        $cycle->refresh();
        $this->assertTrue($cycle->locked);
        $this->assertSame($stakeholder->id, $cycle->signed_off_by);
        $this->assertArrayHasKey('summary', $cycle->signoff_snapshot);
        $this->assertArrayHasKey('test_cases', $cycle->signoff_snapshot);
        $this->assertArrayHasKey('findings', $cycle->signoff_snapshot);
        $this->assertArrayHasKey('requirements', $cycle->signoff_snapshot);
        $this->assertSame($stakeholder->id, $cycle->signoff_snapshot['decided_by']['id']);
    }

    public function test_finding_actions_respect_developer_ownership_and_recycle_bin_restores(): void
    {
        $tester = User::factory()->create();
        $developer = User::factory()->create(['role' => User::ROLE_DEVELOPER]);
        $otherDeveloper = User::factory()->create(['role' => User::ROLE_DEVELOPER]);

        $finding = UatFinding::create([
            'title' => 'Temuan developer',
            'severity' => 'sedang',
            'status' => 'proses',
            'assignee_id' => $developer->id,
        ]);

        $this->actingAs($otherDeveloper)
            ->post(route('findings.tags.sync', $finding), ['tag_ids' => []])
            ->assertForbidden();

        $this->actingAs($tester)
            ->delete(route('findings.destroy', $finding))
            ->assertRedirect();

        $this->assertSoftDeleted('uat_findings', ['id' => $finding->id]);

        $this->actingAs($tester)
            ->post(route('findings.restore', $finding->id))
            ->assertRedirect();

        $this->assertNotSoftDeleted('uat_findings', ['id' => $finding->id]);
        $this->assertTrue(UatFindingAudit::where('uat_finding_id', $finding->id)->exists());
    }

    public function test_recording_snapshots_keep_secrets_encrypted_and_restore_normalizes(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();
        $this->makeRecording($case);

        app(TestCaseAutomationService::class)->updateTestData($case, "password=rahasia\nuser=budi", $user);
        $recording = $case->recording()->firstOrFail();
        $this->assertStringStartsWith('enc:', $recording->testDataArray() === [] ? '' : ($recording->rawTestData()['password'] ?? ''));

        app(TestCaseAutomationService::class)->updateChecks($case, [['type' => 'text', 'expected' => 'Dashboard']], $user);
        $version = TestCaseRecordingVersion::query()->where('recording_id', $recording->id)->latest('id')->firstOrFail();
        $this->assertStringStartsWith('enc:', (string) ($version->test_data['password'] ?? ''));

        // Versi lama berisi data polos: pemulihan harus mengenkripsi ulang.
        $legacy = TestCaseRecordingVersion::create([
            'recording_id' => $recording->id,
            'steps' => [['action' => 'click', 'selector' => '#lama']],
            'checks' => [],
            'test_data' => ['password' => 'polos-lama'],
            'note' => 'legacy',
        ]);

        app(TestCaseAutomationService::class)->restoreVersion($case, $legacy, $user);

        $restored = $recording->fresh();
        $this->assertStringStartsWith('enc:', (string) ($restored->rawTestData()['password'] ?? ''));
        $this->assertSame('polos-lama', $restored->testDataArray()['password']);
    }

    public function test_run_notification_goes_to_run_creator_and_run_can_be_cancelled(): void
    {
        Storage::fake('local');

        $creator = User::factory()->create();
        $recorder = User::factory()->create();
        $case = TestCaseModel::factory()->create();
        $recording = $this->makeRecording($case, ['recorded_by' => $recorder->id]);

        $run = $case->automationRuns()->create([
            'status' => TestCaseAutomationRun::STATUS_RUNNING,
            'created_by' => $creator->id,
            'steps_total' => 1,
        ]);

        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'passed',
            'message' => 'OK',
            'steps_total' => 1,
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertTrue(AppNotification::where('user_id', $creator->id)->where('title', 'Uji otomatis lulus')->exists());
        $this->assertFalse(AppNotification::where('user_id', $recorder->id)->exists());

        $case->automationRuns()->create(['status' => TestCaseAutomationRun::STATUS_RUNNING, 'created_by' => $creator->id]);

        $this->actingAs($creator)
            ->post(route('test-cases.automation.run.cancel', $case))
            ->assertRedirect(route('test-cases.automation.show', $case));

        $this->assertSame(TestCaseAutomationRun::STATUS_CANCELLED, $case->automationRuns()->latest('id')->first()->status);
    }

    public function test_watchdog_closes_stuck_runs_and_recordings(): void
    {
        $case = TestCaseModel::factory()->create();
        $recording = $this->makeRecording($case, ['status' => TestCaseRecording::STATUS_RECORDING]);
        $run = $case->automationRuns()->create([
            'status' => TestCaseAutomationRun::STATUS_RUNNING,
            'created_by' => User::factory()->create()->id,
        ]);

        TestCaseAutomationRun::whereKey($run->id)->update(['created_at' => now()->subHours(2)]);
        TestCaseRecording::whereKey($recording->id)->update(['updated_at' => now()->subHours(2)]);

        $this->artisan('automation:watchdog', ['--run-timeout' => 15, '--recording-timeout' => 30])->assertSuccessful();

        $this->assertSame(TestCaseAutomationRun::STATUS_FAILED, $run->fresh()->status);
        $this->assertSame(TestCaseRecording::STATUS_FAILED, $recording->fresh()->status);
    }

    public function test_quality_metrics_are_scoped_to_visible_projects_and_portal_is_restricted(): void
    {
        $tester = User::factory()->create();
        $stakeholder = User::factory()->create(['role' => User::ROLE_STAKEHOLDER]);
        $other = User::factory()->create();

        $visibleProject = TestProject::factory()->create();
        $visibleProject->members()->attach($tester->id, ['role' => 'tester']);
        $hiddenProject = TestProject::factory()->create();
        $hiddenProject->members()->attach($other->id, ['role' => 'tester']);

        TestCaseModel::factory()->create(['test_project_id' => $visibleProject->id]);
        TestCaseModel::factory()->create(['test_project_id' => $hiddenProject->id]);

        $metrics = app(QualityMetricsService::class)->summary($tester);
        $this->assertSame(1, $metrics['cases']['total']);

        $this->actingAs($tester)->get(route('portal'))->assertForbidden();
        $this->actingAs($stakeholder)->get(route('portal'))->assertOk();
        $this->actingAs($tester)->get(route('reports.quality'))->assertOk();
    }

    public function test_webhook_retry_uses_stored_payload_and_prune_respects_retention(): void
    {
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['ok' => true])]);

        $log = WebhookLog::create([
            'event' => 'finding.updated',
            'payload' => ['event' => 'finding.updated', 'event_id' => 'evt-1', 'finding' => ['id' => 9, 'title' => 'Asli']],
            'url' => 'https://hook.example/test',
            'subject_type' => 'finding',
            'subject_id' => 9,
            'attempts' => 0,
            'success' => false,
        ]);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->post(route('settings.webhooks.retry', $log))->assertRedirect();

        \Illuminate\Support\Facades\Http::assertSent(function ($request) {
            return $request->url() === 'https://hook.example/test'
                && ($request['finding']['title'] ?? null) === 'Asli';
        });

        $this->assertTrue($log->fresh()->success);

        WebhookLog::whereKey($log->id)->update(['created_at' => now()->subDays(60)]);
        $this->artisan('uat:prune-logs', ['--webhook-days' => 30])->assertSuccessful();
        $this->assertSame(0, WebhookLog::count());
    }

    public function test_project_viewer_role_cannot_update_test_case_or_finding(): void
    {
        $viewer = User::factory()->create();
        $project = TestProject::factory()->create();
        $project->members()->attach($viewer->id, ['role' => 'viewer']);

        $case = TestCaseModel::factory()->create(['test_project_id' => $project->id]);
        $finding = UatFinding::create([
            'test_case_id' => $case->id,
            'test_project_id' => $project->id,
            'title' => 'Temuan',
            'severity' => 'sedang',
            'status' => 'terbuka',
        ]);

        $this->actingAs($viewer)->put(route('test-cases.update', $case), [
            'module' => 'Modul',
            'test_id' => $case->test_id,
            'type' => $case->type,
            'script_test' => 'Ubah',
            'result' => TestCaseModel::RESULT_NOT_RUN,
        ])->assertForbidden();

        $this->actingAs($viewer)->put(route('findings.update', $finding), [
            'title' => 'Ubah',
            'severity' => 'sedang',
            'status' => 'terbuka',
        ])->assertForbidden();
    }

    public function test_rtm_can_filter_by_cycle_and_environment_base_url_is_used(): void
    {
        $user = User::factory()->create();
        $project = TestProject::factory()->create();
        $case = TestCaseModel::factory()->create(['test_project_id' => $project->id]);
        $requirement = Requirement::create(['test_project_id' => $project->id, 'code' => 'REQ-CYC', 'title' => 'Kebutuhan ronde']);
        $requirement->testCases()->attach($case->id);

        $cycle = UatCycle::create(['name' => 'Ronde RTM', 'status' => 'aktif']);
        $cycle->testCases()->attach($case->id);

        $this->actingAs($user)
            ->get(route('requirements.rtm', ['cycle_id' => $cycle->id]))
            ->assertOk()
            ->assertSee('REQ-CYC')
            ->assertSee('Cakupan:');

        ProjectEnvironment::create([
            'test_project_id' => $project->id,
            'name' => 'Staging',
            'base_url' => 'https://staging.example.test',
            'is_default' => true,
        ]);
        $recording = $this->makeRecording($case);

        $this->getJson('/api/automation/recordings/'.$recording->token.'/config')
            ->assertOk()
            ->assertJsonPath('base_url', 'https://staging.example.test')
            ->assertJsonPath('start_url', 'https://staging.example.test/login');
    }
}
