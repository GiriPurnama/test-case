<?php

namespace Tests\Unit;

use App\Models\UatFinding;
use App\Models\User;
use App\Support\EscalationPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class EscalationPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_assignee_is_notified_when_target_is_passed(): void
    {
        config(['uat.escalation_priority_matrix' => [
            'medium' => [['after_days' => 0, 'notify' => ['assignee']]],
        ]]);

        $assignee = User::factory()->create();
        $finding = $this->finding([
            'priority' => 'medium',
            'assignee_id' => $assignee->id,
            'due_date' => Carbon::today()->subDay(),
        ]);

        $this->assertContains($assignee->id, EscalationPolicy::recipients($finding)->pluck('id')->all());
    }

    public function test_admins_are_notified_after_escalation_window(): void
    {
        config(['uat.escalation_priority_matrix' => [
            'medium' => [['after_days' => 5, 'notify' => ['admin']]],
        ]]);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $finding = $this->finding([
            'priority' => 'medium',
            'due_date' => Carbon::today()->subDays(6),
        ]);

        $this->assertContains($admin->id, EscalationPolicy::recipients($finding)->pluck('id')->all());
    }

    public function test_priority_matrix_wins_over_severity_matrix(): void
    {
        config([
            'uat.escalation_priority_matrix' => [
                'blocker' => [['after_days' => 0, 'notify' => ['owner']]],
            ],
            'uat.escalation_matrix.sedang' => [['after_days' => 0, 'notify' => ['assignee']]],
        ]);

        $assignee = User::factory()->create();
        $owner = User::factory()->create();
        $finding = $this->finding([
            'severity' => 'sedang',
            'priority' => 'blocker',
            'assignee_id' => $assignee->id,
            'created_by' => $owner->id,
            'due_date' => Carbon::today()->subDay(),
        ]);

        $recipientIds = EscalationPolicy::recipients($finding)->pluck('id')->all();

        $this->assertContains($owner->id, $recipientIds);
        $this->assertNotContains($assignee->id, $recipientIds);
    }

    public function test_admin_is_used_when_no_rule_matches(): void
    {
        config(['uat.escalation_priority_matrix' => []]);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $finding = $this->finding([
            'priority' => 'low',
            'due_date' => Carbon::today()->subDay(),
        ]);

        $this->assertContains($admin->id, EscalationPolicy::recipients($finding)->pluck('id')->all());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function finding(array $attributes = []): UatFinding
    {
        return new UatFinding(array_merge([
            'title' => 'Temuan uji',
            'severity' => 'sedang',
            'priority' => 'medium',
            'status' => 'terbuka',
        ], $attributes));
    }
}
