<?php

namespace Tests\Feature;

use App\Jobs\SendFindingWebhook;
use App\Models\TestCase as TestCaseModel;
use App\Models\UatFinding;
use App\Models\User;
use App\Services\FindingWebhook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class FindingWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_finding_dispatches_the_webhook_job(): void
    {
        config(['uat.finding_webhook_url' => 'https://hooks.test/temuan', 'uat.webhook_url' => null]);
        Queue::fake();

        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();

        $this->actingAs($user)->post(route('findings.store'), [
            'test_case_id' => $case->id,
            'title' => 'Tombol simpan tidak merespons',
            'severity' => 'sedang',
            'status' => 'terbuka',
        ])->assertRedirect();

        $finding = UatFinding::firstOrFail();

        Queue::assertPushed(SendFindingWebhook::class, function (SendFindingWebhook $job) use ($finding) {
            return $job->event === 'finding.created'
                && $job->url === 'https://hooks.test/temuan'
                && $job->finding->id === $finding->id;
        });
    }

    public function test_falls_back_to_the_test_case_webhook_url(): void
    {
        config(['uat.finding_webhook_url' => null, 'uat.webhook_url' => 'https://hooks.test/umum']);
        Queue::fake();

        $finding = UatFinding::create(['title' => 'Temuan', 'severity' => 'rendah', 'status' => 'terbuka']);

        app(FindingWebhook::class)->notify($finding, 'finding.updated');

        Queue::assertPushed(SendFindingWebhook::class, fn (SendFindingWebhook $job) => $job->url === 'https://hooks.test/umum');
    }

    public function test_nothing_is_queued_when_no_webhook_url_is_set(): void
    {
        config(['uat.finding_webhook_url' => null, 'uat.webhook_url' => null]);
        Queue::fake();

        $finding = UatFinding::create(['title' => 'Temuan', 'severity' => 'rendah', 'status' => 'terbuka']);

        app(FindingWebhook::class)->notify($finding, 'finding.created');

        Queue::assertNothingPushed();
    }

    public function test_the_job_posts_a_json_payload(): void
    {
        Http::fake();

        $case = TestCaseModel::factory()->create(['test_id' => 'WH-01']);
        $finding = UatFinding::create([
            'title' => 'Halaman kosong',
            'severity' => 'tinggi',
            'status' => 'terbuka',
            'test_case_id' => $case->id,
        ]);

        (new SendFindingWebhook($finding, 'finding.created', 'https://hooks.test/temuan', 'evt-123'))->handle();

        Http::assertSent(function ($request) use ($finding) {
            return $request->url() === 'https://hooks.test/temuan'
                && $request['event'] === 'finding.created'
                && $request['event_id'] === 'evt-123'
                && $request['finding']['id'] === $finding->id
                && $request['finding']['test_id'] === 'WH-01'
                && $request['finding']['status'] === 'terbuka';
        });
    }

    public function test_the_job_signs_the_payload_with_the_configured_secret(): void
    {
        config(['uat.webhook_secret' => 'rahasia-123']);

        Http::fake();

        $finding = UatFinding::create(['title' => 'Temuan bertanda tangan', 'severity' => 'rendah', 'status' => 'terbuka']);

        (new SendFindingWebhook($finding, 'finding.created', 'https://hooks.test/temuan', 'evt-456'))->handle();

        Http::assertSent(function ($request) {
            $expected = 'sha256='.hash_hmac('sha256', $request->body(), 'rahasia-123');

            return $request->header('X-Uat-Event-Id')[0] === 'evt-456'
                && $request->header('X-Uat-Event')[0] === 'finding.created'
                && $request->header('X-Uat-Signature')[0] === $expected;
        });
    }

    public function test_status_change_and_retest_dispatch_the_webhook_job(): void
    {
        config(['uat.finding_webhook_url' => 'https://hooks.test/temuan', 'uat.webhook_url' => null]);
        Queue::fake();

        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();
        $finding = UatFinding::create([
            'title' => 'Temuan uji ulang',
            'severity' => 'sedang',
            'status' => 'terbuka',
            'test_case_id' => $case->id,
        ]);

        $this->actingAs($user)
            ->patch(route('findings.status', $finding), ['status' => 'siap_uji'])
            ->assertRedirect();

        Queue::assertPushed(SendFindingWebhook::class, fn (SendFindingWebhook $job) => $job->event === 'finding.status');

        $this->actingAs($user)
            ->post(route('findings.retest', $finding), [
                'result' => TestCaseModel::RESULT_PASSED,
                'test_date' => now()->toDateString(),
            ])
            ->assertRedirect();

        Queue::assertPushed(SendFindingWebhook::class, fn (SendFindingWebhook $job) => $job->event === 'finding.retested');

        $finding->refresh();

        $this->assertSame('selesai', $finding->status);
        $this->assertNotNull($finding->closed_at);
        $this->assertSame(TestCaseModel::RESULT_PASSED, $case->refresh()->result);
    }
}
