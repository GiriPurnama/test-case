<?php

namespace Tests\Feature;

use App\Models\ApiTestRequest;
use App\Models\ApiTestRun;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestCaseAutomationBatch;
use App\Models\TestCaseAutomationRun;
use App\Models\TestCaseEvidence;
use App\Models\TestCaseRecording;
use App\Models\TestCaseRun;
use App\Models\UatFinding;
use App\Models\User;
use App\Models\VisualBaselineHistory;
use App\Services\TestCaseAutomationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase as BaseTestCase;

class TestCaseAutomationQaTest extends BaseTestCase
{
    use RefreshDatabase;

    private function makeRecording(TestCaseModel $case, array $overrides = []): TestCaseRecording
    {
        return TestCaseRecording::create(array_merge([
            'test_case_id' => $case->id,
            'token' => str_repeat('a', 48),
            'start_url' => 'https://app.example/login',
            'expected_text' => 'Dashboard',
            'steps' => [['action' => 'click', 'selector' => '#login']],
            'status' => TestCaseRecording::STATUS_RECORDED,
            'recorded_at' => now(),
        ], $overrides));
    }

    private function mockServiceLaunch(): void
    {
        $this->partialMock(TestCaseAutomationService::class, function ($mock) {
            $mock->shouldReceive('runProcess')->andReturnNull();
        });
    }

    private function pngBytes(int $r, int $g, int $b, int $size = 10): string
    {
        $image = imagecreatetruecolor($size, $size);
        $color = imagecolorallocate($image, $r, $g, $b);
        imagefill($image, 0, 0, $color);
        ob_start();
        imagepng($image);
        $content = (string) ob_get_clean();
        imagedestroy($image);

        return $content;
    }

    public function test_api_test_request_can_be_created_run_and_passes(): void
    {
        Http::fake([
            'https://api.example.com/*' => Http::response(['status' => 'ok', 'items' => [1, 2]], 200),
        ]);

        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create(['result' => TestCaseModel::RESULT_NOT_RUN]);

        $this->actingAs($user)
            ->post(route('test-cases.api-tests.store', $case), [
                'name' => 'Daftar user',
                'method' => 'GET',
                'url' => 'https://api.example.com/users',
                'headers' => "Accept: application/json\nX-Token: rahasia",
                'expected_status' => 200,
                'expected_body_contains' => '"status":"ok"',
                'max_duration_ms' => 5000,
            ])
            ->assertRedirect(route('test-cases.api-tests.index', $case))
            ->assertSessionHas('status');

        $apiTest = ApiTestRequest::firstOrFail();
        $this->assertSame('GET', $apiTest->method);
        $this->assertSame(['Accept' => 'application/json', 'X-Token' => 'rahasia'], $apiTest->headers);

        $this->actingAs($user)
            ->post(route('test-cases.api-tests.run', [$case, $apiTest]))
            ->assertRedirect(route('test-cases.api-tests.index', $case))
            ->assertSessionHas('status');

        $run = ApiTestRun::firstOrFail();
        $this->assertSame(ApiTestRun::STATUS_PASSED, $run->status);
        $this->assertSame(200, $run->status_code);
        $this->assertStringContainsString('"status":"ok"', (string) $run->response_body);

        $case->refresh();
        $this->assertSame(TestCaseModel::RESULT_PASSED, $case->result);
        $this->assertSame(1, TestCaseRun::where('test_case_id', $case->id)->count());

        $this->actingAs($user)
            ->get(route('test-cases.api-tests.index', $case))
            ->assertOk()
            ->assertSee('Daftar user')
            ->assertSee('Passed');
    }

    public function test_api_test_failure_marks_test_case_failed(): void
    {
        Http::fake([
            'https://api.example.com/*' => Http::response('server error', 500),
        ]);

        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create(['result' => TestCaseModel::RESULT_PASSED]);

        $apiTest = $case->apiTestRequests()->create([
            'name' => 'Gagal',
            'method' => 'GET',
            'url' => 'https://api.example.com/boom',
            'expected_status' => 200,
            'created_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->post(route('test-cases.api-tests.run', [$case, $apiTest]))
            ->assertRedirect(route('test-cases.api-tests.index', $case))
            ->assertSessionHas('status');

        $run = ApiTestRun::firstOrFail();
        $this->assertSame(ApiTestRun::STATUS_FAILED, $run->status);
        $this->assertSame(500, $run->status_code);
        $this->assertSame(TestCaseModel::RESULT_FAILED, $case->fresh()->result);
    }

    public function test_failed_run_creates_and_deduplicates_automatic_finding(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();
        $recording = $this->makeRecording($case, ['recorded_by' => $user->id]);

        $run1 = $case->automationRuns()->create([
            'status' => TestCaseAutomationRun::STATUS_RUNNING,
            'steps_total' => 1,
            'created_by' => $user->id,
        ]);

        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'failed',
            'message' => 'Langkah 1 gagal: elemen #login tidak ditemukan.',
            'run_id' => $run1->id,
            'steps_total' => 1,
        ], ['Accept' => 'application/json'])->assertOk();

        $finding = UatFinding::firstOrFail();
        $this->assertSame('automation', $finding->source);
        $this->assertSame($case->id, $finding->test_case_id);
        $this->assertSame(1, $finding->automation_occurrences);
        $this->assertNotNull($finding->error_signature);
        $this->assertSame('terbuka', $finding->status);

        // Kegagalan berikutnya dengan pesan sama tidak membuat temuan baru.
        $run2 = $case->automationRuns()->create([
            'status' => TestCaseAutomationRun::STATUS_RUNNING,
            'steps_total' => 1,
            'created_by' => $user->id,
        ]);
        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'failed',
            'message' => 'Langkah 1 gagal: elemen #login tidak ditemukan.',
            'run_id' => $run2->id,
            'steps_total' => 1,
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(1, UatFinding::count());
        $this->assertSame(2, $finding->fresh()->automation_occurrences);
    }

    public function test_video_evidence_is_only_stored_when_run_fails(): void
    {
        Storage::fake('local');

        $case = TestCaseModel::factory()->create(['result' => TestCaseModel::RESULT_NOT_RUN]);
        $recording = $this->makeRecording($case, ['video_enabled' => true, 'token' => str_repeat('v', 48)]);

        $run = $case->automationRuns()->create(['status' => TestCaseAutomationRun::STATUS_RUNNING, 'steps_total' => 1]);

        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'failed',
            'message' => 'Gagal',
            'run_id' => $run->id,
            'steps_total' => 1,
            'video' => UploadedFile::fake()->create('run.webm', 100, 'video/webm'),
        ], ['Accept' => 'application/json'])->assertOk();

        $run->refresh();
        $this->assertNotNull($run->video_path);
        Storage::disk('local')->assertExists($run->video_path);
        $this->assertSame(1, TestCaseEvidence::where('mime_type', 'video/webm')->count());

        // Run yang lulus tidak menyimpan video.
        $caseB = TestCaseModel::factory()->create();
        $recordingB = $this->makeRecording($caseB, ['video_enabled' => true, 'token' => str_repeat('w', 48)]);
        $runB = $caseB->automationRuns()->create(['status' => TestCaseAutomationRun::STATUS_RUNNING, 'steps_total' => 1]);

        $this->post('/api/automation/recordings/'.$recordingB->token.'/result', [
            'status' => 'passed',
            'message' => 'OK',
            'run_id' => $runB->id,
            'steps_total' => 1,
            'video' => UploadedFile::fake()->create('run.webm', 100, 'video/webm'),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertNull($runB->fresh()->video_path);
        $this->assertSame(0, TestCaseEvidence::where('test_case_id', $caseB->id)->where('mime_type', 'video/webm')->count());
    }

    public function test_browser_and_viewport_matrix_creates_runs_per_combination(): void
    {
        $this->mockServiceLaunch();

        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();
        $recording = $this->makeRecording($case);

        $this->actingAs($user)
            ->put(route('test-cases.automation.settings.update', $case), [
                'max_retries' => '',
                'quarantined' => '0',
                'visual_enabled' => '0',
                'accessibility_enabled' => '0',
                'video_enabled' => '0',
                'self_healing' => '0',
                'security_enabled' => '0',
                'performance_enabled' => '0',
                'step_duration_threshold_ms' => 2000,
                'browsers' => ['chromium', 'firefox'],
                'viewports' => ['desktop', 'mobile'],
            ])
            ->assertRedirect(route('test-cases.automation.show', $case));

        $recording->refresh();
        $this->assertSame(['chromium', 'firefox'], $recording->browsers);
        $this->assertSame(['desktop', 'mobile'], $recording->viewports);

        $this->actingAs($user)
            ->post(route('test-cases.automation.run', $case), ['headed' => '0'])
            ->assertRedirect(route('test-cases.automation.show', $case));

        $runs = TestCaseAutomationRun::where('test_case_id', $case->id)->orderBy('id')->get();
        $this->assertCount(4, $runs);
        $this->assertSame('chromium', $runs[0]->browser);
        $this->assertSame('desktop', $runs[0]->viewport);
        $this->assertSame('firefox', $runs[3]->browser);
        $this->assertSame('mobile', $runs[3]->viewport);

        $this->getJson('/api/automation/recordings/'.$recording->token.'/config?run_id='.$runs[3]->id)
            ->assertOk()
            ->assertJsonPath('browser', 'firefox')
            ->assertJsonPath('viewport', 'mobile');
    }

    public function test_network_mocks_can_be_saved_and_are_returned_in_config(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();
        $recording = $this->makeRecording($case);

        $this->actingAs($user)
            ->put(route('test-cases.automation.mocks.update', $case), [
                'network_mocks' => "GET */api/users* | 200 | []\nPOST https://api.example.com/login | 401 | {\"error\":\"x\"}",
            ])
            ->assertRedirect(route('test-cases.automation.show', $case))
            ->assertSessionHas('status');

        $recording->refresh();
        $mocks = $recording->networkMocksArray();
        $this->assertCount(2, $mocks);
        $this->assertSame('GET', $mocks[0]['method']);
        $this->assertSame('*/api/users*', $mocks[0]['pattern']);
        $this->assertSame(200, $mocks[0]['status']);
        $this->assertSame('POST', $mocks[1]['method']);
        $this->assertSame(401, $mocks[1]['status']);
        $this->assertSame('application/json', $mocks[1]['content_type']);

        $this->getJson('/api/automation/recordings/'.$recording->token.'/config')
            ->assertOk()
            ->assertJsonPath('network_mocks.0.pattern', '*/api/users*')
            ->assertJsonPath('network_mocks.1.status', 401);
    }

    public function test_performance_threshold_marks_run_failed(): void
    {
        $case = TestCaseModel::factory()->create(['result' => TestCaseModel::RESULT_NOT_RUN]);
        $recording = $this->makeRecording($case, [
            'performance_enabled' => true,
            'step_duration_threshold_ms' => 2000,
        ]);

        $run = $case->automationRuns()->create(['status' => TestCaseAutomationRun::STATUS_RUNNING, 'steps_total' => 1]);

        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'passed',
            'message' => 'OK',
            'run_id' => $run->id,
            'steps_total' => 1,
            'performance' => json_encode([
                'enabled' => true,
                'threshold_ms' => 2000,
                'total_ms' => 5000,
                'steps' => [
                    ['index' => 0, 'action' => 'click', 'duration_ms' => 3200, 'exceeded' => true],
                    ['index' => 1, 'action' => 'fill', 'duration_ms' => 300, 'exceeded' => false],
                ],
                'exceeded' => true,
            ]),
        ], ['Accept' => 'application/json'])->assertOk();

        $run->refresh();
        $this->assertSame(TestCaseAutomationRun::STATUS_FAILED, $run->status);
        $this->assertStringContainsString('Ambang performa terlampaui', $run->message);
        $this->assertTrue((bool) $run->performance['exceeded']);
        $this->assertSame(TestCaseModel::RESULT_FAILED, $case->fresh()->result);

        // Tidak melewati ambang -> tetap lulus.
        $run2 = $case->automationRuns()->create(['status' => TestCaseAutomationRun::STATUS_RUNNING, 'steps_total' => 1]);
        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'passed',
            'message' => 'OK',
            'run_id' => $run2->id,
            'steps_total' => 1,
            'performance' => json_encode([
                'enabled' => true,
                'threshold_ms' => 2000,
                'total_ms' => 900,
                'steps' => [['index' => 0, 'action' => 'click', 'duration_ms' => 400, 'exceeded' => false]],
                'exceeded' => false,
            ]),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(TestCaseAutomationRun::STATUS_PASSED, $run2->fresh()->status);
    }

    public function test_self_healing_steps_can_be_applied_to_recording(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();
        $recording = $this->makeRecording($case, [
            'self_healing' => true,
            'steps' => [['action' => 'click', 'selector' => '#old-btn', 'text' => 'Simpan']],
        ]);

        $run = $case->automationRuns()->create(['status' => TestCaseAutomationRun::STATUS_RUNNING, 'steps_total' => 1]);

        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'passed',
            'message' => 'OK',
            'run_id' => $run->id,
            'steps_total' => 1,
            'healed_steps' => json_encode([[
                'step' => 0,
                'action' => 'click',
                'from' => '#old-btn',
                'to' => 'button:has-text("Simpan")',
            ]]),
        ], ['Accept' => 'application/json'])->assertOk();

        $run->refresh();
        $this->assertCount(1, $run->healed_steps);
        $this->assertSame('#old-btn', $recording->fresh()->rawSteps()[0]['selector']);

        $this->actingAs($user)
            ->post(route('test-cases.automation.run.apply-healing', [$case, $run]))
            ->assertRedirect(route('test-cases.automation.show', $case))
            ->assertSessionHas('status');

        $this->assertSame('button:has-text("Simpan")', $recording->fresh()->rawSteps()[0]['selector']);
        $this->assertTrue((bool) $run->fresh()->healed_steps[0]['applied']);
    }

    public function test_ci_impact_analysis_runs_only_affected_modules(): void
    {
        $this->mockServiceLaunch();
        config(['uat.api_token' => 'token-ci']);

        $user = User::factory()->create();
        $loginCase = TestCaseModel::factory()->create(['module' => 'Login']);
        $dashboardCase = TestCaseModel::factory()->create(['module' => 'Dashboard']);
        $this->makeRecording($loginCase, ['token' => str_repeat('a', 48)]);
        $this->makeRecording($dashboardCase, ['token' => str_repeat('b', 48)]);

        $response = $this->postJson('/api/automation/ci-run', [
            'changed_modules' => ['login'],
            'ref' => 'deploy-9',
        ], ['X-Api-Token' => 'token-ci']);

        $response->assertStatus(202)
            ->assertJsonPath('total', 1)
            ->assertJsonPath('changed_modules.0', 'login');

        $batch = TestCaseAutomationBatch::firstOrFail();
        $this->assertSame(['login'], $batch->changed_modules);
        $this->assertSame(1, $batch->runs()->count());
        $this->assertSame($loginCase->id, $batch->runs()->first()->test_case_id);

        // Selesaikan batch agar bisa memicu batch berikutnya.
        $run = $batch->runs()->firstOrFail();
        $this->post('/api/automation/recordings/'.str_repeat('a', 48).'/result', [
            'status' => 'passed',
            'message' => 'OK',
            'run_id' => $run->id,
            'steps_total' => 1,
        ], ['Accept' => 'application/json'])->assertOk();

        $this->postJson('/api/automation/ci-run', [
            'changed_modules' => ['tidak-ada'],
        ], ['X-Api-Token' => 'token-ci'])->assertStatus(422);
    }

    public function test_visual_baseline_can_be_approved_with_history(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();
        $recording = $this->makeRecording($case, [
            'visual_enabled' => true,
            'visual_threshold' => 1.0,
        ]);

        $run1 = $case->automationRuns()->create(['status' => TestCaseAutomationRun::STATUS_RUNNING, 'steps_total' => 1]);
        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'passed',
            'message' => 'OK',
            'run_id' => $run1->id,
            'steps_total' => 1,
            'screenshot' => UploadedFile::fake()->createWithContent('run1.png', $this->pngBytes(255, 255, 255)),
        ], ['Accept' => 'application/json'])->assertOk();

        $oldBaseline = $recording->fresh()->baseline_path;

        $run2 = $case->automationRuns()->create(['status' => TestCaseAutomationRun::STATUS_RUNNING, 'steps_total' => 1]);
        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'passed',
            'message' => 'OK',
            'run_id' => $run2->id,
            'steps_total' => 1,
            'screenshot' => UploadedFile::fake()->createWithContent('run2.png', $this->pngBytes(0, 0, 0)),
        ], ['Accept' => 'application/json'])->assertOk();

        $run2->refresh();
        $this->assertSame('different', $run2->visual_status);
        $this->assertNotNull($run2->screenshot_path);

        $this->actingAs($user)
            ->post(route('test-cases.automation.run.approve-baseline', [$case, $run2]), [
                'reason' => 'Perubahan desain disengaja',
            ])
            ->assertRedirect(route('test-cases.automation.show', $case))
            ->assertSessionHas('status');

        $recording->refresh();
        $this->assertNotSame($oldBaseline, $recording->baseline_path);
        Storage::disk('local')->assertExists($recording->baseline_path);
        $this->assertSame('approved', $run2->fresh()->visual_status);

        $history = VisualBaselineHistory::firstOrFail();
        $this->assertSame('Perubahan desain disengaja', $history->reason);
        $this->assertSame($run2->id, $history->run_id);
        $this->assertSame($oldBaseline, $history->previous_path);
        $this->assertSame($user->id, $history->approved_by);
    }

    public function test_security_high_severity_fails_run_and_low_only_passes(): void
    {
        $case = TestCaseModel::factory()->create(['result' => TestCaseModel::RESULT_NOT_RUN]);
        $recording = $this->makeRecording($case, ['security_enabled' => true]);

        $this->getJson('/api/automation/recordings/'.$recording->token.'/config')
            ->assertOk()
            ->assertJsonPath('security_enabled', true);

        $run = $case->automationRuns()->create(['status' => TestCaseAutomationRun::STATUS_RUNNING, 'steps_total' => 1]);

        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'passed',
            'message' => 'OK',
            'run_id' => $run->id,
            'steps_total' => 1,
            'security' => json_encode([
                ['id' => 'https', 'severity' => 'high', 'message' => 'Halaman tidak memakai HTTPS.'],
                ['id' => 'x-frame-options', 'severity' => 'low', 'message' => 'Header X-Frame-Options tidak ada.'],
            ]),
        ], ['Accept' => 'application/json'])->assertOk();

        $run->refresh();
        $this->assertSame(TestCaseAutomationRun::STATUS_FAILED, $run->status);
        $this->assertStringContainsString('Keamanan gagal', $run->message);
        $this->assertCount(2, $run->security);
        $this->assertSame(TestCaseModel::RESULT_FAILED, $case->fresh()->result);

        // Hanya pelanggaran rendah -> lulus.
        $run2 = $case->automationRuns()->create(['status' => TestCaseAutomationRun::STATUS_RUNNING, 'steps_total' => 1]);
        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'passed',
            'message' => 'OK',
            'run_id' => $run2->id,
            'steps_total' => 1,
            'security' => json_encode([
                ['id' => 'x-frame-options', 'severity' => 'low', 'message' => 'Header X-Frame-Options tidak ada.'],
            ]),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(TestCaseAutomationRun::STATUS_PASSED, $run2->fresh()->status);
    }
}
