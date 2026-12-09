<?php

namespace Tests\Feature;

use App\Models\ModuleApproval;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModuleApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_approval_can_be_saved(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('approvals.store'), [
            'module' => 'Modul Login',
            'status' => 'disetujui',
            'approver_name' => 'Manajer UAT',
            'approver_position' => 'IT Manager',
        ])->assertRedirect();

        $approval = ModuleApproval::firstOrFail();

        $this->assertSame('Modul Login', $approval->module);
        $this->assertSame('disetujui', $approval->status);
        $this->assertNotNull($approval->approved_at);
    }

    public function test_saving_the_same_module_updates_the_existing_approval(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('approvals.store'), [
            'module' => 'Modul Login',
            'status' => 'menunggu',
        ]);

        $this->actingAs($user)->post(route('approvals.store'), [
            'module' => 'Modul Login',
            'status' => 'disetujui',
        ]);

        $this->assertSame(1, ModuleApproval::count());
        $this->assertSame('disetujui', ModuleApproval::first()->status);
    }

    public function test_approval_list_shows_the_status(): void
    {
        $user = User::factory()->create();
        ModuleApproval::create(['module' => 'Modul Invoice', 'status' => 'disetujui', 'approver_name' => 'Pak Budi']);

        $this->actingAs($user)
            ->get(route('approvals.index'))
            ->assertOk()
            ->assertSee('Modul Invoice')
            ->assertSee('Pak Budi')
            ->assertSee('Disetujui');
    }

    public function test_approval_can_be_deleted(): void
    {
        $user = User::factory()->create();
        $approval = ModuleApproval::create(['module' => 'Modul Hapus', 'status' => 'menunggu']);

        $this->actingAs($user)->delete(route('approvals.destroy', $approval))->assertRedirect();

        $this->assertDatabaseMissing('module_approvals', ['id' => $approval->id]);
    }
}
