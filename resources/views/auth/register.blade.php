@extends('layouts.app')

@section('title', 'Registrasi User Baru')
@section('subtitle', 'Halaman ini hanya dapat diakses setelah login')

@section('content')
    <div class="page-head">
        <div>
            <h2>Registrasi User Baru</h2>
            <p>Buat akun untuk anggota tim QA lain. Anda sedang login sebagai <strong>{{ auth()->user()->name }}</strong>.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('dashboard') }}" class="btn btn-secondary">Kembali ke Dashboard</a>
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Informasi Akun</h2>
                    <p>Password minimal 8 karakter.</p>
                </div>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('users.store') }}">
                    @csrf

                    <div class="form-grid">
                        <div class="field col-12">
                            <label for="name">Nama Lengkap <span class="required">*</span></label>
                            <input id="name" type="text" name="name" value="{{ old('name') }}" class="input @error('name') is-invalid @enderror" required autofocus>
                            @error('name')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-12">
                            <label for="email">Email <span class="required">*</span></label>
                            <input id="email" type="email" name="email" value="{{ old('email') }}" class="input @error('email') is-invalid @enderror" required>
                            @error('email')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-6">
                            <label for="password">Password <span class="required">*</span></label>
                            <input id="password" type="password" name="password" class="input @error('password') is-invalid @enderror" required autocomplete="new-password">
                            @error('password')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-6">
                            <label for="password_confirmation">Konfirmasi Password <span class="required">*</span></label>
                            <input id="password_confirmation" type="password" name="password_confirmation" class="input" required autocomplete="new-password">
                        </div>

                        <div class="field col-6">
                            <label for="role">Role</label>
                            <select id="role" name="role" class="select" {{ auth()->user()->isAdmin() ? '' : 'disabled' }}>
                                <option value="tester" @selected(old('role', 'tester') === 'tester')>Tester</option>
                                <option value="developer" @selected(old('role') === 'developer')>Developer</option>
                                @if (auth()->user()->isAdmin())
                                    <option value="admin" @selected(old('role') === 'admin')>Administrator</option>
                                @endif
                            </select>
                            @unless (auth()->user()->isAdmin())
                                <div class="hint">Hanya administrator yang dapat membuat akun administrator.</div>
                            @endunless
                        </div>
                    </div>

                    <div class="form-actions">
                        <a href="{{ route('dashboard') }}" class="btn btn-secondary">Batal</a>
                        <button type="submit" class="btn btn-primary">Buat Akun</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2>Ketentuan Registrasi</h2>
            </div>
            <div class="card-body">
                <div class="steps">
                    <div class="step">Registrasi hanya tersedia untuk pengguna yang sudah login, sesuai kebijakan keamanan aplikasi.</div>
                    <div class="step">Akun baru langsung aktif dan dapat digunakan untuk login.</div>
                    <div class="step">Gunakan email perusahaan yang valid agar memudahkan audit pengujian.</div>
                    <div class="step">Role <strong>Tester</strong> dapat membuat dan mengubah test case. Role <strong>Developer</strong> hanya melihat temuan yang ditugaskan kepadanya dan dapat menandainya siap diuji. Role <strong>Administrator</strong> juga dapat membuat akun administrator lain.</div>
                </div>
            </div>
        </div>
    </div>
@endsection
