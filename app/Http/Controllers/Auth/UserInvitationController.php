<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class UserInvitationController extends Controller
{
    public function show(string $token): View
    {
        $user = $this->findInvitedUser($token);

        return view('auth.accept-invitation', [
            'token' => $token,
            'email' => $user->email,
            'name' => $user->name,
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $user = $this->findInvitedUser($token);

        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user->forceFill([
            'password' => $data['password'],
            'must_change_password' => false,
            'invite_token' => null,
            'invite_expires_at' => null,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        Auth::login($user);
        $request->session()->regenerate();

        LoginHistory::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
            'successful' => true,
            'reason' => 'invitation_accepted',
        ]);

        return redirect()->route('dashboard')->with('status', 'Selamat datang! Password Anda sudah dibuat.');
    }

    private function findInvitedUser(string $token): User
    {
        $user = User::query()
            ->where('invite_token', hash('sha256', $token))
            ->where('is_active', true)
            ->first();

        abort_if(! $user || ! $user->invite_expires_at || $user->invite_expires_at->isPast(), 410, 'Undangan tidak valid atau sudah kedaluwarsa.');

        return $user;
    }
}
