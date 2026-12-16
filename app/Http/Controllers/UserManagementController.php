<?php

namespace App\Http\Controllers;

use App\Mail\UserInvitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserManagementController extends Controller
{
    public function index(Request $request): View
    {
        $users = User::query()
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.trim((string) $request->query('q')).'%';
                $query->where(fn ($inner) => $inner
                    ->where('name', 'ilike', $term)
                    ->orWhere('email', 'ilike', $term));
            })
            ->when($request->filled('role'), fn ($query) => $query->where('role', $request->query('role')))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('users.index', [
            'users' => $users,
            'q' => $request->query('q'),
            'role' => $request->query('role'),
        ]);
    }

    public function invite(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('users', 'email')],
            'role' => ['required', Rule::in(User::ROLES)],
        ]);

        $plainToken = Str::random(64);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
            'is_active' => true,
            'must_change_password' => true,
            'password' => Str::random(48),
            'invite_token' => hash('sha256', $plainToken),
            'invite_expires_at' => now()->addDays(7),
            'invited_by' => $request->user()->id,
        ]);

        Mail::to($user->email)->queue(new UserInvitation($user, $plainToken));

        return redirect()->route('users.index')
            ->with('status', "Undangan dikirim ke {$user->email}. Tautan berlaku 7 hari.");
    }

    public function edit(User $user): View
    {
        return view('users.edit', ['user' => $user]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in(User::ROLES)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['is_active'] = $request->boolean('is_active');

        if ($user->id === $request->user()->id) {
            if ($data['role'] !== User::ROLE_ADMIN) {
                return back()->withInput()->withErrors(['role' => 'Anda tidak dapat menurunkan role akun Anda sendiri.']);
            }

            if (! $data['is_active']) {
                return back()->withInput()->withErrors(['is_active' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
            }
        }

        $originalRole = $user->role;
        $wasActive = (bool) $user->is_active;

        $user->update($data);

        if ($data['role'] !== $originalRole || ($wasActive && ! $data['is_active'])) {
            $this->revokeSessions($user);
        }

        return redirect()->route('users.index')->with('status', "Akun {$user->name} berhasil diperbarui.");
    }

    public function password(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user->update([
            'password' => $data['password'],
            'must_change_password' => true,
        ]);

        $this->revokeSessions($user);

        return redirect()->route('users.edit', $user)->with('status', "Password {$user->name} berhasil direset.");
    }

    public function toggle(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->withErrors(['user' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
        }

        $user->update(['is_active' => ! $user->is_active]);

        if (! $user->is_active) {
            $this->revokeSessions($user);
        }

        return back()->with('status', "Akun {$user->name} ".($user->is_active ? 'diaktifkan.' : 'dinonaktifkan.'));
    }

    /**
     * Cabut sesi aktif pengguna (dan token ingat) agar perubahan role/status
     * langsung berlaku.
     */
    private function revokeSessions(User $user): void
    {
        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->delete();

        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
    }
}
