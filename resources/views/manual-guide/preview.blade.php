@extends('layouts.app')

@section('title', 'Pratinjau Manual Guide')
@section('subtitle', 'Lihat ringkasan sebelum mengunduh')

@section('content')
    <div class="page-head">
        <div>
            <h2>Pratinjau Manual Guide</h2>
            <p>{{ $cases->count() }} test case · {{ count($steps) }} langkah · estimasi {{ $format === 'pdf' ? $estimatedPages.' halaman' : $estimatedSlides.' slide' }}.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('manual-guide.index') }}" class="btn btn-secondary">Kembali</a>
            <a href="{{ route('manual-guide.download', request()->query()) }}" class="btn btn-primary">Unduh Sekarang</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div style="background:{{ $meta['cover_color'] }};color:#fff;border-radius:8px;padding:28px 26px">
                <div style="font-size:10px;letter-spacing:2px;color:#a9c1db">MANUAL GUIDE</div>
                <h2 style="color:#fff;margin:8px 0 6px">{{ $meta['title'] }}</h2>
                <div style="color:#dbe7f5">{{ $meta['subtitle'] }}</div>
                <div class="small" style="margin-top:16px;color:#a9c1db">
                    {{ $meta['application'] }} · {{ $meta['work_order'] }} · {{ $meta['environment'] }} · {{ $meta['period_label'] }}
                </div>
            </div>
        </div>
    </div>

    <div class="grid-2 mt-3">
        <div class="card">
            <div class="card-header"><h2>Daftar Isi</h2></div>
            <div class="card-body">
                @forelse ($toc as $entry)
                    <div class="flex-between" style="padding:6px 0;border-bottom:1px solid #f1f5f9">
                        <strong>{{ $entry['module'] }}</strong>
                        <span class="small muted">{{ $entry['cases'] }} test case · {{ $entry['steps'] }} langkah</span>
                    </div>
                @empty
                    <div class="small muted">Tidak ada langkah pada pilihan ini.</div>
                @endforelse
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2>Ringkasan</h2></div>
            <div class="card-body">
                <div class="meta-grid">
                    <div class="meta-item"><div class="label">Test Case</div><div class="value">{{ $cases->count() }}</div></div>
                    <div class="meta-item"><div class="label">Langkah</div><div class="value">{{ count($steps) }}</div></div>
                    <div class="meta-item"><div class="label">Estimasi</div><div class="value">{{ $format === 'pdf' ? $estimatedPages.' halaman' : $estimatedSlides.' slide' }}</div></div>
                    <div class="meta-item"><div class="label">Temuan</div><div class="value">{{ $options['include_findings'] ? collect($findingSummary)->sum('total') : 0 }}</div></div>
                </div>
                <div class="small muted mt-3">
                    @if ($options['with_qr'])
                        QR code akan ditambahkan pada sampul PDF.
                    @endif
                    @if ($options['split'])
                        Hasil unduhan akan berupa ZIP satu file per modul.
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Cuplikan Langkah</h2>
                <p>Menampilkan maksimal 3 langkah pertama.</p>
            </div>
        </div>
        <div class="card-body">
            <div class="grid-2">
                @foreach (collect($steps)->take(3) as $step)
                    <div class="card" style="box-shadow:none">
                        <div class="card-body">
                            <div class="small muted">Langkah {{ $step['number'] }} · {{ $step['case']->module }}</div>
                            <div class="cell-title">{{ $step['evidence']->guide_caption ?: $step['case']->function_name }}</div>
                            <img src="{{ route('test-cases.evidence.preview', [$step['case'], $step['evidence']]) }}" alt="Pratinjau langkah" style="width:100%;border:1px solid #e2e8f0;border-radius:6px;margin-top:8px">
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endsection
