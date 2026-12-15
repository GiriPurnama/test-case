@extends('layouts.app')

@section('title', 'Perbandingan Versi Manual Guide')
@section('subtitle', 'Lihat perubahan antara dua export')

@section('content')
    <div class="page-head">
        <div>
            <h2>Perbandingan Versi</h2>
            <p>{{ $left->title }} vs {{ $right->title }}</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('manual-guide.history') }}" class="btn btn-secondary">Kembali</a>
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <div class="card-header"><h2>Versi Lama</h2></div>
            <div class="card-body">
                <div class="meta-grid" style="grid-template-columns:1fr">
                    <div class="meta-item"><div class="label">Judul</div><div class="value">{{ $left->title }}</div></div>
                    <div class="meta-item"><div class="label">Versi / Status</div><div class="value">{{ $left->version ?: '—' }} · {{ $left->statusLabel() }}</div></div>
                    <div class="meta-item"><div class="label">Format</div><div class="value">{{ $left->formatLabel() }} · {{ $left->narrationLabel() }}</div></div>
                    <div class="meta-item"><div class="label">Isi</div><div class="value">{{ $left->case_count }} test case · {{ $left->step_count }} langkah</div></div>
                    <div class="meta-item"><div class="label">Dibuat</div><div class="value">{{ $left->created_at?->format('d/m/Y H:i') }} oleh {{ $left->user?->name }}</div></div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2>Versi Baru</h2></div>
            <div class="card-body">
                <div class="meta-grid" style="grid-template-columns:1fr">
                    <div class="meta-item"><div class="label">Judul</div><div class="value">{{ $right->title }}</div></div>
                    <div class="meta-item"><div class="label">Versi / Status</div><div class="value">{{ $right->version ?: '—' }} · {{ $right->statusLabel() }}</div></div>
                    <div class="meta-item"><div class="label">Format</div><div class="value">{{ $right->formatLabel() }} · {{ $right->narrationLabel() }}</div></div>
                    <div class="meta-item"><div class="label">Isi</div><div class="value">{{ $right->case_count }} test case · {{ $right->step_count }} langkah</div></div>
                    <div class="meta-item"><div class="label">Dibuat</div><div class="value">{{ $right->created_at?->format('d/m/Y H:i') }} oleh {{ $right->user?->name }}</div></div>
                </div>
            </div>
        </div>
    </div>

    <div class="grid-2 mt-3">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Test Case Ditambahkan</h2>
                    <p>{{ $added->count() }} test case baru pada versi ini.</p>
                </div>
            </div>
            <div class="card-body">
                @forelse ($added as $case)
                    <div style="padding:6px 0;border-bottom:1px solid #f1f5f9">
                        <div class="cell-title">{{ $case->test_id }} · {{ $case->function_name ?: $case->module }}</div>
                        <div class="cell-sub">{{ $case->module }}</div>
                    </div>
                @empty
                    <div class="small muted">Tidak ada test case baru.</div>
                @endforelse
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Test Case Dihapus</h2>
                    <p>{{ $removed->count() }} test case tidak lagi ada pada versi baru.</p>
                </div>
            </div>
            <div class="card-body">
                @forelse ($removed as $case)
                    <div style="padding:6px 0;border-bottom:1px solid #f1f5f9">
                        <div class="cell-title">{{ $case->test_id }} · {{ $case->function_name ?: $case->module }}</div>
                        <div class="cell-sub">{{ $case->module }}</div>
                    </div>
                @empty
                    <div class="small muted">Tidak ada test case yang dihapus.</div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header"><h2>Perubahan Konfigurasi</h2></div>
        <div class="card-body">
            <table class="data">
                <thead>
                    <tr><th scope="col">Aspek</th><th scope="col">Versi Lama</th><th scope="col">Versi Baru</th></tr>
                </thead>
                <tbody>
                    @php
                        $rows = [
                            ['Judul', $left->title, $right->title],
                            ['Format', $left->formatLabel(), $right->formatLabel()],
                            ['Narasi', $left->narrationLabel(), $right->narrationLabel()],
                            ['Versi', $left->version ?: '—', $right->version ?: '—'],
                            ['Status', $left->statusLabel(), $right->statusLabel()],
                            ['Jumlah Test Case', (string) $left->case_count, (string) $right->case_count],
                            ['Jumlah Langkah', (string) $left->step_count, (string) $right->step_count],
                        ];
                    @endphp
                    @foreach ($rows as [$label, $old, $new])
                        <tr>
                            <td class="cell-title">{{ $label }}</td>
                            <td class="{{ $old === $new ? 'cell-muted' : '' }}">{{ $old }}</td>
                            <td class="{{ $old === $new ? 'cell-muted' : '' }}">{{ $new }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
