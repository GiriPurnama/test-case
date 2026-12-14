<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorRecoveryCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirming_two_factor_creates_eight_hashed_recovery_codes(): void
    {
        $google2fa = new Google2FA;
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('two-factor.setup'));
        $secret = session('two_factor.setup_secret');

        $this->actingAs($user)
            ->post(route('two-factor.confirm'), ['code' => $google2fa->getCurrentOtp($secret)])
            ->assertRedirect(route('profile.edit'));

        $codes = session('recovery_codes');

        $this->assertCount(8, $codes);
        $this->assertCount(8, array_unique($codes));

        $stored = $user->refresh()->two_factor_recovery_codes;

        $this->assertCount(8, $stored);

        foreach ($codes as $index => $code) {
            $normalized = strtoupper((string) preg_replace('/[^a-z0-9]/i', '', $code));

            $this->assertNotSame($normalized, $stored[$index]);
            $this->assertTrue(Hash::check($normalized, $stored[$index]));
        }
    }

    public function test_login_accepts_a_recovery_code_only_once(): void
    {
        $user = User::factory()->create([
            'email' => 'pemulihan@testcase.test',
            'two_factor_secret' => (new Google2FA)->generateSecretKey(),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => [Hash::make('ABCD1234'), Hash::make('WXYZ5678')],
        ]);

        $this->loginUntilChallenge($user);

        $this->post(route('two-factor.verify'), ['code' => 'abcd-1234'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('login_histories', [
            'user_id' => $user->id,
            'successful' => true,
            'reason' => 'two_factor_recovery_code',
        ]);

        $this->assertCount(1, $user->refresh()->two_factor_recovery_codes);

        $this->post(route('logout'));
        $this->loginUntilChallenge($user);

        $this->post(route('two-factor.verify'), ['code' => 'abcd-1234'])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->assertDatabaseHas('login_histories', [
            'user_id' => $user->id,
            'successful' => false,
            'reason' => 'two_factor_failed',
        ]);
    }

    public function test_recovery_codes_can_be_regenerated_with_password_only(): void
    {
        $user = User::factory()->create([
            'password' => bcrypt('rahasia-123'),
            'two_factor_secret' => (new Google2FA)->generateSecretKey(),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => [Hash::make('ABCD1234')],
        ]);

        $this->actingAs($user)
            ->post(route('two-factor.recovery-codes'), ['password' => 'password-salah'])
            ->assertSessionHasErrors('password');

        $this->assertCount(1, $user->refresh()->two_factor_recovery_codes);

        $this->actingAs($user)
            ->post(route('two-factor.recovery-codes'), ['password' => 'rahasia-123'])
            ->assertRedirect(route('profile.edit'));

        $codes = session('recovery_codes');

        $this->assertCount(8, $codes);

        $stored = $user->refresh()->two_factor_recovery_codes;

        $this->assertCount(8, $stored);
        $this->assertFalse(Hash::check('ABCD1234', $stored[0]));
    }

    public function test_recovery_codes_are_cleared_when_two_factor_is_disabled(): void
    {
        $user = User::factory()->create([
            'password' => bcrypt('rahasia-123'),
            'two_factor_secret' => (new Google2FA)->generateSecretKey(),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => [Hash::make('ABCD1234')],
        ]);

        $this->actingAs($user)
            ->delete(route('two-factor.disable'), ['password' => 'rahasia-123'])
            ->assertRedirect(route('profile.edit'));

        $this->assertNull($user->refresh()->two_factor_recovery_codes);
    }

    private function loginUntilChallenge(User $user): void
    {
        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('two-factor.challenge'));
    }
}
