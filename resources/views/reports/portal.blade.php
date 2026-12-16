@extends('layouts.app')

@section('title', 'Portal UAT')
@section('subtitle', 'Ringkasan untuk Business Owner')

@section('content')
    <div class="page-head">
        <div>
            <h2>Portal UAT Business Owner</h2>
            <p>Lihat progres, cakupan, dan beri keputusan sign-off tanpa mengubah data pengujian.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('reports.quality') }}" class="btn btn-secondary">Laporan Kualitas</a>
        </div>
    </div>

    <div class="meta-grid" style="margin-bottom:16px">
        <div class="meta-item"><div class="label">Progres Eksekusi</div><div class="value" style="font-size:22px;font-weight:800">{{ $metrics['cases']['execution_rate'] }}%</div></div>
        <div class="meta-item"><div class="label">Pass Rate</div><div class="value" style="font-size:22px;font-weight:800">{{ $metrics['cases']['pass_rate'] }}%</div></div>
        <div class="meta-item"><div class="label">Coverage Lulus</div><div class="value" style="font-size:22px;font-weight:800">{{ $metrics['coverage']['percent_passed'] }}%</div></div>
        <div class="meta-item"><div class="label">Temuan Terbuka</div><div class="value" style="font-size:22px;font-weight:800">{{ $metrics['findings']['open'] }}</div></div>
    </div>

    <div class="card">
        <div class="card-header"><h2>Ronde UAT</h2></div>
        <div class="card-body">
            <div style="overflow-x:auto"><table class="data">
                <thead><tr><th>Ronde</th><th>Build</th><th>Progres</th><th>Hasil</th><th>Sign-off</th><th>Aksi</th></tr></thead>
                <tbody>
                    @forelse ($cycles as $cycle)
                        <tr>
                            <td class="small">{{ $cycle->name }}<div class="muted">{{ $cycle->statusLabel() }}</div></td>
                            <td class="small">{{ $cycle->build_version ?: '—' }}<div class="muted">{{ $cycle->environment ?: '' }}</div></td>
                            <td class="small">{{ $cycle->passed }}/{{ $cycle->testCases_count }} passed · {{ $cycle->failed_count }} failed</td>
                            <td class="small">{{ $cycle->gate['can_close'] ? 'Siap disetujui' : implode(', ', $cycle->gate['blockers']) }}</td>
                            <td>
                                @if ($cycle->signoff_decision === 'accepted')
                                    <span class="badge badge-passed">Disetujui</span>
                                @elseif ($cycle->signoff_decision === 'rejected')
                                    <span class="badge badge-failed">Ditolak</span>
                                @else
                                    <span class="badge badge-neutral">Belum</span>
                                @endif
                            </td>
                            <td><a href="{{ route('cycles.index') }}" class="btn btn-secondary btn-sm">Buka Ronde</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="small muted">Belum ada ronde UAT.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2>Temuan Terbuka</h2></div>
        <div class="card-body">
            <table class="data">
                <thead><tr><th>Judul</th><th>Severity</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($openFindings as $finding)
                        <tr><td class="small"><a href="{{ route('findings.show', $finding) }}">{{ $finding->title }}</a></td><td class="small">{{ $finding->severity }}</td><td class="small">{{ \App\Models\UatFinding::STATUSES[$finding->status] ?? $finding->status }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="small muted">Tidak ada temuan terbuka.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
