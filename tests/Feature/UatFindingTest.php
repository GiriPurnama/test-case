<?php

namespace Tests\Feature;

use App\Models\TestCase as TestCaseModel;
use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UatFindingTest extends TestCase
{
    use RefreshDatabase;

    public function test_finding_can_be_created_from_the_test_case_detail(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();

        $this->actingAs($user)->post(route('findings.store'), [
            'test_case_id' => $case->id,
            'title' => 'Halaman login gagal',
            'description' => 'Password salah tetap masuk.',
            'severity' => 'tinggi',
            'status' => 'terbuka',
        ])->assertRedirect();

        $finding = UatFinding::firstOrFail();

        $this->assertSame('Halaman login gagal', $finding->title);
        $this->assertSame($case->id, $finding->test_case_id);
        $this->assertSame('tinggi', $finding->severity);
    }

    public function test_finding_list_can_be_filtered(): void
    {
        $user = User::factory()->create();

        UatFinding::create(['title' => 'Temuan Tinggi', 'severity' => 'tinggi', 'status' => 'terbuka']);
        UatFinding::create(['title' => 'Temuan Rendah', 'severity' => 'rendah', 'status' => 'ditutup']);

        $this->actingAs($user)
            ->get(route('findings.index', ['severity' => 'tinggi']))
            ->assertOk()
            ->assertSee('Temuan Tinggi')
            ->assertDontSee('Temuan Rendah');
    }

    public function test_finding_can_be_updated_and_closed(): void
    {
        $user = User::factory()->create();
        // Temuan hanya dapat ditutup setelah melewati status Siap Diuji (uji ulang).
        $finding = UatFinding::create(['title' => 'Temuan', 'severity' => 'sedang', 'status' => 'siap_uji']);

        $this->actingAs($user)->put(route('findings.update', $finding), [
            'title' => 'Temuan diperbarui',
            'severity' => 'rendah',
            'status' => 'ditutup',
        ])->assertRedirect(route('findings.show', $finding));

        $finding->refresh();

        $this->assertSame('Temuan diperbarui', $finding->title);
        $this->assertSame('ditutup', $finding->status);
        $this->assertNotNull($finding->closed_at);
    }

    public function test_finding_can_be_deleted(): void
    {
        $user = User::factory()->create();
        $finding = UatFinding::create(['title' => 'Temuan', 'severity' => 'sedang', 'status' => 'terbuka']);

        $this->actingAs($user)->delete(route('findings.destroy', $finding))->assertRedirect();

        $this->assertSoftDeleted('uat_findings', ['id' => $finding->id]);
    }

    public function test_finding_requires_a_title_and_valid_severity(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('findings.store'), ['severity' => 'ngawur'])
            ->assertSessionHasErrors(['title', 'severity']);
    }
}
