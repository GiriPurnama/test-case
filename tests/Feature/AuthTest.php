<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/users/create')->assertRedirect('/login');
        $this->get('/users')->assertRedirect('/login');
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'role' => User::ROLE_TESTER,
            'password' => 'password',
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = User::factory()->create([
            'is_active' => false,
            'password' => 'password',
        ]);

        $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/login')->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_registration_requires_authentication(): void
    {
        $this->post('/users', [
            'name' => 'User Baru',
            'email' => 'baru@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect('/login');

        $this->assertDatabaseMissing('users', ['email' => 'baru@example.test']);
    }

    public function test_tester_can_register_user_but_role_is_forced_to_tester(): void
    {
        $tester = User::factory()->create(['role' => User::ROLE_TESTER]);

        $this->actingAs($tester)->post('/users', [
            'name' => 'Anggota Baru',
            'email' => 'anggota@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => User::ROLE_ADMIN,
        ])->assertRedirect(route('users.create'));

        $this->assertDatabaseHas('users', [
            'email' => 'anggota@example.test',
            'role' => User::ROLE_TESTER,
        ]);
    }

    public function test_only_admin_can_access_user_management(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $tester = User::factory()->create(['role' => User::ROLE_TESTER]);

        $this->actingAs($admin)->get('/users')->assertOk();
        $this->actingAs($tester)->get('/users')->assertForbidden();
    }

    public function test_admin_cannot_deactivate_own_account(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->post(route('users.toggle', $admin))
            ->assertSessionHasErrors('user');

        $this->assertTrue($admin->fresh()->is_active);
    }
}
