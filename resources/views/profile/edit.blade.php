@extends('layouts.app')

@section('title', 'Profil Saya')
@section('subtitle', 'Kelola informasi akun dan password Anda')

@section('content')
    <div class="page-head">
        <div>
            <h2>Profil Saya</h2>
            <p>{{ $user->email }} · {{ $user->role === 'admin' ? 'Administrator' : 'Tester' }}</p>
        </div>
    </div>

    @if ($user->must_change_password)
        <div class="alert alert-info">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
            <div>Akun Anda menggunakan password sementara. Ganti password terlebih dahulu sebelum mengakses menu lain.</div>
        </div>
    @endif

    <div class="grid-2-even">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Informasi Akun</h2>
                    <p>Perbarui nama dan alamat email Anda.</p>
                </div>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('profile.update') }}">
                    @csrf
                    @method('PUT')

                    <div class="field">
                        <label for="name">Nama Lengkap <span class="required">*</span></label>
                        <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" class="input @error('name') is-invalid @enderror" required>
                        @error('name')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field mt-3">
                        <label for="email">Email <span class="required">*</span></label>
                        <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" class="input @error('email') is-invalid @enderror" required>
                        @error('email')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Simpan Profil</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Ubah Password</h2>
                    <p>Masukkan password saat ini untuk mengonfirmasi.</p>
                </div>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('profile.password') }}">
                    @csrf
                    @method('PUT')

                    <div class="field">
                        <label for="current_password">Password Saat Ini <span class="required">*</span></label>
                        <input id="current_password" type="password" name="current_password" class="input @error('current_password') is-invalid @enderror" required autocomplete="current-password">
                        @error('current_password')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field mt-3">
                        <label for="password">Password Baru <span class="required">*</span></label>
                        <input id="password" type="password" name="password" class="input @error('password') is-invalid @enderror" required autocomplete="new-password">
                        <div class="hint">Minimal 8 karakter dan berbeda dari password saat ini.</div>
                        @error('password')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field mt-3">
                        <label for="password_confirmation">Konfirmasi Password Baru <span class="required">*</span></label>
                        <input id="password_confirmation" type="password" name="password_confirmation" class="input" required autocomplete="new-password">
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Ubah Password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
