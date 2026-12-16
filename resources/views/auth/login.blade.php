@extends('layouts.guest')

@section('title', 'Masuk')

@section('content')
    <h1>Selamat datang kembali</h1>
    <p class="sub">Masuk untuk mengelola test case dan hasil pengujian UAT.</p>

    @if (session('status'))
        <div class="alert alert-success">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/></svg>
            <div>{{ session('status') }}</div>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-error">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/></svg>
            <div>{{ $errors->first() }}</div>
        </div>
    @endif

    <form method="POST" action="{{ route('login.store') }}" class="auth-form">
        @csrf

        <div class="field">
            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" class="input @error('email') is-invalid @enderror" placeholder="nama@perusahaan.com" required autofocus autocomplete="username">
            @error('email')<div class="error-text">{{ $message }}</div>@enderror
        </div>

        <div class="field">
            <label for="password">Password</label>
            <input id="password" type="password" name="password" class="input @error('password') is-invalid @enderror" placeholder="Masukkan password" required autocomplete="current-password">
            @error('password')<div class="error-text">{{ $message }}</div>@enderror
        </div>

        <div class="auth-extra">
            <label class="checkbox">
                <input type="checkbox" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
                Ingat saya
            </label>
            <a href="{{ route('password.request') }}" class="small">Lupa password?</a>
        </div>

        <button type="submit" class="btn btn-primary btn-block" style="padding:11px">
            Masuk ke Dashboard
        </button>
    </form>

    @if (\App\Http\Controllers\Auth\SsoController::configured())
        <div class="flex" style="margin-top:14px">
            <a href="{{ route('auth.sso.redirect') }}" class="btn btn-secondary btn-block">Masuk dengan SSO (OIDC)</a>
        </div>
    @endif

   
@endsection
