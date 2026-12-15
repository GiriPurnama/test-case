@extends('layouts.app')

@section('title', 'Manajemen User')
@section('subtitle', 'Kelola role, status aktif, dan password pengguna')

@section('content')
    <div class="page-head">
        <div>
            <h2>Manajemen User</h2>
            <p>{{ number_format($users->total(), 0, ',', '.') }} akun terdaftar.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('users.create') }}" class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                Registrasi User
            </a>
        </div>
    </div>

    <div class="card filter-card">
        <div class="card-body">
            <form method="GET" action="{{ route('users.index') }}">
                <div class="filter-grid">
                    <div class="field col-6">
                        <label for="q">Pencarian</label>
                        <input id="q" type="search" name="q" value="{{ $q }}" class="input" placeholder="Nama atau email…">
                    </div>
                    <div class="field col-3">
                        <label for="role">Role</label>
                        <select id="role" name="role" class="select">
                            <option value="">Semua role</option>
                            <option value="admin" @selected($role === 'admin')>Administrator</option>
                            <option value="tester" @selected($role === 'tester')>Tester</option>
                            <option value="developer" @selected($role === 'developer')>Developer</option>
                        </select>
                    </div>
                    <div class="field col-3">
                        <label>&nbsp;</label>
                        <div class="flex">
                            <button type="submit" class="btn btn-primary" style="flex:1">Terapkan</button>
                            <a href="{{ route('users.index') }}" class="btn btn-secondary">Reset</a>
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
                        <th scope="col">Nama</th>
                        <th scope="col">Email</th>
                        <th scope="col">Role</th>
                        <th scope="col">Status</th>
                        <th scope="col">Terdaftar</th>
                        <th scope="col" style="width:210px"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr>
                            <td>
                                <div class="flex">
                                    <div class="avatar" style="width:32px;height:32px;font-size:11px">{{ strtoupper(substr($user->name, 0, 1)) }}</div>
                                    <div>
                                        <div class="cell-title">{{ $user->name }}</div>
                                        @if ($user->id === auth()->id())
                                            <div class="cell-sub">Akun Anda</div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="cell-muted">{{ $user->email }}</td>
                            <td>
                                <span class="badge {{ $user->isAdmin() ? 'badge-type' : 'badge-neutral' }}">
                                    {{ $user->roleLabel() }}
                                </span>
                            </td>
                            <td>
                                <span class="badge {{ $user->is_active ? 'badge-passed' : 'badge-failed' }}">
                                    {{ $user->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="cell-muted nowrap">{{ $user->created_at?->format('d/m/Y') }}</td>
                            <td>
                                <div class="actions">
                                    <a href="{{ route('users.edit', $user) }}" class="btn btn-secondary btn-sm">Kelola</a>
                                    <form method="POST" action="{{ route('users.toggle', $user) }}" data-confirm="{{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }} akun {{ $user->name }}?">
                                        @csrf
                                        <button type="submit" class="btn btn-sm {{ $user->is_active ? 'btn-danger' : 'btn-success' }}" @disabled($user->id === auth()->id())>
                                            {{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty">
                                    <h3>User tidak ditemukan</h3>
                                    <p>Ubah kata kunci atau filter role.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $users->links('partials.pagination') }}
    </div>
@endsection
