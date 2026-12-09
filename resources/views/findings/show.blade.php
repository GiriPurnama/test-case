@extends('layouts.app')

@section('title', 'Detail Temuan')
@section('subtitle', $finding->title)

@section('content')
    <div class="page-head">
        <div>
            <div class="flex" style="gap:10px;flex-wrap:wrap">
                <h2>{{ $finding->title }}</h2>
                <span class="badge {{ $finding->severity === 'kritis' ? 'badge-failed' : ($finding->severity === 'tinggi' ? 'badge-blocked' : 'badge-neutral') }}">{{ $finding->severityLabel() }}</span>
                <span class="badge {{ $finding->status === 'ditutup' || $finding->status === 'selesai' ? 'badge-passed' : 'badge-neutral' }}">{{ $finding->statusLabel() }}</span>
            </div>
            <p>Dibuat {{ $finding->created_at?->format('d/m/Y H:i') }} · umur {{ $finding->ageInDays() }} hari</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('findings.index') }}" class="btn btn-secondary">Kembali</a>
            <a href="{{ route('findings.edit', $finding) }}" class="btn btn-primary">Edit</a>
        </div>
    </div>

    <div class="detail-grid">
        <div class="card">
            <div class="card-header">
                <h2>Detail Temuan</h2>
            </div>
            <div class="card-body">
                <div class="prose-block">{{ $finding->description ?: 'Tidak ada deskripsi.' }}</div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2>Informasi</h2>
            </div>
            <div class="card-body">
                <div class="meta-grid" style="grid-template-columns:1fr">
                    <div class="meta-item">
                        <div class="label">Test Case</div>
                        <div class="value">
                            @if ($finding->testCase)
                                <a href="{{ route('test-cases.show', $finding->testCase) }}">{{ $finding->testCase->test_id ?: 'TC-'.$finding->testCase->id }}</a>
                                <div class="small muted">{{ $finding->testCase->module }}</div>
                            @else
                                —
                            @endif
                        </div>
                    </div>
                    <div class="meta-item">
                        <div class="label">PIC</div>
                        <div class="value">{{ $finding->assignee?->name ?? '—' }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Target Penyelesaian</div>
                        <div class="value">{{ $finding->due_date?->format('d/m/Y') ?? '—' }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Proyek</div>
                        <div class="value">{{ $finding->project?->name ?? '—' }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Ditutup Pada</div>
                        <div class="value">{{ $finding->closed_at?->format('d/m/Y H:i') ?? '—' }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
