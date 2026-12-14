@extends('layouts.app')

@section('title', 'Kelola User')
@section('subtitle', $user->name)

@section('content')
    <div class="page-head">
        <div>
            <h2>{{ $user->name }}</h2>
            <p>{{ $user->email }} · terdaftar {{ $user->created_at?->format('d/m/Y') }}</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('users.index') }}" class="btn btn-secondary">Kembali</a>
        </div>
    </div>

    <div class="grid-2-even">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Informasi Akun</h2>
                    <p>Perbarui nama, email, role, dan status akun.</p>
                </div>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('users.update', $user) }}">
                    @csrf
                    @method('PUT')

                    <div class="form-grid">
                        <div class="field col-12">
                            <label for="name">Nama Lengkap <span class="required">*</span></label>
                            <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" class="input @error('name') is-invalid @enderror" required>
                            @error('name')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-12">
                            <label for="email">Email <span class="required">*</span></label>
                            <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" class="input @error('email') is-invalid @enderror" required>
                            @error('email')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-6">
                            <label for="role">Role <span class="required">*</span></label>
                            <select id="role" name="role" class="select @error('role') is-invalid @enderror" @disabled($user->id === auth()->id())>
                                <option value="tester" @selected(old('role', $user->role) === 'tester')>Tester</option>
                                <option value="developer" @selected(old('role', $user->role) === 'developer')>Developer</option>
                                <option value="admin" @selected(old('role', $user->role) === 'admin')>Administrator</option>
                            </select>
                            @if ($user->id === auth()->id())
                                <input type="hidden" name="role" value="{{ $user->role }}">
                                <div class="hint">Role akun Anda sendiri tidak dapat diturunkan.</div>
                            @endif
                            @error('role')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-6">
                            <label>Status</label>
                            <label class="checkbox" style="margin-top:9px">
                                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active)) @disabled($user->id === auth()->id())>
                                Akun aktif
                            </label>
                            @if ($user->id === auth()->id())
                                <input type="hidden" name="is_active" value="1">
                                <div class="hint">Akun Anda sendiri tidak dapat dinonaktifkan.</div>
                            @endif
                            @error('is_active')<div class="error-text">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="form-actions">
                        <a href="{{ route('users.index') }}" class="btn btn-secondary">Batal</a>
                        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="stack">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2>Reset Password</h2>
                        <p>Password baru minimal 8 karakter.</p>
                    </div>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('users.password', $user) }}">
                        @csrf
                        @method('PUT')

                        <div class="field">
                            <label for="password">Password Baru <span class="required">*</span></label>
                            <input id="password" type="password" name="password" class="input @error('password') is-invalid @enderror" required autocomplete="new-password">
                            @error('password')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field mt-3">
                            <label for="password_confirmation">Konfirmasi Password <span class="required">*</span></label>
                            <input id="password_confirmation" type="password" name="password_confirmation" class="input" required autocomplete="new-password">
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-danger">Reset Password</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Catatan</h2>
                </div>
                <div class="card-body">
                    <div class="steps">
                        <div class="step">Akun nonaktif tidak dapat login, tetapi datanya tetap tersimpan.</div>
                        <div class="step">Role Administrator dapat mengelola user dan membuat akun administrator lain.</div>
                        <div class="step">Setelah reset password, sampaikan password baru kepada pemilik akun melalui kanal aman.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
