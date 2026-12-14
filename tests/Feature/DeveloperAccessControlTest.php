<?php

namespace Tests\Feature;

use App\Models\TestProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeveloperAccessControlTest extends TestCase
{
    use RefreshDatabase;

    private function developer(): User
    {
        return User::factory()->create(['role' => User::ROLE_DEVELOPER]);
    }

    public function test_developer_cannot_open_test_case_management_modules(): void
    {
        $developer = $this->developer();

        foreach ([
            '/test-cases/import',
            '/export',
            '/export/pdf',
            '/manual-guide',
            '/requirements',
            '/tags',
            '/cycles',
            '/approvals',
            '/projects/create',
            '/users/create',
        ] as $url) {
            $this->actingAs($developer)->get($url)->assertForbidden();
        }
    }

    public function test_developer_cannot_mutate_test_cases_or_projects(): void
    {
        $developer = $this->developer();
        $project = TestProject::factory()->create();

        $this->actingAs($developer)
            ->post(route('projects.store'), ['name' => 'Proyek baru developer'])
            ->assertForbidden();

        $this->actingAs($developer)
            ->put(route('projects.update', $project), ['name' => 'Proyek diubah'])
            ->assertForbidden();

        $this->actingAs($developer)
            ->post(route('test-cases.store'), ['module' => 'Modul', 'result' => 'Belum Diuji'])
            ->assertForbidden();
    }

    public function test_developer_cannot_import_findings_or_run_retest(): void
    {
        $developer = $this->developer();

        $this->actingAs($developer)->get(route('findings.import'))->assertForbidden();
    }

    public function test_developer_can_still_read_test_cases_projects_and_findings(): void
    {
        $developer = $this->developer();
        $project = TestProject::factory()->create();

        $this->actingAs($developer)->get(route('test-cases.index'))->assertOk();
        $this->actingAs($developer)->get(route('projects.index'))->assertOk();
        $this->actingAs($developer)->get(route('projects.gantt', $project))->assertOk();
        $this->actingAs($developer)->get(route('findings.index'))->assertOk();
        $this->actingAs($developer)->get(route('findings.create'))->assertOk();
    }

    public function test_tester_and_admin_keep_access_to_management_modules(): void
    {
        $tester = User::factory()->create(['role' => User::ROLE_TESTER]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        foreach ([$tester, $admin] as $user) {
            $this->actingAs($user)->get(route('test-cases.import'))->assertOk();
            $this->actingAs($user)->get(route('export.index'))->assertOk();
            $this->actingAs($user)->get(route('manual-guide.index'))->assertOk();
            $this->actingAs($user)->get(route('projects.create'))->assertOk();
        }
    }
}
