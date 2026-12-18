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

                    <div class="field mt-3">
                        <label for="profile_current_password">Password Saat Ini</label>
                        <input id="profile_current_password" type="password" name="current_password" class="input @error('current_password') is-invalid @enderror" autocomplete="current-password">
                        <div class="hint">Wajib diisi bila Anda mengubah alamat email.</div>
                        @error('current_password')<div class="error-text">{{ $message }}</div>@enderror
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

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Autentikasi Dua Faktor (2FA)</h2>
                <p>Lindungi akun dengan kode 6 digit dari aplikasi authenticator.</p>
            </div>
            @if ($user->hasTwoFactorEnabled())
                <span class="badge badge-passed">Aktif</span>
            @else
                <span class="badge badge-neutral">Belum aktif</span>
            @endif
        </div>
        <div class="card-body">
            @if ($user->hasTwoFactorEnabled())
                <p class="small muted">Setiap login akan meminta kode dari aplikasi authenticator Anda. Nonaktifkan hanya jika perangkat authenticator hilang.</p>

                @if (session('recovery_codes'))
                    <div class="alert alert-info" style="margin-top:12px">
                        <div>
                            <strong>Simpan kode pemulihan ini sekarang.</strong>
                            Kode hanya ditampilkan satu kali. Setiap kode bisa dipakai sekali jika aplikasi authenticator tidak bisa dibuka.
                            <div class="meta-grid mt-3" style="grid-template-columns:repeat(4,minmax(0,1fr));gap:8px">
                                @foreach (session('recovery_codes') as $recoveryCode)
                                    <div class="meta-item mono" style="letter-spacing:1px">{{ $recoveryCode }}</div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endif

                <p class="small muted" style="margin-top:12px">
                    Sisa kode pemulihan: <strong>{{ count($user->two_factor_recovery_codes ?? []) }}</strong>.
                </p>

                <form method="POST" action="{{ route('two-factor.recovery-codes') }}" class="evidence-upload" style="margin-top:8px">
                    @csrf

                    <div class="field" style="max-width:320px">
                        <label for="recovery_password">Password untuk membuat kode baru</label>
                        <input id="recovery_password" type="password" name="password" class="input @error('password') is-invalid @enderror" required autocomplete="current-password">
                        @error('password')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <button type="submit" class="btn btn-secondary">Buat Ulang Kode Pemulihan</button>
                </form>

                <form method="POST" action="{{ route('two-factor.disable') }}" class="evidence-upload" style="margin-top:12px">
                    @csrf
                    @method('DELETE')

                    <div class="field" style="max-width:320px">
                        <label for="two_factor_password">Konfirmasi Password</label>
                        <input id="two_factor_password" type="password" name="password" class="input @error('password') is-invalid @enderror" required autocomplete="current-password">
                        @error('password')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <button type="submit" class="btn btn-danger">Nonaktifkan 2FA</button>
                </form>
            @elseif ($twoFactorSecret)
                <p class="small muted">Masukkan kode rahasia berikut ke aplikasi authenticator (Google Authenticator, Microsoft Authenticator, Authy, dan sejenisnya), lalu masukkan kode 6 digit untuk mengaktifkan.</p>

                <div class="meta-grid mt-3" style="grid-template-columns:1fr 1fr">
                    <div class="meta-item">
                        <div class="label">Kode Rahasia</div>
                        <div class="value mono" style="font-size:15px;letter-spacing:1px">{{ $twoFactorSecret }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">URI Authenticator</div>
                        <div class="value" style="word-break:break-all;font-size:11px">
                            <a href="{{ $twoFactorQrUrl }}" target="_blank" rel="noopener">Buka tautan otpauth</a>
                        </div>
                    </div>
                </div>

                <form method="POST" action="{{ route('two-factor.confirm') }}" class="evidence-upload" style="margin-top:16px">
                    @csrf

                    <div class="field" style="max-width:260px">
                        <label for="two_factor_code">Kode 6 Digit</label>
                        <input id="two_factor_code" type="text" name="code" class="input @error('code') is-invalid @enderror" inputmode="numeric" maxlength="6" placeholder="123456" required autocomplete="one-time-code">
                        @error('code')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <button type="submit" class="btn btn-primary">Verifikasi &amp; Aktifkan</button>
                </form>
            @else
                <p class="small muted">Aktifkan 2FA untuk menambah lapisan keamanan saat login. Anda memerlukan aplikasi authenticator di ponsel.</p>

                <form method="POST" action="{{ route('two-factor.setup') }}" style="margin-top:12px">
                    @csrf
                    <button type="submit" class="btn btn-primary">Aktifkan 2FA</button>
                </form>
            @endif
        </div>
    </div>
@endsection
