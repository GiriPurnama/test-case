@extends('layouts.app')

@section('title', 'Log Webhook')
@section('subtitle', 'Riwayat pengiriman webhook')

@section('content')
    <div class="page-head">
        <div>
            <h2>Log Pengiriman Webhook</h2>
            <p>Pantau pengiriman webhook dan jadwalkan ulang yang gagal.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('settings.integrations') }}" class="btn btn-secondary">Pengaturan Integrasi</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div style="overflow-x:auto"><table class="data">
                <thead><tr><th>Waktu</th><th>Event</th><th>URL</th><th>Status</th><th>Percobaan</th><th>Error</th><th>Aksi</th></tr></thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td class="small">{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                            <td class="small mono">{{ $log->event ?: '—' }}</td>
                            <td class="small" style="max-width:240px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $log->url }}</td>
                            <td>
                                @if ($log->success)
                                    <span class="badge badge-passed">Terkirim</span>
                                @else
                                    <span class="badge badge-failed">Gagal {{ $log->status_code ? '('.$log->status_code.')' : '' }}</span>
                                @endif
                            </td>
                            <td class="small">{{ $log->attempts }}</td>
                            <td class="small" style="max-width:280px">{{ \Illuminate\Support\Str::limit($log->error, 120) }}</td>
                            <td>
                                @unless ($log->success)
                                    <form method="POST" action="{{ route('settings.webhooks.retry', $log) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-secondary btn-sm">Kirim Ulang</button>
                                    </form>
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="small muted">Belum ada log webhook.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
            <div class="mt-3">{{ $logs->links() }}</div>
        </div>
    </div>
@endsection
