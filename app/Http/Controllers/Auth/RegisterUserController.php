<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RegisterUserController extends Controller
{
    /**
     * Registrasi hanya dapat diakses setelah pengguna login.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['nullable', Rule::in([User::ROLE_ADMIN, User::ROLE_TESTER])],
        ]);

        // Hanya administrator yang boleh membuat akun administrator lain.
        if (! $request->user()->isAdmin()) {
            $data['role'] = User::ROLE_TESTER;
        }

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => $data['role'] ?? User::ROLE_TESTER,
            'must_change_password' => true,
        ]);

        return redirect()->route('users.create')
            ->with('status', "Akun {$user->name} ({$user->email}) berhasil dibuat.");
    }
}
