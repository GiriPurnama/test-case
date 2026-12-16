@extends('layouts.guest')

@section('title', 'Terima Undangan')

@section('content')
    <h1>Terima undangan</h1>
    <p class="sub">Halo {{ $name }} ({{ $email }}). Buat password untuk mulai menggunakan akun Anda.</p>

    @if ($errors->any())
        <div class="alert alert-error">
            <div>{{ $errors->first() }}</div>
        </div>
    @endif

    <form method="POST" action="{{ route('invitation.accept.store', $token) }}" class="auth-form">
        @csrf

        <div class="field">
            <label for="password">Password Baru</label>
            <input id="password" type="password" name="password" class="input" required minlength="8" autocomplete="new-password">
        </div>

        <div class="field">
            <label for="password_confirmation">Konfirmasi Password Baru</label>
            <input id="password_confirmation" type="password" name="password_confirmation" class="input" required autocomplete="new-password">
        </div>

        <button type="submit" class="btn btn-primary btn-block" style="padding:11px">Aktifkan Akun</button>
    </form>
@endsection
