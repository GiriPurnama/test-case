<?php

namespace Tests\Feature;

use App\Models\AutomationSuite;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestCaseAutomationBatch;
use App\Models\TestCaseAutomationRun;
use App\Models\TestCaseRecording;
use App\Models\User;
use App\Models\WebhookLog;
use App\Services\TestCaseAutomationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase as BaseTestCase;

class TestCaseAutomationIntelligenceTest extends BaseTestCase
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

    public function test_data_driven_creates_run_per_dataset_and_resolves_placeholders(): void
    {
        $this->mockServiceLaunch();

        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create(['result' => TestCaseModel::RESULT_NOT_RUN]);
        $recording = $this->makeRecording($case, [
            'steps' => [['action' => 'fill', 'selector' => '#email', 'value' => '{{email}}']],
        ]);

        $this->actingAs($user)
            ->put(route('test-cases.automation.datasets.update', $case), [
                'datasets' => "Admin: email=admin@example.com, password=rahasia\nTester: email=tester@example.com, password=xyz",
            ])
            ->assertRedirect(route('test-cases.automation.show', $case))
            ->assertSessionHas('status');

        $recording->refresh();
        $this->assertCount(2, $recording->datasetsArray());
        $this->assertSame('Admin', $recording->datasetsArray()[0]['name']);
        $this->assertSame('admin@example.com', $recording->datasetsArray()[0]['values']['email']);
        $this->assertSame('rahasia', $recording->datasetsArray()[0]['values']['password']);
        $this->assertStringStartsWith('enc:', $recording->datasets[0]['values']['password']);

        $this->actingAs($user)
            ->post(route('test-cases.automation.run', $case), ['headed' => '0'])
            ->assertRedirect(route('test-cases.automation.show', $case));

        $runs = TestCaseAutomationRun::where('test_case_id', $case->id)->orderBy('id')->get();
        $this->assertCount(2, $runs);
        $this->assertSame('Admin', $runs[0]->dataset_label);
        $this->assertSame(0, $runs[0]->dataset_index);
        $this->assertSame('Tester', $runs[1]->dataset_label);
        $this->assertSame($runs[0]->run_group, $runs[1]->run_group);

        $this->getJson('/api/automation/recordings/'.$recording->token.'/config?run_id='.$runs[1]->id)
            ->assertOk()
            ->assertJsonPath('steps.0.value', 'tester@example.com')
            ->assertJsonPath('dataset_label', 'Tester')
            ->assertJsonPath('dataset_count', 2)
            ->assertJsonPath('dataset_index', 1);

        // Hasil pertama belum mengubah hasil test case karena grup belum lengkap.
        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'passed',
            'message' => 'OK',
            'run_id' => $runs[0]->id,
            'steps_total' => 1,
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(TestCaseModel::RESULT_NOT_RUN, $case->fresh()->result);

        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'failed',
            'message' => 'Gagal',
            'run_id' => $runs[1]->id,
            'steps_total' => 1,
        ], ['Accept' => 'application/json'])->assertOk();

        $case->refresh();
        $this->assertSame(TestCaseModel::RESULT_FAILED, $case->result);
        $this->assertStringContainsString('2 data dijalankan', $case->actual_result);
    }

    public function test_retry_flags_flaky_runs_and_quarantine_skips_batch(): void
    {
        $this->mockServiceLaunch();

        $user = User::factory()->create();
        $caseA = TestCaseModel::factory()->create();
        $recordingA = $this->makeRecording($caseA, ['token' => str_repeat('a', 48)]);
        $caseB = TestCaseModel::factory()->create();
        $this->makeRecording($caseB, ['token' => str_repeat('b', 48)]);

        $runA = $caseA->automationRuns()->create(['status' => TestCaseAutomationRun::STATUS_RUNNING, 'steps_total' => 1]);

        $this->post('/api/automation/recordings/'.$recordingA->token.'/result', [
            'status' => 'passed',
            'message' => 'Lulus setelah diulang.',
            'run_id' => $runA->id,
            'attempts' => 3,
            'steps_total' => 1,
        ], ['Accept' => 'application/json'])->assertOk();

        $runA->refresh();
        $this->assertTrue($runA->is_flaky);
        $this->assertSame(3, $runA->attempts);
        $this->assertSame(TestCaseAutomationRun::STATUS_PASSED, $runA->status);

        // Pengaturan uji tersimpan.
        $this->actingAs($user)
            ->put(route('test-cases.automation.settings.update', $caseA), [
                'max_retries' => 2,
                'quarantined' => '0',
                'visual_enabled' => '0',
                'accessibility_enabled' => '0',
                'visual_threshold' => 2.5,
            ])
            ->assertRedirect(route('test-cases.automation.show', $caseA));

        $recordingA->refresh();
        $this->assertSame(2, $recordingA->max_retries);
        $this->assertSame(2, $recordingA->effectiveRetryCount());
        $this->assertSame(2.5, $recordingA->visual_threshold);

        // Karantina rekaman A -> uji massal hanya menjalankan B.
        $this->actingAs($user)
            ->post(route('automation.quarantine.toggle', $caseA))
            ->assertRedirect();

        $this->assertTrue($recordingA->fresh()->quarantined);

        $this->actingAs($user)
            ->post(route('automation.batch.run'), ['headed' => '0', 'concurrency' => 2])
            ->assertRedirect(route('automation.batch.index'));

        $batch = TestCaseAutomationBatch::firstOrFail();
        $this->assertSame(1, $batch->total);
        $this->assertSame(1, $batch->runs()->count());
        $this->assertSame($caseB->id, $batch->runs()->first()->test_case_id);

        $this->actingAs($user)
            ->get(route('automation.batch.index'))
            ->assertOk()
            ->assertSee('Test Flaky')
            ->assertSee('Dikarantina');
    }

    public function test_visual_regression_baseline_match_and_diff(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();
        $recording = $this->makeRecording($case, [
            'visual_enabled' => true,
            'visual_threshold' => 1.0,
        ]);

        // Run 1: baseline dibuat.
        $run1 = $case->automationRuns()->create(['status' => TestCaseAutomationRun::STATUS_RUNNING, 'steps_total' => 1]);
        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'passed',
            'message' => 'OK',
            'run_id' => $run1->id,
            'steps_total' => 1,
            'screenshot' => UploadedFile::fake()->createWithContent('run1.png', $this->pngBytes(255, 255, 255)),
        ], ['Accept' => 'application/json'])->assertOk();

        $recording->refresh();
        $run1->refresh();
        $this->assertSame('baseline_created', $run1->visual_status);
        $this->assertSame(TestCaseAutomationRun::STATUS_PASSED, $run1->status);
        $this->assertNotNull($recording->baseline_path);
        Storage::disk('local')->assertExists($recording->baseline_path);

        // Run 2: gambar sama -> cocok.
        $run2 = $case->automationRuns()->create(['status' => TestCaseAutomationRun::STATUS_RUNNING, 'steps_total' => 1]);
        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'passed',
            'message' => 'OK',
            'run_id' => $run2->id,
            'steps_total' => 1,
            'screenshot' => UploadedFile::fake()->createWithContent('run2.png', $this->pngBytes(255, 255, 255)),
        ], ['Accept' => 'application/json'])->assertOk();

        $run2->refresh();
        $this->assertSame('match', $run2->visual_status);
        $this->assertSame(TestCaseAutomationRun::STATUS_PASSED, $run2->status);
        $this->assertSame(0.0, (float) $run2->diff_percentage);

        // Run 3: gambar berbeda -> gagal + diff tersimpan.
        $run3 = $case->automationRuns()->create(['status' => TestCaseAutomationRun::STATUS_RUNNING, 'steps_total' => 1]);
        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'passed',
            'message' => 'OK',
            'run_id' => $run3->id,
            'steps_total' => 1,
            'screenshot' => UploadedFile::fake()->createWithContent('run3.png', $this->pngBytes(0, 0, 0)),
        ], ['Accept' => 'application/json'])->assertOk();

        $run3->refresh();
        $this->assertSame('different', $run3->visual_status);
        $this->assertSame(TestCaseAutomationRun::STATUS_FAILED, $run3->status);
        $this->assertGreaterThan(1.0, (float) $run3->diff_percentage);
        $this->assertStringContainsString('Visual berbeda', $run3->message);
        $this->assertNotNull($run3->diff_path);
        Storage::disk('local')->assertExists($run3->diff_path);

        $this->actingAs($user)
            ->get(route('test-cases.automation.baseline', $case))
            ->assertOk();
        $this->actingAs($user)
            ->get(route('test-cases.automation.run.diff', [$case, $run3]))
            ->assertOk();
    }

    public function test_parallel_batch_exposes_concurrency_and_run_ids(): void
    {
        $this->mockServiceLaunch();

        $user = User::factory()->create();
        $caseA = TestCaseModel::factory()->create();
        $caseB = TestCaseModel::factory()->create();
        $this->makeRecording($caseA, ['token' => str_repeat('a', 48)]);
        $this->makeRecording($caseB, ['token' => str_repeat('b', 48)]);

        $this->actingAs($user)
            ->post(route('automation.batch.run'), ['headed' => '0', 'concurrency' => 3])
            ->assertRedirect(route('automation.batch.index'))
            ->assertSessionHas('status');

        $batch = TestCaseAutomationBatch::firstOrFail();
        $this->assertSame(3, $batch->concurrency);
        $this->assertSame('manual', $batch->trigger);

        $this->getJson('/api/automation/batches/'.$batch->token)
            ->assertOk()
            ->assertJsonPath('concurrency', 3)
            ->assertJsonCount(2, 'recordings')
            ->assertJsonPath('recordings.0.token', str_repeat('a', 48))
            ->assertJsonStructure(['recordings' => [['token', 'run_id', 'dataset_index']]]);

        // Nilai di atas batas ditolak validasi.
        $this->actingAs($user)
            ->post(route('automation.batch.run'), ['headed' => '0', 'concurrency' => 99])
            ->assertSessionHasErrors('concurrency');
    }

    public function test_automation_suites_run_assign_and_schedule(): void
    {
        $this->mockServiceLaunch();

        $user = User::factory()->create();
        $caseA = TestCaseModel::factory()->create();
        $caseB = TestCaseModel::factory()->create();
        $recordingA = $this->makeRecording($caseA, ['token' => str_repeat('a', 48)]);
        $this->makeRecording($caseB, ['token' => str_repeat('b', 48)]);

        $this->actingAs($user)
            ->post(route('automation.suites.store'), [
                'name' => 'Smoke Harian',
                'kind' => 'smoke',
                'description' => 'Suite cepat',
            ])
            ->assertRedirect(route('automation.batch.index'));

        $suite = AutomationSuite::firstOrFail();
        $this->assertSame('smoke', $suite->kind);

        $this->actingAs($user)
            ->post(route('test-cases.automation.suites.update', $caseA), [
                'suite_ids' => [$suite->id],
            ])
            ->assertRedirect(route('test-cases.automation.show', $caseA));

        $recordingA->refresh();
        $this->assertCount(1, $recordingA->suites);

        $this->actingAs($user)
            ->post(route('automation.suites.run', $suite), ['headed' => '0'])
            ->assertRedirect(route('automation.batch.index'))
            ->assertSessionHas('status');

        $batch = TestCaseAutomationBatch::firstOrFail();
        $this->assertSame($suite->id, $batch->suite_id);
        $this->assertSame(1, $batch->total);
        $this->assertSame($caseA->id, $batch->runs()->first()->test_case_id);

        $this->actingAs($user)
            ->post(route('automation.schedules.store'), [
                'interval_minutes' => 60,
                'suite_id' => $suite->id,
            ])
            ->assertRedirect(route('automation.batch.index'));

        $this->assertDatabaseHas('test_case_automation_schedules', ['suite_id' => $suite->id]);

        $this->actingAs($user)
            ->get(route('test-cases.automation.show', $caseA))
            ->assertOk()
            ->assertSee('Suite Pengujian')
            ->assertSee('Smoke Harian');

        $this->actingAs($user)
            ->get(route('automation.batch.index'))
            ->assertOk()
            ->assertSee('Smoke Harian');

        $this->actingAs($user)
            ->delete(route('automation.suites.destroy', $suite))
            ->assertRedirect(route('automation.batch.index'));

        $this->assertDatabaseCount('automation_suites', 0);
    }

    public function test_accessibility_violation_fails_run_and_is_stored(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create(['result' => TestCaseModel::RESULT_NOT_RUN]);
        $recording = $this->makeRecording($case, ['accessibility_enabled' => true]);

        $this->getJson('/api/automation/recordings/'.$recording->token.'/config')
            ->assertOk()
            ->assertJsonPath('accessibility_enabled', true);

        $run = $case->automationRuns()->create(['status' => TestCaseAutomationRun::STATUS_RUNNING, 'steps_total' => 1]);

        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'passed',
            'message' => 'Langkah selesai.',
            'run_id' => $run->id,
            'steps_total' => 1,
            'accessibility' => json_encode([
                ['id' => 'color-contrast', 'impact' => 'serious', 'help' => 'Kontras rendah', 'nodes' => 2],
            ]),
        ], ['Accept' => 'application/json'])->assertOk();

        $run->refresh();
        $this->assertSame(TestCaseAutomationRun::STATUS_FAILED, $run->status);
        $this->assertStringContainsString('Aksesibilitas gagal', $run->message);
        $this->assertCount(1, $run->accessibility);
        $this->assertSame(TestCaseModel::RESULT_FAILED, $case->fresh()->result);

        // Pelanggaran ringan tidak menggagalkan uji.
        $run2 = $case->automationRuns()->create(['status' => TestCaseAutomationRun::STATUS_RUNNING, 'steps_total' => 1]);
        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'passed',
            'message' => 'OK',
            'run_id' => $run2->id,
            'steps_total' => 1,
            'accessibility' => json_encode([
                ['id' => 'region', 'impact' => 'minor', 'help' => 'Region', 'nodes' => 1],
            ]),
        ], ['Accept' => 'application/json'])->assertOk();

        $run2->refresh();
        $this->assertSame(TestCaseAutomationRun::STATUS_PASSED, $run2->status);
        $this->assertCount(1, $run2->accessibility);
    }

    public function test_ci_hook_runs_suite_and_sends_summary(): void
    {
        $this->mockServiceLaunch();

        Http::fake(['*' => Http::response('ok', 200)]);

        config([
            'uat.api_token' => 'token-ci',
            'uat.slack_webhook_url' => 'https://hooks.slack.example/x',
            'uat.automation_summary_webhook_url' => 'https://hook.example/summary',
        ]);

        $user = User::factory()->create();
        $suite = AutomationSuite::create(['name' => 'Regression Malam', 'kind' => 'regression', 'created_by' => $user->id]);
        $case = TestCaseModel::factory()->create();
        $recording = $this->makeRecording($case, ['token' => str_repeat('a', 48)]);
        $recording->suites()->attach($suite->id);

        $response = $this->postJson('/api/automation/ci-run', [
            'suite' => 'regression',
            'concurrency' => 4,
            'ref' => 'deploy-123',
        ], ['X-Api-Token' => 'token-ci']);

        $response->assertStatus(202)
            ->assertJsonPath('status', 'running')
            ->assertJsonPath('suite_id', $suite->id)
            ->assertJsonPath('concurrency', 4)
            ->assertJsonPath('total', 1);

        $batch = TestCaseAutomationBatch::firstOrFail();
        $this->assertSame('ci', $batch->trigger);
        $this->assertSame('deploy-123', $batch->trigger_ref);
        $this->assertSame($suite->id, $batch->suite_id);
        $this->assertSame(4, $batch->concurrency);

        $run = $batch->runs()->firstOrFail();

        $this->post('/api/automation/recordings/'.$recording->token.'/result', [
            'status' => 'passed',
            'message' => 'OK',
            'run_id' => $run->id,
            'steps_total' => 1,
        ], ['Accept' => 'application/json'])->assertOk();

        $batch->refresh();
        $this->assertSame(TestCaseAutomationBatch::STATUS_COMPLETED, $batch->status);
        $this->assertNotNull($batch->summary_sent_at);

        Http::assertSent(fn ($request) => $request->url() === 'https://hook.example/summary'
            && ($request['event'] ?? null) === 'automation.batch.completed'
            && ($request['batch']['passed'] ?? null) === 1);
        Http::assertSent(fn ($request) => $request->url() === 'https://hooks.slack.example/x');

        $this->assertSame(1, WebhookLog::where('event', 'automation.batch.completed')->where('success', true)->count());
    }

    public function test_ci_hook_rejects_unknown_suite_and_requires_token(): void
    {
        config(['uat.api_token' => 'token-ci']);

        $this->postJson('/api/automation/ci-run', [])->assertUnauthorized();

        $this->postJson('/api/automation/ci-run', ['suite' => 'tidak-ada'], ['X-Api-Token' => 'token-ci'])
            ->assertStatus(422);
    }
}
