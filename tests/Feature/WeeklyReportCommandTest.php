<?php

namespace Tests\Feature;

use App\Models\TestCase as TestCaseModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WeeklyReportCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_weekly_report_is_generated_and_stored(): void
    {
        Storage::fake('local');

        TestCaseModel::factory()->count(3)->create(['test_date' => now()->toDateString()]);

        $this->artisan('uat:weekly-report', ['--period' => 'all'])
            ->assertSuccessful();

        $files = Storage::disk('local')->allFiles('reports');

        $this->assertNotEmpty($files);
        $this->assertStringContainsString('hasil-test-case-semua-periode.xlsx', $files[0]);
    }

    public function test_weekly_report_skips_when_there_is_no_data(): void
    {
        Storage::fake('local');

        $this->artisan('uat:weekly-report', ['--period' => 'daily', '--date' => '2020-01-01'])
            ->assertSuccessful();

        $this->assertEmpty(Storage::disk('local')->allFiles('reports'));
    }
}
