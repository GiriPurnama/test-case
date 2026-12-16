@extends('layouts.app')

@section('title', 'Temuan Terhapus')
@section('subtitle', 'Kembalikan temuan yang terhapus')

@section('content')
    <div class="page-head">
        <div>
            <h2>Temuan Terhapus (Recycle Bin)</h2>
            <p>Temuan yang dihapus dapat dikembalikan.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('findings.index') }}" class="btn btn-secondary">Kembali ke Daftar</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div style="overflow-x:auto"><table class="data">
                <thead><tr><th>Judul</th><th>Proyek</th><th>Status</th><th>Dihapus</th><th>Aksi</th></tr></thead>
                <tbody>
                    @forelse ($findings as $finding)
                        <tr>
                            <td class="small">{{ $finding->title }}</td>
                            <td class="small">{{ $finding->effectiveProject()?->name ?? '—' }}</td>
                            <td class="small">{{ $finding->statusLabel() }}</td>
                            <td class="small">{{ $finding->deleted_at?->format('d/m/Y H:i') }}</td>
                            <td>
                                @if (! auth()->user()->isDeveloper())
                                    <form method="POST" action="{{ route('findings.restore', $finding->id) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-primary btn-sm">Kembalikan</button>
                                    </form>
                                @else
                                    <span class="small muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="small muted">Tidak ada temuan terhapus.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
            <div class="mt-3">{{ $findings->links() }}</div>
        </div>
    </div>
@endsection
