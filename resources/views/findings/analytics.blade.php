@extends('layouts.app')

@section('title', 'Analitik Temuan UAT')
@section('subtitle', 'Defect density, reopen rate, dan waktu penyelesaian')

@section('content')
    <div class="page-head">
        <div>
            <h2>Analitik Temuan</h2>
            <p>Ukur kualitas pengujian berdasarkan temuan, modul, dan proyek.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('findings.index') }}" class="btn btn-secondary">Kembali ke Temuan</a>
        </div>
    </div>

    <div class="card filter-card">
        <div class="card-body">
            <form method="GET" action="{{ route('findings.analytics') }}">
                <div class="filter-grid">
                    <div class="field col-3">
                        <label for="project_id">Proyek</label>
                        <select id="project_id" name="project_id" class="select">
                            <option value="">Semua proyek</option>
                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}" @selected((int) $filters['project_id'] === $project->id)>{{ $project->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label for="module">Modul</label>
                        <select id="module" name="module" class="select">
                            <option value="">Semua modul</option>
                            @foreach ($modules as $module)
                                <option value="{{ $module }}" @selected($filters['module'] === $module)>{{ $module }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-2">
                        <label for="from">Dari</label>
                        <input id="from" type="date" name="from" value="{{ $filters['from'] }}" class="input">
                    </div>
                    <div class="field col-2">
                        <label for="to">Sampai</label>
                        <input id="to" type="date" name="to" value="{{ $filters['to'] }}" class="input">
                    </div>
                    <div class="field col-2">
                        <label>&nbsp;</label>
                        <div class="flex">
                            <button type="submit" class="btn btn-primary" style="flex:1">Terapkan</button>
                            <a href="{{ route('findings.analytics') }}" class="btn btn-secondary">Reset</a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="stats-grid">
        <div class="stat-card"><div class="stat-label">Total Temuan</div><div class="stat-value">{{ $stats['total'] }}</div></div>
        <div class="stat-card amber"><div class="stat-label">Terbuka</div><div class="stat-value">{{ $stats['open'] }}</div></div>
        <div class="stat-card red"><div class="stat-label">Melewati Target</div><div class="stat-value">{{ $stats['overdue'] }}</div></div>
        <div class="stat-card teal"><div class="stat-label">Rata-rata Penyelesaian</div><div class="stat-value">{{ number_format((float) $stats['avgResolution'], 1, ',', '.') }}<small> hari</small></div></div>
        <div class="stat-card slate"><div class="stat-label">Reopen Rate</div><div class="stat-value">{{ $stats['reopenRate'] }}<small>%</small></div><div class="stat-hint">{{ $stats['reopened'] }} temuan dibuka kembali</div></div>
        <div class="stat-card teal"><div class="stat-label">Retest Pass (Pertama)</div><div class="stat-value">{{ $stats['retestPassRate'] }}<small>%</small></div><div class="stat-hint">Temuan tuntas tanpa reopen</div></div>
        <div class="stat-card slate"><div class="stat-label">Defect Density</div><div class="stat-value">{{ number_format((float) $stats['defectDensity'], 2, ',', '.') }}<small> / TC</small></div><div class="stat-hint">Temuan per test case tereksekusi</div></div>
    </div>

    <div class="grid-2 mt-3">
        <div class="card">
            <div class="card-header"><h2>Beban per Developer</h2></div>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th scope="col">Developer</th><th scope="col">Total</th><th scope="col">Selesai</th><th scope="col">Terbuka</th></tr></thead>
                    <tbody>
                        @forelse ($developerStats as $row)
                            <tr>
                                <td class="cell-title">{{ $row->developer?->name ?? 'Tanpa PIC' }}</td>
                                <td class="cell-muted">{{ $row->total }}</td>
                                <td class="cell-muted">{{ $row->closed_count }}</td>
                                <td class="cell-muted">{{ $row->open_count }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="cell-muted">Belum ada data developer.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2>Temuan per Ronde UAT</h2></div>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th scope="col">Ronde</th><th scope="col">Total</th><th scope="col">Terbuka</th></tr></thead>
                    <tbody>
                        @forelse ($cycleStats as $row)
                            <tr>
                                <td class="cell-title">{{ $row->cycle?->name ?? 'Tanpa ronde' }}</td>
                                <td class="cell-muted">{{ $row->total }}</td>
                                <td class="cell-muted">{{ $row->open_count }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="cell-muted">Belum ada data ronde.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="grid-2 mt-3">
        <div class="card">
            <div class="card-header"><h2>Defect Density per Modul</h2></div>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th scope="col">Modul</th><th scope="col">Test Case</th><th scope="col">Temuan</th><th scope="col">Terbuka</th><th scope="col">Density</th></tr></thead>
                    <tbody>
                        @forelse ($moduleStats as $row)
                            <tr>
                                <td class="cell-title">{{ $row->module ?: 'Tanpa Modul' }}</td>
                                <td class="cell-muted">{{ $row->case_count }}</td>
                                <td class="cell-muted">{{ $row->total }}</td>
                                <td class="cell-muted">{{ $row->open_count }}</td>
                                <td class="cell-muted">{{ number_format((float) $row->density, 2, ',', '.') }} / TC</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="cell-muted">Belum ada data.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2>Temuan per Proyek</h2></div>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th scope="col">Proyek</th><th scope="col">Total</th><th scope="col">Terbuka</th></tr></thead>
                    <tbody>
                        @forelse ($projectStats as $row)
                            <tr>
                                <td class="cell-title">{{ $row->project?->name ?? 'Tanpa proyek' }}</td>
                                <td class="cell-muted">{{ $row->total }}</td>
                                <td class="cell-muted">{{ $row->open_count }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="cell-muted">Belum ada data.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header"><h2>Tren Temuan Dibuat (8 Minggu)</h2></div>
        <div class="card-body">
            @php $maxWeekly = max(1, (int) $weekly->max('count')); @endphp
            <div class="trend-scroll">
                <div class="trend-chart">
                    @foreach ($weekly as $week)
                        <div class="trend-col" title="{{ $week['label'] }}: {{ $week['count'] }} temuan">
                            <div class="trend-total">{{ $week['count'] }}</div>
                            <div class="trend-bars">
                                <div class="trend-seg failed" style="height: {{ $week['count'] ? max(3, round($week['count'] / $maxWeekly * 150)) : 0 }}px"></div>
                            </div>
                            <div class="trend-label">{{ $week['label'] }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
@endsection
