@extends('layouts.guest')

@section('title', 'Atur Ulang Password')

@section('content')
    <h1>Atur ulang password</h1>
    <p class="sub">Buat password baru minimal 8 karakter.</p>

    @if ($errors->any())
        <div class="alert alert-error">
            <div>{{ $errors->first() }}</div>
        </div>
    @endif

    <form method="POST" action="{{ route('password.update') }}" class="auth-form">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div class="field">
            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email', $email) }}" class="input" required autocomplete="username">
        </div>

        <div class="field">
            <label for="password">Password Baru</label>
            <input id="password" type="password" name="password" class="input" required minlength="8" autocomplete="new-password">
        </div>

        <div class="field">
            <label for="password_confirmation">Konfirmasi Password Baru</label>
            <input id="password_confirmation" type="password" name="password_confirmation" class="input" required autocomplete="new-password">
        </div>

        <button type="submit" class="btn btn-primary btn-block" style="padding:11px">Simpan Password Baru</button>
    </form>
@endsection
