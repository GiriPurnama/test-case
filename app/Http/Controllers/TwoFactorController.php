<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorController extends Controller
{
    public function setup(Request $request, Google2FA $google2fa): RedirectResponse
    {
        if ($request->user()->hasTwoFactorEnabled()) {
            return back()->withErrors(['two_factor' => 'Autentikasi dua faktor sudah aktif.']);
        }

        $request->session()->put('two_factor.setup_secret', $google2fa->generateSecretKey());

        return redirect()->route('profile.edit')->with('status', 'Scan atau masukkan kode rahasia, lalu konfirmasi kode 6 digit.');
    }

    public function confirm(Request $request, Google2FA $google2fa): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:10'],
        ], [
            'code.required' => 'Masukkan kode 6 digit dari aplikasi authenticator.',
        ]);

        $secret = (string) $request->session()->get('two_factor.setup_secret');

        if ($secret === '' || ! $google2fa->verifyKey($secret, preg_replace('/\s+/', '', $data['code']), 1)) {
            throw ValidationException::withMessages([
                'code' => 'Kode tidak valid. Pastikan waktu perangkat Anda benar dan coba lagi.',
            ]);
        }

        $codes = $this->generateCodes();

        $request->user()->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $this->hashCodes($codes),
        ])->save();

        $request->session()->forget('two_factor.setup_secret');

        return redirect()->route('profile.edit')
            ->with('status', 'Autentikasi dua faktor berhasil diaktifkan.')
            ->with('recovery_codes', $codes);
    }

    public function recoveryCodes(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (! Hash::check((string) $request->input('password'), $request->user()->password)) {
            throw ValidationException::withMessages([
                'password' => 'Password tidak sesuai.',
            ]);
        }

        if (! $request->user()->hasTwoFactorEnabled()) {
            return back()->withErrors(['two_factor' => 'Aktifkan 2FA terlebih dahulu.']);
        }

        $codes = $this->generateCodes();

        $request->user()->forceFill([
            'two_factor_recovery_codes' => $this->hashCodes($codes),
        ])->save();

        return redirect()->route('profile.edit')
            ->with('status', 'Kode pemulihan baru dibuat. Kode lama tidak berlaku lagi.')
            ->with('recovery_codes', $codes);
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (! Hash::check((string) $request->input('password'), $request->user()->password)) {
            throw ValidationException::withMessages([
                'password' => 'Password tidak sesuai.',
            ]);
        }

        $request->user()->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
        ])->save();

        return redirect()->route('profile.edit')->with('status', 'Autentikasi dua faktor dinonaktifkan.');
    }

    /**
     * @return list<string>
     */
    private function generateCodes(int $count = 8): array
    {
        $codes = [];

        for ($i = 0; $i < $count; $i++) {
            $codes[] = Str::upper(Str::substr(Str::random(4), 0, 4)).'-'.Str::upper(Str::substr(Str::random(4), 0, 4));
        }

        return $codes;
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    private function hashCodes(array $codes): array
    {
        return array_map(fn (string $code) => Hash::make($this->normalizeCode($code)), $codes);
    }

    private function normalizeCode(string $code): string
    {
        return strtoupper((string) preg_replace('/[^a-z0-9]/i', '', $code));
    }
}
