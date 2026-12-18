<?php

namespace Tests\Feature;

use App\Models\TestCase;
use App\Models\TestCaseAutomationBatch;
use App\Models\TestCaseAutomationRun;
use App\Models\TestCaseEvidence;
use App\Models\TestCaseRecording;
use App\Models\TestCaseRun;
use App\Models\User;
use App\Services\TestCaseAutomationService;
use App\Support\AutomationRunnerKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase as BaseTestCase;

class TestCaseAutomationTest extends BaseTestCase
{
    use RefreshDatabase;

    private function makeRecording(TestCase $case, array $overrides = []): TestCaseRecording
    {
        return TestCaseRecording::create(array_merge([
            'test_case_id' => $case->id,
            'token' => str_repeat('a', 48),
            'start_url' => 'https://app.example/login',
            'expected_text' => 'Dashboard',
            'steps' => [],
            'status' => TestCaseRecording::STATUS_RECORDING,
        ], $overrides));
    }

    public function test_automation_page_renders_for_authenticated_user(): void
    {
        $user = User::factory()->create();
        $case = TestCase::factory()->create();

        $this->actingAs($user)
            ->get(route('test-cases.automation.show', $case))
            ->assertOk()
            ->assertSee('Uji Otomatis')
            ->assertSee('Rekam Langkah Manual')
            ->assertSee('Mulai Rekam');
    }

    public function test_start_recording_redirects_with_status(): void
    {
        $user = User::factory()->create();
        $case = TestCase::factory()->create();

        $this->mock(TestCaseAutomationService::class, function ($mock) use ($case) {
            $mock->shouldReceive('startRecording')
                ->once()
                ->andReturn(new TestCaseRecording([
                    'test_case_id' => $case->id,
                    'status' => TestCaseRecording::STATUS_RECORDING,
                    'start_url' => 'https://app.example/login',
                ]));
        });

        $this->actingAs($user)
            ->post(route('test-cases.automation.record', $case), [
                'start_url' => 'https://app.example/login',
                'expected_text' => 'Dashboard',
            ])
            ->assertRedirect(route('test-cases.automation.show', $case))
            ->assertSessionHas('status');
    }

    public function test_start_recording_validates_url(): void
    {
        $user = User::factory()->create();
        $case = TestCase::factory()->create();

        $this->actingAs($user)
            ->post(route('test-cases.automation.record', $case), ['start_url' => 'bukan-url'])
            ->assertSessionHasErrors('start_url');
    }

    public function test_recorder_api_records_steps_and_finishes(): void
    {
        $case = TestCase::factory()->create();
        $recording = $this->makeRecording($case);

        $stepUrl = '/api/automation/recordings/'.$recording->token.'/steps';
        $finishUrl = '/api/automation/recordings/'.$recording->token.'/finish';
        $configUrl = '/api/automation/recordings/'.$recording->token.'/config';

        $this->postJson($stepUrl, ['step' => ['action' => 'fill', 'selector' => '#email', 'value' => 'tester@example.com']])
            ->assertOk()
            ->assertJson(['count' => 1]);

        $this->postJson($stepUrl, ['step' => ['action' => 'click', 'selector' => 'button:has-text("Masuk")']])
            ->assertOk()
            ->assertJson(['count' => 2]);

        $recording->refresh();
        $this->assertSame(TestCaseRecording::STATUS_RECORDING, $recording->status);
        $this->assertCount(2, $recording->stepList());

        $this->postJson($finishUrl, ['status' => 'recorded'])->assertOk();

        $recording->refresh();
        $this->assertSame(TestCaseRecording::STATUS_RECORDED, $recording->status);
        $this->assertNotNull($recording->recorded_at);

        $this->getJson($configUrl)
            ->assertOk()
            ->assertJsonPath('start_url', 'https://app.example/login')
            ->assertJsonPath('expected_text', 'Dashboard')
            ->assertJsonCount(2, 'steps');
    }

    public function test_finish_without_steps_marks_recording_failed(): void
    {
        $case = TestCase::factory()->create();
        $recording = $this->makeRecording($case);

        $this->postJson('/api/automation/recordings/'.$recording->token.'/finish', ['status' => 'recorded'])
            ->assertOk()
            ->assertJson(['status' => TestCaseRecording::STATUS_FAILED]);

        $this->assertNotNull($recording->fresh()->error);
    }

    public function test_unknown_token_is_rejected(): void
    {
        $this->postJson('/api/automation/recordings/'.str_repeat('z', 48).'/steps', [
            'step' => ['action' => 'click', 'selector' => '#x'],
        ])->assertNotFound();
    }

    public function test_run_endpoint_fails_without_recording(): void
    {
        $user = User::factory()->create();
        $case = TestCase::factory()->create();

        $this->actingAs($user)
            ->post(route('test-cases.automation.run', $case))
            ->assertRedirect(route('test-cases.automation.show', $case))
            ->assertSessionHas('error');

        $this->assertSame(0, TestCaseAutomationRun::count());
    }

    public function test_run_shows_browser_when_checkbox_is_checked(): void
    {
        $user = User::factory()->create();
        $case = TestCase::factory()->create();

        $this->mock(TestCaseAutomationService::class, function ($mock) use ($user, $case) {
            $mock->shouldReceive('startRun')
                ->once()
                ->withArgs(function (TestCase $passedCase, ?User $passedUser, ?bool $headed) use ($case, $user) {
                    return $passedCase->is($case)
                        && $passedUser->is($user)
                        && $headed === true;
                })
                ->andReturn(new TestCaseAutomationRun(['status' => TestCaseAutomationRun::STATUS_RUNNING]));
        });

        $this->actingAs($user)
            ->post(route('test-cases.automation.run', $case), ['headed' => '1'])
            ->assertRedirect(route('test-cases.automation.show', $case))
            ->assertSessionHas('status');
    }

    public function test_run_can_execute_without_visible_browser(): void
    {
        $user = User::factory()->create();
        $case = TestCase::factory()->create();

        $this->mock(TestCaseAutomationService::class, function ($mock) {
            $mock->shouldReceive('startRun')
                ->once()
                ->withArgs(fn (TestCase $passedCase, ?User $passedUser, ?bool $headed) => $headed === false)
                ->andReturn(new TestCaseAutomationRun(['status' => TestCaseAutomationRun::STATUS_RUNNING]));
        });

        $this->actingAs($user)
            ->post(route('test-cases.automation.run', $case), ['headed' => '0'])
            ->assertRedirect(route('test-cases.automation.show', $case))
            ->assertSessionHas('status');
    }

    public function test_run_defaults_to_visible_browser_when_option_is_absent(): void
    {
        $user = User::factory()->create();
        $case = TestCase::factory()->create();

        config(['uat.automation_headless' => false]);

        $this->mock(TestCaseAutomationService::class, function ($mock) {
            $mock->shouldReceive('startRun')
                ->once()
                ->withArgs(fn (TestCase $passedCase, ?User $passedUser, ?bool $headed) => $headed === true)
                ->andReturn(new TestCaseAutomationRun(['status' => TestCaseAutomationRun::STATUS_RUNNING]));
        });

        $this->actingAs($user)
            ->post(route('test-cases.automation.run', $case))
            ->assertRedirect(route('test-cases.automation.show', $case));
    }

    public function test_automation_page_offers_browser_visibility_toggle(): void
    {
        $user = User::factory()->create();
        $case = TestCase::factory()->create();
        $this->makeRecording($case, [
            'status' => TestCaseRecording::STATUS_RECORDED,
            'steps' => [['action' => 'click', 'selector' => '#login']],
        ]);

        config(['uat.automation_headless' => false]);

        $this->actingAs($user)
            ->get(route('test-cases.automation.show', $case))
            ->assertOk()
            ->assertSee('Tampilkan browser')
            ->assertSee('name="headed"', false);
    }

    public function test_status_endpoint_exposes_recording_and_latest_run(): void
    {
        $user = User::factory()->create();
        $case = TestCase::factory()->create();
        $recording = $this->makeRecording($case, [
            'status' => TestCaseRecording::STATUS_RECORDED,
            'steps' => [['action' => 'click', 'selector' => '#login']],
        ]);
        $case->automationRuns()->create([
            'status' => TestCaseAutomationRun::STATUS_PASSED,
            'message' => 'OK',
            'steps_total' => 1,
        ]);

        $this->actingAs($user)
            ->getJson(route('test-cases.automation.status', $case))
            ->assertOk()
            ->assertJsonPath('recording.status', TestCaseRecording::STATUS_RECORDED)
            ->assertJsonPath('recording.step_count', 1)
            ->assertJsonPath('latest_run.status', TestCaseAutomationRun::STATUS_PASSED)
            ->assertJsonPath('latest_run.message', 'OK');

        $this->assertNotNull($recording->fresh());
    }

    public function test_passed_result_updates_test_case_evidence_and_run_history(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $case = TestCase::factory()->create(['result' => TestCase::RESULT_NOT_RUN]);
        $recording = $this->makeRecording($case, [
            'status' => TestCaseRecording::STATUS_RECORDED,
            'recorded_by' => $user->id,
            'steps' => [['action' => 'click', 'selector' => '#login']],
        ]);
        $case->automationRuns()->create([
            'status' => TestCaseAutomationRun::STATUS_RUNNING,
            'created_by' => $user->id,
            'steps_total' => 1,
        ]);

        $response = $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'passed',
            'message' => 'Semua langkah berhasil dijalankan.',
            'duration_ms' => 1234,
            'steps_total' => 1,
            'log' => json_encode([['step' => 1, 'status' => 'ok']]),
            'screenshot' => UploadedFile::fake()->create('automation.png', 10, 'image/png'),
        ], ['Accept' => 'application/json']);

        $response->assertOk();

        $run = TestCaseAutomationRun::firstOrFail();
        $this->assertSame(TestCaseAutomationRun::STATUS_PASSED, $run->status);
        $this->assertSame(1234, $run->duration_ms);
        $this->assertCount(1, $run->log);

        $case->refresh();
        $this->assertSame(TestCase::RESULT_PASSED, $case->result);
        $this->assertStringContainsString('Uji otomatis berhasil', $case->actual_result);

        $this->assertSame(1, TestCaseEvidence::where('test_case_id', $case->id)->count());
        $evidence = TestCaseEvidence::firstOrFail();
        Storage::disk('local')->assertExists($evidence->path);
        $this->assertStringContainsString('otomatis', $evidence->original_name);

        $this->assertSame(1, TestCaseRun::where('test_case_id', $case->id)->count());
    }

    public function test_failed_result_marks_test_case_failed(): void
    {
        Storage::fake('local');

        $case = TestCase::factory()->create(['result' => TestCase::RESULT_PASSED]);
        $recording = $this->makeRecording($case, [
            'status' => TestCaseRecording::STATUS_RECORDED,
            'steps' => [['action' => 'click', 'selector' => '#login']],
        ]);
        $case->automationRuns()->create([
            'status' => TestCaseAutomationRun::STATUS_RUNNING,
            'steps_total' => 1,
        ]);

        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'failed',
            'message' => 'Langkah 1 gagal: elemen #login tidak ditemukan.',
            'duration_ms' => 800,
            'steps_total' => 1,
        ], ['Accept' => 'application/json'])->assertOk();

        $run = TestCaseAutomationRun::firstOrFail();
        $this->assertSame(TestCaseAutomationRun::STATUS_FAILED, $run->status);
        $this->assertSame(TestCase::RESULT_FAILED, $case->fresh()->result);
        $this->assertSame(0, TestCaseEvidence::count());
    }

    public function test_apply_run_result_rejects_when_none_is_running(): void
    {
        $case = TestCase::factory()->create();
        $recording = $this->makeRecording($case, ['status' => TestCaseRecording::STATUS_RECORDED]);

        $this->expectException(\RuntimeException::class);

        app(TestCaseAutomationService::class)->applyRunResult($recording, [
            'status' => 'failed',
            'message' => 'Gagal',
            'steps_total' => 0,
        ]);
    }

    public function test_password_steps_are_encrypted_and_masked(): void
    {
        $user = User::factory()->create();
        $case = TestCase::factory()->create();
        $recording = $this->makeRecording($case);
        $stepUrl = '/api/automation/recordings/'.$recording->token.'/steps';

        $this->postJson($stepUrl, [
            'step' => ['action' => 'fill', 'selector' => 'input[name="password"][type="password"]', 'value' => 'rahasia-123'],
        ])->assertOk();

        $this->postJson($stepUrl, [
            'step' => ['action' => 'fill', 'selector' => '#pin', 'value' => '9876', 'secret' => true],
        ])->assertOk();

        $raw = $recording->fresh()->rawSteps();
        $this->assertCount(2, $raw);
        $this->assertTrue($raw[0]['secret']);
        $this->assertNotSame('rahasia-123', $raw[0]['value']);
        $this->assertTrue($raw[1]['secret']);
        $this->assertNotSame('9876', $raw[1]['value']);

        $runnerHeaders = ['X-Automation-Key' => AutomationRunnerKey::forRecording($recording->token)];

        // Tanpa kunci runner, nilai rahasia disamarkan.
        $this->getJson('/api/automation/recordings/'.$recording->token.'/config')
            ->assertOk()
            ->assertJsonPath('steps.0.value', TestCaseRecording::SECRET_MASK)
            ->assertJsonPath('steps.1.value', TestCaseRecording::SECRET_MASK);

        $this->getJson('/api/automation/recordings/'.$recording->token.'/config', $runnerHeaders)
            ->assertOk()
            ->assertJsonPath('steps.0.value', 'rahasia-123')
            ->assertJsonPath('steps.1.value', '9876');

        $status = $this->actingAs($user)
            ->getJson(route('test-cases.automation.status', $case))
            ->assertOk()
            ->json();

        $this->assertSame(TestCaseRecording::SECRET_MASK, $status['recording']['steps'][0]['value']);
        $this->assertSame(TestCaseRecording::SECRET_MASK, $status['recording']['steps'][1]['value']);

        $this->actingAs($user)
            ->get(route('test-cases.automation.show', $case))
            ->assertOk()
            ->assertDontSee('rahasia-123')
            ->assertDontSee('9876');
    }

    public function test_steps_can_be_edited_deleted_and_wait_added(): void
    {
        $user = User::factory()->create();
        $case = TestCase::factory()->create();
        $recording = $this->makeRecording($case, [
            'status' => TestCaseRecording::STATUS_RECORDED,
            'steps' => [
                ['action' => 'fill', 'selector' => '#email', 'value' => 'lama@example.com'],
                ['action' => 'click', 'selector' => '#login'],
            ],
        ]);

        $this->actingAs($user)
            ->put(route('test-cases.automation.steps.update', [$case, 0]), [
                'selector' => '#email',
                'value' => 'baru@example.com',
            ])
            ->assertRedirect(route('test-cases.automation.show', $case))
            ->assertSessionHas('status');

        $this->actingAs($user)
            ->post(route('test-cases.automation.steps.store', $case), ['duration' => 1500])
            ->assertRedirect(route('test-cases.automation.show', $case));

        $steps = $recording->fresh()->rawSteps();
        $this->assertCount(3, $steps);
        $this->assertSame('baru@example.com', $steps[0]['value']);
        $this->assertSame('wait', $steps[2]['action']);
        $this->assertSame('1500', $steps[2]['value']);

        $this->actingAs($user)
            ->delete(route('test-cases.automation.steps.destroy', [$case, 1]))
            ->assertRedirect(route('test-cases.automation.show', $case));

        $steps = $recording->fresh()->rawSteps();
        $this->assertCount(2, $steps);
        $this->assertSame('fill', $steps[0]['action']);
        $this->assertSame('wait', $steps[1]['action']);
    }

    public function test_step_edit_keeps_secret_value_when_left_empty(): void
    {
        $user = User::factory()->create();
        $case = TestCase::factory()->create();
        $recording = $this->makeRecording($case, [
            'status' => TestCaseRecording::STATUS_RECORDED,
            'steps' => [
                ['action' => 'fill', 'selector' => '#password', 'value' => TestCaseRecording::encryptValue('rahasia'), 'secret' => true],
            ],
        ]);

        $this->actingAs($user)
            ->put(route('test-cases.automation.steps.update', [$case, 0]), [
                'selector' => '#kata-sandi',
                'value' => '',
            ])
            ->assertRedirect(route('test-cases.automation.show', $case));

        $step = $recording->fresh()->stepList()[0];
        $this->assertSame('#kata-sandi', $step['selector']);
        $this->assertSame('rahasia', $step['value']);

        $this->actingAs($user)
            ->put(route('test-cases.automation.steps.update', [$case, 0]), [
                'selector' => '#kata-sandi',
                'value' => 'sandi-baru',
            ]);

        $raw = $recording->fresh()->rawSteps()[0];
        $this->assertNotSame('sandi-baru', $raw['value']);
        $this->assertSame('sandi-baru', $recording->fresh()->stepList()[0]['value']);
    }

    public function test_assertions_can_be_saved_and_are_returned_in_config(): void
    {
        $user = User::factory()->create();
        $case = TestCase::factory()->create();
        $recording = $this->makeRecording($case, [
            'status' => TestCaseRecording::STATUS_RECORDED,
            'steps' => [['action' => 'click', 'selector' => '#login']],
        ]);

        $this->actingAs($user)
            ->put(route('test-cases.automation.assertions.update', $case), [
                'expected_text' => 'Dashboard',
                'expected_url' => '/dashboard',
                'expected_selector' => '#grafik',
                'expected_value_selector' => '#email',
                'expected_value' => 'admin@testcase.test',
            ])
            ->assertRedirect(route('test-cases.automation.show', $case))
            ->assertSessionHas('status');

        $recording->refresh();
        $this->assertSame('Dashboard', $recording->expected_text);
        $this->assertSame('/dashboard', $recording->expected_url);
        $this->assertSame('#grafik', $recording->expected_selector);
        $this->assertSame('#email', $recording->expected_value_selector);
        $this->assertSame('admin@testcase.test', $recording->expected_value);

        $this->getJson('/api/automation/recordings/'.$recording->token.'/config')
            ->assertOk()
            ->assertJsonPath('expected_url', '/dashboard')
            ->assertJsonPath('expected_selector', '#grafik')
            ->assertJsonPath('expected_value_selector', '#email')
            ->assertJsonPath('expected_value', 'admin@testcase.test');

        $this->actingAs($user)
            ->put(route('test-cases.automation.assertions.update', $case), [
                'expected_text' => '  ',
                'expected_url' => '',
                'expected_selector' => '',
                'expected_value_selector' => '',
                'expected_value' => '',
            ]);

        $recording->refresh();
        $this->assertNull($recording->expected_text);
        $this->assertNull($recording->expected_url);
        $this->assertNull($recording->expected_selector);
        $this->assertNull($recording->expected_value_selector);
        $this->assertNull($recording->expected_value);
    }

    public function test_batch_run_creates_runs_and_completes_after_results(): void
    {
        Storage::fake('local');

        $this->partialMock(TestCaseAutomationService::class, function ($mock) {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('launch')->andReturnNull();
        });

        $user = User::factory()->create();
        $caseA = TestCase::factory()->create(['result' => TestCase::RESULT_NOT_RUN]);
        $caseB = TestCase::factory()->create(['result' => TestCase::RESULT_NOT_RUN]);
        TestCase::factory()->create();

        $recordingA = $this->makeRecording($caseA, [
            'token' => str_repeat('a', 48),
            'status' => TestCaseRecording::STATUS_RECORDED,
            'steps' => [['action' => 'click', 'selector' => '#login']],
        ]);
        $recordingB = $this->makeRecording($caseB, [
            'token' => str_repeat('b', 48),
            'status' => TestCaseRecording::STATUS_RECORDED,
            'steps' => [['action' => 'click', 'selector' => '#masuk']],
        ]);

        $this->actingAs($user)
            ->post(route('automation.batch.run'))
            ->assertRedirect(route('automation.batch.index'))
            ->assertSessionHas('status');

        $batch = TestCaseAutomationBatch::firstOrFail();
        $this->assertSame(TestCaseAutomationBatch::STATUS_RUNNING, $batch->status);
        $this->assertSame(2, $batch->total);
        $this->assertSame(2, TestCaseAutomationRun::where('batch_id', $batch->id)->where('status', TestCaseAutomationRun::STATUS_RUNNING)->count());

        $this->getJson('/api/automation/batches/'.$batch->token)
            ->assertOk()
            ->assertJsonCount(2, 'recordings')
            ->assertJsonPath('recordings.0.token', $recordingA->token)
            ->assertJsonPath('recordings.1.token', $recordingB->token);

        $this->post('/api/automation/recordings/'.$recordingA->token.'/result', [
            'status' => 'passed',
            'message' => 'OK',
            'steps_total' => 1,
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(TestCaseAutomationBatch::STATUS_RUNNING, $batch->fresh()->status);

        $this->post('/api/automation/recordings/'.$recordingB->token.'/result', [
            'status' => 'failed',
            'message' => 'Gagal',
            'steps_total' => 1,
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(TestCaseAutomationBatch::STATUS_COMPLETED, $batch->fresh()->status);

        $this->actingAs($user)
            ->getJson(route('automation.batch.status'))
            ->assertOk()
            ->assertJsonPath('batch.status', TestCaseAutomationBatch::STATUS_COMPLETED)
            ->assertJsonPath('batch.passed', 1)
            ->assertJsonPath('batch.failed', 1)
            ->assertJsonPath('batch.running', 0);

        $this->actingAs($user)
            ->get(route('automation.batch.index'))
            ->assertOk()
            ->assertSee('Uji Otomatis Massal')
            ->assertSee('Hasil Uji Massal Terakhir');
    }

    public function test_batch_run_fails_without_recordings(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('automation.batch.run'))
            ->assertRedirect(route('automation.batch.index'))
            ->assertSessionHas('error');

        $this->assertSame(0, TestCaseAutomationBatch::count());
    }
}
