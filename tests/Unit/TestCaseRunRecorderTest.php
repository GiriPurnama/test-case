<?php

namespace Tests\Unit;

use App\Models\TestCase;
use App\Models\User;
use App\Services\TestCaseRunRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase as BaseTestCase;

class TestCaseRunRecorderTest extends BaseTestCase
{
    use RefreshDatabase;

    public function test_run_records_attempt_number_and_payload(): void
    {
        $user = User::factory()->create();
        $case = TestCase::factory()->create([
            'build_version' => 'v1.0.0',
            'environment' => 'staging',
        ]);

        $run = app(TestCaseRunRecorder::class)->record($case, [
            'result' => TestCase::RESULT_PASSED,
            'notes' => 'Berhasil',
        ], $user);

        $this->assertSame(1, $run->attempt);
        $this->assertSame(TestCase::RESULT_PASSED, $run->result);
        $this->assertSame('v1.0.0', $run->build_version);
        $this->assertSame('staging', $run->environment);
        $this->assertSame($user->id, $run->created_by);
    }

    public function test_attempt_number_increments_per_run(): void
    {
        $case = TestCase::factory()->create();

        app(TestCaseRunRecorder::class)->record($case, ['result' => TestCase::RESULT_FAILED]);
        $second = app(TestCaseRunRecorder::class)->record($case, ['result' => TestCase::RESULT_PASSED]);

        $this->assertSame(2, $second->attempt);
    }

    public function test_no_run_is_recorded_when_nothing_changed(): void
    {
        $case = TestCase::factory()->create(['result' => TestCase::RESULT_PASSED]);

        $run = app(TestCaseRunRecorder::class)->recordIfChanged($case, [
            'result' => TestCase::RESULT_PASSED,
        ]);

        $this->assertNull($run);
        $this->assertSame(0, $case->runs()->count());
    }

    public function test_run_is_recorded_when_build_version_changes(): void
    {
        $case = TestCase::factory()->create(['build_version' => 'v1.0.0']);

        $run = app(TestCaseRunRecorder::class)->recordIfChanged($case, [
            'build_version' => 'v2.0.0',
        ]);

        $this->assertNotNull($run);
        $this->assertSame('v2.0.0', $run->build_version);
    }

    public function test_run_is_recorded_when_actual_result_changes(): void
    {
        $case = TestCase::factory()->create(['actual_result' => 'Gagal']);

        $run = app(TestCaseRunRecorder::class)->recordIfChanged($case, [
            'actual_result' => 'Berhasil',
        ]);

        $this->assertNotNull($run);
        $this->assertSame('Berhasil', $run->actual_result);
    }
}
