<?php

namespace Tests\Feature;

use App\Models\TestCase;
use App\Models\TestCaseAutomationRun;
use App\Models\TestCaseEvidence;
use App\Models\TestCaseRecording;
use App\Models\TestCaseRun;
use App\Models\User;
use App\Services\TestCaseAutomationService;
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

    public function test_apply_run_result_creates_run_when_none_is_running(): void
    {
        $case = TestCase::factory()->create();
        $recording = $this->makeRecording($case, ['status' => TestCaseRecording::STATUS_RECORDED]);

        $run = app(TestCaseAutomationService::class)->applyRunResult($recording, [
            'status' => 'failed',
            'message' => 'Gagal',
            'steps_total' => 0,
        ]);

        $this->assertInstanceOf(TestCaseAutomationRun::class, $run->fresh());
        $this->assertSame(TestCaseAutomationRun::STATUS_FAILED, $run->status);
    }
}
