@extends('layouts.app')

@section('title', 'Riwayat Login')
@section('subtitle', 'Pantau percobaan masuk ke aplikasi')

@section('content')
    <div class="page-head">
        <div>
            <h2>Riwayat Login</h2>
            <p>Catatan percobaan login berhasil maupun gagal, termasuk verifikasi 2FA.</p>
        </div>
    </div>

    <div class="card filter-card">
        <div class="card-body">
            <form method="GET" action="{{ route('login-history.index') }}">
                <div class="filter-grid">
                    <div class="field col-5">
                        <label for="q">Email / IP</label>
                        <input id="q" type="search" name="q" value="{{ $q }}" class="input" placeholder="Cari email atau alamat IP…">
                    </div>
                    <div class="field col-3">
                        <label for="status">Status</label>
                        <select id="status" name="status" class="select">
                            <option value="">Semua status</option>
                            <option value="success" @selected($status === 'success')>Berhasil</option>
                            <option value="failed" @selected($status === 'failed')>Gagal</option>
                        </select>
                    </div>
                    <div class="field col-3">
                        <label>&nbsp;</label>
                        <div class="flex">
                            <button type="submit" class="btn btn-primary" style="flex:1">Terapkan</button>
                            <a href="{{ route('login-history.index') }}" class="btn btn-secondary">Reset</a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col">Waktu</th>
                        <th scope="col">Email</th>
                        <th scope="col">Status</th>
                        <th scope="col">Keterangan</th>
                        <th scope="col">IP</th>
                        <th scope="col">User Agent</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td class="cell-muted nowrap">{{ $log->created_at?->format('d/m/Y H:i:s') }}</td>
                            <td>{{ $log->email ?: '—' }}</td>
                            <td>
                                @if ($log->successful)
                                    <span class="badge badge-passed">Berhasil</span>
                                @else
                                    <span class="badge badge-failed">Gagal</span>
                                @endif
                            </td>
                            <td class="cell-muted">{{ $log->reasonLabel() }}</td>
                            <td class="mono nowrap">{{ $log->ip_address ?: '—' }}</td>
                            <td class="cell-muted"><span class="small">{{ \Illuminate\Support\Str::limit((string) $log->user_agent, 70) ?: '—' }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty">Belum ada riwayat login.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $logs->links('partials.pagination') }}
    </div>
@endsection
