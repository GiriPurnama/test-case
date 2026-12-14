<?php

namespace Tests\Feature;

use App\Models\TestProject;
use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FindingApiDeveloperTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['uat.api_token' => 'token-uji']);
    }

    public function test_api_filters_findings_by_priority_and_assignee(): void
    {
        $developer = User::factory()->create(['role' => User::ROLE_DEVELOPER]);

        UatFinding::create([
            'title' => 'Blocker',
            'severity' => 'kritis',
            'priority' => 'blocker',
            'status' => 'terbuka',
            'assignee_id' => $developer->id,
        ]);

        UatFinding::create([
            'title' => 'Low',
            'severity' => 'rendah',
            'priority' => 'low',
            'status' => 'terbuka',
        ]);

        $response = $this->getJson('/api/findings?priority=blocker', ['X-Api-Token' => 'token-uji']);

        $response->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.priority', 'blocker');

        $this->getJson('/api/findings?assignee_email='.$developer->email, ['X-Api-Token' => 'token-uji'])
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_api_payload_includes_priority_mandays_and_remaining_days(): void
    {
        $finding = UatFinding::create([
            'title' => 'API priority',
            'severity' => 'tinggi',
            'priority' => 'high',
            'status' => 'terbuka',
            'estimated_mandays' => 2.5,
            'due_date' => now()->addDays(4)->toDateString(),
        ]);

        $this->getJson('/api/findings/'.$finding->id, ['X-Api-Token' => 'token-uji'])
            ->assertOk()
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.estimated_mandays', 2.5)
            ->assertJsonPath('data.remaining_days', 4);
    }

    public function test_api_lists_developers_with_workload(): void
    {
        $developer = User::factory()->create(['role' => User::ROLE_DEVELOPER]);

        UatFinding::create([
            'title' => 'Issue developer',
            'severity' => 'tinggi',
            'priority' => 'blocker',
            'status' => 'terbuka',
            'assignee_id' => $developer->id,
        ]);

        $this->getJson('/api/developers', ['X-Api-Token' => 'token-uji'])
            ->assertOk()
            ->assertJsonPath('data.0.email', $developer->email)
            ->assertJsonPath('data.0.total', 1)
            ->assertJsonPath('data.0.blocker', 1);
    }

    public function test_api_returns_only_findings_assigned_to_the_developer(): void
    {
        $project = TestProject::factory()->create();
        $developer = User::factory()->create(['role' => User::ROLE_DEVELOPER]);
        $other = User::factory()->create(['role' => User::ROLE_DEVELOPER]);

        $project->members()->attach($developer->id, ['role' => 'developer']);

        $mine = UatFinding::create([
            'title' => 'Issue saya',
            'severity' => 'tinggi',
            'priority' => 'high',
            'status' => 'terbuka',
            'test_project_id' => $project->id,
            'assignee_id' => $developer->id,
            'estimated_mandays' => 1,
        ]);

        UatFinding::create([
            'title' => 'Issue rekan',
            'severity' => 'tinggi',
            'priority' => 'blocker',
            'status' => 'terbuka',
            'test_project_id' => $project->id,
            'assignee_id' => $other->id,
        ]);

        $response = $this->getJson('/api/developers/'.$developer->email.'/findings', ['X-Api-Token' => 'token-uji']);

        $response->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $mine->id)
            ->assertJsonPath('meta.developer.email', $developer->email);
    }

    public function test_api_returns_404_for_unknown_developer(): void
    {
        $this->getJson('/api/developers/tidak-ada@example.com/findings', ['X-Api-Token' => 'token-uji'])
            ->assertNotFound();
    }

    public function test_api_requires_a_valid_token(): void
    {
        $this->getJson('/api/developers')->assertUnauthorized();
    }
}
