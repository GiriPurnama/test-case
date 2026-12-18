@extends('layouts.app')

@section('title', 'Tugas Retest')
@section('subtitle', 'Temuan yang sudah diperbaiki dan menunggu uji ulang')

@section('content')
    <div class="page-head">
        <div>
            <h2>Tugas Retest</h2>
            <p>Temuan berstatus <strong>Siap Diuji</strong> yang ditugaskan kepada Anda atau belum ditugaskan.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('findings.index', ['status' => 'siap_uji']) }}" class="btn btn-secondary">Semua Temuan Siap Diuji</a>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col">Temuan</th>
                        <th scope="col">Test Case</th>
                        <th scope="col">PIC Perbaikan</th>
                        <th scope="col">Ditugaskan Ke</th>
                        <th scope="col">Target Uji</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($findings as $finding)
                        <tr>
                            <td>
                                <a href="{{ route('findings.show', $finding) }}" class="cell-title">{{ $finding->title }}</a>
                                <div class="cell-sub">{{ $finding->severityLabel() }} · {{ $finding->priorityLabel() }} · {{ $finding->project?->name ?? '—' }}</div>
                            </td>
                            <td class="cell-muted">{{ $finding->testCase?->test_id ?: '—' }}</td>
                            <td class="cell-muted">{{ $finding->assignee?->name ?? '—' }}</td>
                            <td class="cell-muted">{{ $finding->retestAssignee?->name ?? 'Belum ditugaskan' }}</td>
                            <td class="cell-muted nowrap">{{ $finding->retest_date?->format('d/m/Y') ?? '—' }}</td>
                            <td>
                                <a href="{{ route('findings.show', $finding) }}" class="btn btn-primary btn-sm">Uji Ulang</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty">
                                    <h3>Tidak ada tugas retest</h3>
                                    <p>Temuan akan muncul di sini setelah developer menandainya Siap Diuji.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($findings->hasPages())
            <div class="card-body">{{ $findings->links() }}</div>
        @endif
    </div>
@endsection
