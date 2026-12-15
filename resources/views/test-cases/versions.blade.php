@extends('layouts.app')

@section('title', 'Riwayat Versi Test Case')
@section('subtitle', $testCase->test_id ?: 'Test Case #'.$testCase->id)

@section('content')
    <div class="page-head">
        <div>
            <h2>Riwayat Versi · {{ $testCase->test_id }}</h2>
            <p>{{ $versions->count() }} versi tersimpan. Versi saat ini v{{ (int) $testCase->version }}.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('test-cases.show', $testCase) }}" class="btn btn-secondary">Kembali</a>
            <form method="POST" action="{{ route('test-cases.versions.store', $testCase) }}">
                @csrf
                <button type="submit" class="btn btn-primary">Simpan Versi Sekarang</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            @forelse ($versions as $version)
                <div class="audit-item">
                    <div class="audit-head">
                        <div>
                            <strong>Versi {{ $version->version }}</strong>
                            <span class="small muted">· {{ $version->creator?->name ?? 'Sistem' }}</span>
                        </div>
                        <span class="small muted">{{ $version->created_at?->format('d/m/Y H:i') }}</span>
                    </div>
                    <div class="meta-grid">
                        <div class="meta-item">
                            <div class="label">Modul</div>
                            <div class="value">{{ $version->snapshot['module'] ?? '—' }}</div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Fungsi</div>
                            <div class="value">{{ $version->snapshot['function_name'] ?? '—' }}</div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Build</div>
                            <div class="value">{{ $version->snapshot['build_version'] ?? '—' }}</div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Environment</div>
                            <div class="value">{{ $version->snapshot['environment'] ?? '—' }}</div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Jumlah Langkah</div>
                            <div class="value">{{ count($version->snapshot['steps'] ?? []) }}</div>
                        </div>
                    </div>
                </div>
            @empty
                <div class="empty">Belum ada versi tersimpan. Versi akan tercatat otomatis saat test case diperbarui.</div>
            @endforelse
        </div>
    </div>
@endsection
