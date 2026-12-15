<?php

namespace Tests\Unit;

use App\Models\UatFinding;
use App\Models\User;
use App\Support\FindingWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FindingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_may_use_every_status(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $finding = $this->finding();

        $this->assertSame(array_keys(UatFinding::STATUSES), FindingWorkflow::allowedStatuses($admin, $finding));
    }

    public function test_tester_may_reject_and_close_findings(): void
    {
        $tester = User::factory()->create(['role' => User::ROLE_TESTER]);
        $finding = $this->finding(['status' => 'siap_uji']);

        $statuses = FindingWorkflow::allowedStatuses($tester, $finding);

        $this->assertContains('selesai', $statuses);
        $this->assertContains('perlu_diperbaiki', $statuses);
        $this->assertContains('ditunda', $statuses);
    }

    public function test_developer_only_moves_own_finding_to_ready_to_test(): void
    {
        $developer = User::factory()->create(['role' => User::ROLE_DEVELOPER]);
        $finding = $this->finding(['status' => 'proses', 'assignee_id' => $developer->id]);

        $this->assertSame(['siap_uji'], FindingWorkflow::allowedStatuses($developer, $finding));
        $this->assertTrue(FindingWorkflow::canTransition($developer, $finding, 'siap_uji'));
        $this->assertFalse(FindingWorkflow::canTransition($developer, $finding, 'selesai'));
    }

    public function test_developer_cannot_touch_finding_of_another_developer(): void
    {
        $developer = User::factory()->create(['role' => User::ROLE_DEVELOPER]);
        $other = User::factory()->create(['role' => User::ROLE_DEVELOPER]);
        $finding = $this->finding(['status' => 'proses', 'assignee_id' => $other->id]);

        $this->assertSame([], FindingWorkflow::allowedStatuses($developer, $finding));
    }

    public function test_assert_can_transition_throws_for_invalid_transition(): void
    {
        $developer = User::factory()->create(['role' => User::ROLE_DEVELOPER]);
        $finding = $this->finding(['status' => 'proses', 'assignee_id' => $developer->id]);

        $this->expectException(ValidationException::class);

        FindingWorkflow::assertCanTransition($developer, $finding, 'ditutup');
    }

    public function test_rejection_and_reopen_are_detected(): void
    {
        $this->assertTrue(FindingWorkflow::isRejection('siap_uji', 'perlu_diperbaiki'));
        $this->assertFalse(FindingWorkflow::isRejection('proses', 'siap_uji'));

        $this->assertTrue(FindingWorkflow::isReopen('selesai', 'proses'));
        $this->assertTrue(FindingWorkflow::isReopen('ditutup', 'terbuka'));
        $this->assertFalse(FindingWorkflow::isReopen('proses', 'siap_uji'));
    }

    public function test_self_review_is_not_allowed_when_reviewer_exists(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $finding = $this->finding(['status' => 'proses']);

        $this->assertFalse(FindingWorkflow::canSelfReview($admin, $finding, 'selesai'));
        $this->assertTrue(FindingWorkflow::hasAvailableReviewer($finding));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function finding(array $attributes = []): UatFinding
    {
        return new UatFinding(array_merge([
            'title' => 'Temuan uji',
            'severity' => 'sedang',
            'status' => 'terbuka',
        ], $attributes));
    }
}
