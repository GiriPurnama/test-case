@extends('layouts.app')

@section('title', 'Audit Akses File')
@section('subtitle', 'Jejak unduh, pratinjau, unggah, dan hapus file evidence serta lampiran temuan')

@section('content')
    <div class="page-head">
        <div>
            <h2>Audit Akses File</h2>
            <p>{{ number_format($logs->total(), 0, ',', '.') }} akses file tercatat.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('audit-trail.index') }}" class="btn btn-secondary">Audit Trail</a>
        </div>
    </div>

    <div class="card filter-card">
        <div class="card-body">
            <form method="GET" action="{{ route('settings.file-access') }}">
                <div class="filter-grid">
                    <div class="field col-6">
                        <label for="q">Cari nama file / pengguna</label>
                        <input id="q" type="search" name="q" value="{{ $q }}" class="input" placeholder="Nama file atau pengguna…">
                    </div>
                    <div class="field col-3">
                        <label for="action">Aksi</label>
                        <select id="action" name="action" class="select">
                            <option value="">Semua aksi</option>
                            @foreach ($actions as $value => $label)
                                <option value="{{ $value }}" @selected($action === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label>&nbsp;</label>
                        <div class="flex">
                            <button type="submit" class="btn btn-primary" style="flex:1">Terapkan</button>
                            <a href="{{ route('settings.file-access') }}" class="btn btn-secondary">Reset</a>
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
                        <th scope="col">Pengguna</th>
                        <th scope="col">Aksi</th>
                        <th scope="col">File</th>
                        <th scope="col">Objek</th>
                        <th scope="col">IP</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td class="cell-muted nowrap">{{ $log->created_at?->format('d/m/Y H:i:s') }}</td>
                            <td>
                                <div class="cell-title">{{ $log->user?->name ?? 'Sistem' }}</div>
                                <div class="cell-sub">{{ $log->user?->email }}</div>
                            </td>
                            <td><span class="badge {{ $log->action === 'delete' ? 'badge-failed' : ($log->action === 'upload' ? 'badge-passed' : 'badge-type') }}">{{ $log->actionLabel() }}</span></td>
                            <td class="cell-muted">{{ $log->file_name ?: '—' }}</td>
                            <td class="small muted">{{ class_basename($log->fileable_type) }} #{{ $log->fileable_id }}</td>
                            <td class="small muted">{{ $log->ip_address ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty">
                                    <h3>Belum ada catatan akses file</h3>
                                    <p>Aktivitas unduh dan pratinjau file akan tercatat di sini.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $logs->links('partials.pagination') }}
    </div>
@endsection
