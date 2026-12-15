<?php

namespace Tests\Feature;

use App\Mail\DailyUatRecap;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DailyUatRecapTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_recap_is_sent_to_active_admins(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $inactiveAdmin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => false]);
        User::factory()->create(['role' => User::ROLE_TESTER]);

        TestCaseModel::factory()->create([
            'test_id' => 'RECAP-01',
            'test_date' => '2026-12-09',
            'result' => TestCaseModel::RESULT_FAILED,
        ]);

        $this->artisan('uat:daily-recap', ['date' => '2026-12-09'])->assertSuccessful();

        Mail::assertQueued(DailyUatRecap::class, function (DailyUatRecap $mail) use ($admin, $inactiveAdmin) {
            return $mail->hasTo($admin->email)
                && ! $mail->hasTo($inactiveAdmin->email)
                && $mail->cases->count() === 1
                && $mail->date->toDateString() === '2026-12-09';
        });
    }

    public function test_daily_recap_skips_when_no_active_admin(): void
    {
        Mail::fake();

        User::factory()->create(['role' => User::ROLE_TESTER]);

        $this->artisan('uat:daily-recap', ['date' => '2026-12-09'])->assertSuccessful();

        Mail::assertNothingQueued();
    }
}
