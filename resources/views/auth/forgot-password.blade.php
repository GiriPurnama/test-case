@extends('layouts.guest')

@section('title', 'Lupa Password')

@section('content')
    <h1>Lupa password</h1>
    <p class="sub">Masukkan email akun Anda. Kami akan mengirim tautan untuk mengatur ulang password.</p>

    @if (session('status'))
        <div class="alert alert-success">
            <div>{{ session('status') }}</div>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-error">
            <div>{{ $errors->first() }}</div>
        </div>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="auth-form">
        @csrf

        <div class="field">
            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" class="input @error('email') is-invalid @enderror" placeholder="nama@perusahaan.com" required autofocus autocomplete="username">
            @error('email')<div class="error-text">{{ $message }}</div>@enderror
        </div>

        <button type="submit" class="btn btn-primary btn-block" style="padding:11px">Kirim Tautan Reset</button>
    </form>

    <p class="small muted" style="margin-top:16px"><a href="{{ route('login') }}">Kembali ke halaman masuk</a></p>
@endsection
