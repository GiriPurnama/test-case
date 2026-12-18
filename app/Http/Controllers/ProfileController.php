<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PragmaRX\Google2FA\Google2FA;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user();
        $secret = $request->session()->get('two_factor.setup_secret');
        $qrUrl = null;

        if ($secret && ! $user->hasTwoFactorEnabled()) {
            $qrUrl = app(Google2FA::class)->getQRCodeUrl(config('app.name'), $user->email, $secret);
        }

        return view('profile.edit', [
            'user' => $user,
            'twoFactorSecret' => $secret,
            'twoFactorQrUrl' => $qrUrl,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $emailChanged = strcasecmp(trim((string) $request->input('email', '')), (string) $user->email) !== 0;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => $emailChanged ? ['required', 'string', 'current_password'] : ['nullable'],
        ], [
            'current_password.required' => 'Masukkan password saat ini untuk mengubah email.',
            'current_password.current_password' => 'Password saat ini tidak sesuai.',
        ]);

        unset($data['current_password']);

        if ($emailChanged) {
            $data['email_verified_at'] = null;
        }

        $user->update($data);

        return redirect()->route('profile.edit')->with('status', 'Profil berhasil diperbarui.');
    }

    public function notifications(Request $request): View
    {
        return view('profile.notifications', [
            'user' => $request->user(),
            'types' => \App\Services\NotificationService::TYPES,
            'channels' => \App\Services\NotificationService::CHANNELS,
        ]);
    }

    public function updateNotifications(Request $request): RedirectResponse
    {
        $preferences = [];

        foreach (array_keys(\App\Services\NotificationService::TYPES) as $type) {
            foreach (array_keys(\App\Services\NotificationService::CHANNELS) as $channel) {
                $preferences[$type][$channel] = $request->boolean('preferences.'.$type.'.'.$channel);
            }
        }

        $request->user()->update(['notification_preferences' => $preferences]);

        return redirect()->route('profile.notifications')->with('status', 'Preferensi notifikasi disimpan.');
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'current_password.current_password' => 'Password saat ini tidak sesuai.',
            'password.different' => 'Password baru harus berbeda dari password saat ini.',
        ]);

        $request->user()->update([
            'password' => $data['password'],
            'must_change_password' => false,
        ]);

        return redirect()->route('profile.edit')->with('status', 'Password berhasil diubah.');
    }
}
