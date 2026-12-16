@extends('layouts.app')

@section('title', 'Laporan Kualitas')
@section('subtitle', 'Metrik kualitas UAT')

@section('content')
    <div class="page-head">
        <div>
            <h2>Laporan Kualitas</h2>
            <p>Ringkasan eksekusi, cakupan requirement, temuan, dan uji otomatis.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('export.index', ['period' => 'all']) }}" class="btn btn-secondary">Export Hasil</a>
        </div>
    </div>

    <div class="meta-grid" style="margin-bottom:16px">
        <div class="meta-item"><div class="label">Total Test Case</div><div class="value" style="font-size:22px;font-weight:800">{{ $metrics['cases']['total'] }}</div></div>
        <div class="meta-item"><div class="label">Pass Rate</div><div class="value" style="font-size:22px;font-weight:800">{{ $metrics['cases']['pass_rate'] }}%</div></div>
        <div class="meta-item"><div class="label">Progres Eksekusi</div><div class="value" style="font-size:22px;font-weight:800">{{ $metrics['cases']['execution_rate'] }}%</div></div>
        <div class="meta-item"><div class="label">Temuan Terbuka</div><div class="value" style="font-size:22px;font-weight:800">{{ $metrics['findings']['open'] }}</div></div>
        <div class="meta-item"><div class="label">Reopen Rate</div><div class="value" style="font-size:22px;font-weight:800">{{ $metrics['findings']['reopen_rate'] }}%</div></div>
        <div class="meta-item"><div class="label">Kepadatan Temuan</div><div class="value" style="font-size:22px;font-weight:800">{{ $metrics['findings']['density'] }}</div></div>
        <div class="meta-item"><div class="label">Rata-rata Umur Temuan</div><div class="value" style="font-size:22px;font-weight:800">{{ $metrics['findings']['avg_aging_days'] }} hari</div></div>
        <div class="meta-item"><div class="label">Automation Pass Rate</div><div class="value" style="font-size:22px;font-weight:800">{{ $metrics['automation']['pass_rate'] }}%</div></div>
    </div>

    <div class="card">
        <div class="card-header"><h2>Cakupan Requirement</h2></div>
        <div class="card-body">
            <table class="data">
                <thead><tr><th>Tahap</th><th>Jumlah</th><th>Persen</th></tr></thead>
                <tbody>
                    <tr><td>Tertaut test case</td><td>{{ $metrics['coverage']['linked'] }} / {{ $metrics['coverage']['total'] }}</td><td>{{ $metrics['coverage']['percent_linked'] }}%</td></tr>
                    <tr><td>Sudah diuji (bukan Belum Diuji)</td><td>{{ $metrics['coverage']['executed'] }} / {{ $metrics['coverage']['total'] }}</td><td>{{ $metrics['coverage']['percent_executed'] }}%</td></tr>
                    <tr><td>Lulus semua</td><td>{{ $metrics['coverage']['passed'] }} / {{ $metrics['coverage']['total'] }}</td><td>{{ $metrics['coverage']['percent_passed'] }}%</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid-2-even">
        <div class="card">
            <div class="card-header"><h2>Per Build / Versi</h2></div>
            <div class="card-body">
                <div style="overflow-x:auto"><table class="data">
                    <thead><tr><th>Build</th><th>Total</th><th>Passed</th><th>Failed</th></tr></thead>
                    <tbody>
                        @forelse ($metrics['builds'] as $row)
                            <tr><td class="mono small">{{ $row->build }}</td><td>{{ $row->total }}</td><td>{{ $row->passed }}</td><td>{{ $row->failed }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="small muted">Belum ada data.</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2>Per Tester</h2></div>
            <div class="card-body">
                <div style="overflow-x:auto"><table class="data">
                    <thead><tr><th>Tester</th><th>Total</th><th>Passed</th><th>Failed</th><th>Belum Diuji</th></tr></thead>
                    <tbody>
                        @forelse ($metrics['testers'] as $row)
                            <tr><td class="small">{{ $row->tester }}</td><td>{{ $row->total }}</td><td>{{ $row->passed }}</td><td>{{ $row->failed }}</td><td>{{ $row->not_run }}</td></tr>
                        @empty
                            <tr><td colspan="5" class="small muted">Belum ada data.</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2>Uji Otomatis</h2></div>
        <div class="card-body small">
            Total run: {{ $metrics['automation']['total'] }} · passed: {{ $metrics['automation']['passed'] }} · failed: {{ $metrics['automation']['failed'] }} · pass rate {{ $metrics['automation']['pass_rate'] }}%
        </div>
    </div>
@endsection
