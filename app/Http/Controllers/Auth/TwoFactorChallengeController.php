<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorChallengeController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('login.2fa.user_id')) {
            return redirect()->route('login');
        }

        return view('auth.two-factor');
    }

    public function store(Request $request, Google2FA $google2fa): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:10'],
        ], [
            'code.required' => 'Masukkan kode autentikasi.',
        ]);

        $userId = $request->session()->get('login.2fa.user_id');
        $user = $userId ? User::find($userId) : null;

        if (! $user || ! $user->is_active || ! $user->hasTwoFactorEnabled()) {
            $request->session()->forget(['login.2fa.user_id', 'login.2fa.remember']);

            return redirect()->route('login')->withErrors(['email' => 'Sesi login kedaluwarsa. Silakan login ulang.']);
        }

        $throttleKey = '2fa:'.$user->id.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'code' => "Terlalu banyak percobaan kode autentikasi. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        $code = preg_replace('/\s+/', '', $data['code']);
        $totpValid = $google2fa->verifyKey($user->two_factor_secret, $code, 1);
        $recoveryUsed = false;

        if (! $totpValid) {
            $recoveryUsed = $this->consumeRecoveryCode($user, $code);
        }

        if (! $totpValid && ! $recoveryUsed) {
            RateLimiter::hit($throttleKey, 60);

            LoginHistory::create([
                'user_id' => $user->id,
                'email' => $user->email,
                'ip_address' => $request->ip(),
                'user_agent' => (string) $request->userAgent(),
                'successful' => false,
                'reason' => 'two_factor_failed',
            ]);

            throw ValidationException::withMessages([
                'code' => 'Kode autentikasi tidak valid. Periksa aplikasi authenticator Anda.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        $remember = (bool) $request->session()->pull('login.2fa.remember', false);
        $request->session()->forget('login.2fa.user_id');
        $request->session()->regenerate();

        Auth::login($user, $remember);

        LoginHistory::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
            'successful' => true,
            'reason' => $recoveryUsed ? 'two_factor_recovery_code' : 'two_factor_passed',
        ]);

        return redirect()->intended(route('dashboard'));
    }

    private function consumeRecoveryCode(User $user, string $code): bool
    {
        $codes = $user->two_factor_recovery_codes ?? [];
        $normalized = strtoupper((string) preg_replace('/[^a-z0-9]/i', '', $code));

        foreach ($codes as $index => $hashed) {
            if (Hash::check($normalized, (string) $hashed)) {
                unset($codes[$index]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                return true;
            }
        }

        return false;
    }
}
