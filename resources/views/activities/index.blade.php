@extends('layouts.app')

@section('title', 'Aktivitas Proyek')
@section('subtitle', $project->name.' · jejak perubahan test case, temuan, requirement, fase, approval, dan rilis')

@section('content')
    <div class="page-head">
        <div>
            <h2>Aktivitas Proyek</h2>
            <p>{{ number_format($logs->total(), 0, ',', '.') }} aktivitas tercatat.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('projects.show', $project) }}" class="btn btn-secondary">Kembali ke Proyek</a>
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
                        <th scope="col">Objek</th>
                        <th scope="col">Perubahan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td class="cell-muted nowrap">{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                            <td class="cell-title">{{ $log->user?->name ?? 'Sistem' }}</td>
                            <td><span class="badge badge-neutral">{{ $log->actionLabel() }}</span></td>
                            <td>
                                @if ($log->subjectUrl())
                                    <a href="{{ $log->subjectUrl() }}" class="small">{{ $log->subjectLabel() }}</a>
                                @else
                                    <span class="small muted">{{ $log->subjectLabel() }}</span>
                                @endif
                            </td>
                            <td>
                                @forelse ($log->changedFields() as $field => $change)
                                    <div class="small">
                                        <strong>{{ $field }}</strong>:
                                        <span class="audit-diff"><span class="old">{{ is_scalar($change['old'] ?? null) ? $change['old'] : json_encode($change['old'] ?? null) }}</span> → <span class="new">{{ is_scalar($change['new'] ?? null) ? $change['new'] : json_encode($change['new'] ?? null) }}</span></span>
                                    </div>
                                @empty
                                    <span class="small muted">—</span>
                                @endforelse
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <div class="empty">
                                    <h3>Belum ada aktivitas</h3>
                                    <p>Perubahan pada proyek ini akan muncul di sini.</p>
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
