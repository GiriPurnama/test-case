<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_with_2fa_must_verify_code_before_login(): void
    {
        $google2fa = new Google2FA;
        $secret = $google2fa->generateSecretKey();

        $user = User::factory()->create([
            'email' => 'dua-faktor@testcase.test',
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ]);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();

        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('Verifikasi dua faktor');

        $this->post(route('two-factor.verify'), [
            'code' => $google2fa->getCurrentOtp($secret),
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('login_histories', [
            'user_id' => $user->id,
            'successful' => true,
            'reason' => 'two_factor_passed',
        ]);
    }

    public function test_invalid_2fa_code_is_rejected_and_recorded(): void
    {
        $google2fa = new Google2FA;
        $secret = $google2fa->generateSecretKey();

        $user = User::factory()->create([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ]);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->post(route('two-factor.verify'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->assertDatabaseHas('login_histories', [
            'user_id' => $user->id,
            'successful' => false,
            'reason' => 'two_factor_failed',
        ]);
    }

    public function test_failed_login_is_recorded_and_visible_to_admin(): void
    {
        User::factory()->create([
            'email' => 'gagal@testcase.test',
            'password' => bcrypt('password'),
        ]);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->post(route('login.store'), [
            'email' => 'gagal@testcase.test',
            'password' => 'password-salah',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseHas('login_histories', [
            'email' => 'gagal@testcase.test',
            'successful' => false,
            'reason' => 'invalid_credentials',
        ]);

        $this->actingAs($admin)
            ->get(route('login-history.index'))
            ->assertOk()
            ->assertSee('Riwayat Login')
            ->assertSee('gagal@testcase.test')
            ->assertSee('Password/email salah');
    }

    public function test_user_can_enable_and_disable_two_factor(): void
    {
        $google2fa = new Google2FA;
        $user = User::factory()->create(['password' => bcrypt('rahasia-123')]);

        $this->actingAs($user)->post(route('two-factor.setup'))->assertRedirect(route('profile.edit'));

        $secret = session('two_factor.setup_secret');
        $this->assertNotEmpty($secret);

        $this->actingAs($user)->post(route('two-factor.confirm'), [
            'code' => $google2fa->getCurrentOtp($secret),
        ])->assertRedirect(route('profile.edit'));

        $user->refresh();
        $this->assertTrue($user->hasTwoFactorEnabled());

        $this->actingAs($user)->delete(route('two-factor.disable'), [
            'password' => 'rahasia-123',
        ])->assertRedirect(route('profile.edit'));

        $this->assertFalse($user->refresh()->hasTwoFactorEnabled());
    }
}
