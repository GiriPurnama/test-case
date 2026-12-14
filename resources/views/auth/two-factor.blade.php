@extends('layouts.guest')

@section('title', 'Verifikasi Dua Faktor')

@section('content')
    <h1>Verifikasi dua faktor</h1>
    <p class="sub">Masukkan kode 6 digit dari aplikasi authenticator Anda. Jika ponsel hilang, masukkan kode pemulihan.</p>

    @if ($errors->any())
        <div class="alert alert-error">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/></svg>
            <div>{{ $errors->first() }}</div>
        </div>
    @endif

    <form method="POST" action="{{ route('two-factor.verify') }}" class="auth-form">
        @csrf

        <div class="field">
            <label for="code">Kode Autentikasi</label>
            <input id="code" type="text" name="code" class="input @error('code') is-invalid @enderror" inputmode="text" maxlength="12" placeholder="123456 atau ABCD-EFGH" required autofocus autocomplete="one-time-code" value="{{ old('code') }}">
            @error('code')<div class="error-text">{{ $message }}</div>@enderror
        </div>

        <button type="submit" class="btn btn-primary btn-block" style="padding:11px">Verifikasi &amp; Masuk</button>
    </form>

    <div class="auth-note">
        Kehilangan akses ke authenticator? Pakai salah satu kode pemulihan Anda. Setiap kode hanya berlaku sekali.
        <br><a href="{{ route('login') }}">Kembali ke halaman login</a>
    </div>
@endsection
