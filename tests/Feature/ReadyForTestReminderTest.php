<?php

namespace Tests\Feature;

use App\Models\TestProject;
use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReadyForTestReminderTest extends TestCase
{
    use RefreshDatabase;

    private function tester(): User
    {
        return User::factory()->create(['role' => User::ROLE_TESTER]);
    }

    private function readyFinding(User $tester, ?int $readyHoursAgo = 30): UatFinding
    {
        $project = TestProject::factory()->create();
        $project->members()->attach($tester->id, ['role' => 'tester']);

        $finding = UatFinding::create([
            'title' => 'Temuan menunggu verifikasi',
            'severity' => 'tinggi',
            'priority' => 'high',
            'status' => 'siap_uji',
            'test_project_id' => $project->id,
            'assignee_id' => User::factory()->create(['role' => User::ROLE_DEVELOPER])->id,
            'ready_at' => now()->subHours($readyHoursAgo),
        ]);

        return $finding;
    }

    public function test_command_reminds_reviewers_about_findings_waiting_for_review(): void
    {
        $tester = $this->tester();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $finding = $this->readyFinding($tester);

        $this->artisan('uat:ready-for-test-reminders', ['--hours' => 24])->assertSuccessful();

        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $tester->id,
            'type' => 'review_reminder',
            'url' => route('findings.show', $finding),
        ]);

        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $admin->id,
            'type' => 'review_reminder',
        ]);
    }

    public function test_command_skips_findings_that_were_just_marked_ready(): void
    {
        $tester = $this->tester();
        $this->readyFinding($tester, 1);

        $this->artisan('uat:ready-for-test-reminders', ['--hours' => 24])->assertSuccessful();

        $this->assertDatabaseMissing('app_notifications', ['type' => 'review_reminder']);
    }

    public function test_command_does_not_send_duplicate_reminders(): void
    {
        $tester = $this->tester();
        $this->readyFinding($tester);

        $this->artisan('uat:ready-for-test-reminders', ['--hours' => 24])->assertSuccessful();

        $this->assertDatabaseCount('app_notifications', 1);

        $this->artisan('uat:ready-for-test-reminders', ['--hours' => 24])->assertSuccessful();

        $this->assertDatabaseCount('app_notifications', 1);
    }

    public function test_command_escalates_to_admin_after_the_escalation_window(): void
    {
        $tester = $this->tester();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->readyFinding($tester, 100);

        $this->artisan('uat:ready-for-test-reminders', [
            '--hours' => 24,
            '--escalate-hours' => 48,
        ])->assertSuccessful();

        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $admin->id,
            'type' => 'review_escalation',
        ]);
    }

    public function test_command_does_nothing_without_findings_waiting(): void
    {
        $this->artisan('uat:ready-for-test-reminders')->assertSuccessful();

        $this->assertDatabaseMissing('app_notifications', ['type' => 'review_reminder']);
    }
}
