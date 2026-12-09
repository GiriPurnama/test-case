<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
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

        $request->user()->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ])->save();

        $request->session()->forget('two_factor.setup_secret');

        return redirect()->route('profile.edit')->with('status', 'Autentikasi dua faktor berhasil diaktifkan.');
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
        ])->save();

        return redirect()->route('profile.edit')->with('status', 'Autentikasi dua faktor dinonaktifkan.');
    }
}
