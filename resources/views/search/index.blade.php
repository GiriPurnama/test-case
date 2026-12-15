@extends('layouts.app')

@section('title', 'Pencarian Global')
@section('subtitle', 'Cari proyek, test case, dan temuan')

@section('content')
    <div class="page-head">
        <div>
            <h2>Pencarian Global</h2>
            <p>Hasil untuk: <strong>{{ $term !== '' ? $term : '—' }}</strong></p>
        </div>
    </div>

    @if (mb_strlen($term) < 2)
        <div class="card"><div class="card-body"><div class="small muted">Masukkan minimal 2 karakter pada kolom pencarian di atas.</div></div></div>
    @else
        <div class="card">
            <div class="card-header"><h2>Proyek ({{ $projects->count() }})</h2></div>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th scope="col">Proyek</th><th scope="col">Aplikasi</th><th scope="col">Work Order</th><th scope="col"></th></tr></thead>
                    <tbody>
                        @forelse ($projects as $project)
                            <tr>
                                <td class="cell-title">{{ $project->name }}</td>
                                <td class="cell-muted">{{ $project->application_name ?? '—' }}</td>
                                <td class="cell-muted">{{ $project->work_order ?? '—' }}</td>
                                <td><a href="{{ route('projects.show', $project) }}" class="btn btn-secondary btn-sm">Buka</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="cell-muted">Tidak ada proyek yang cocok.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header"><h2>Test Case ({{ $cases->count() }})</h2></div>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th scope="col">Test ID</th><th scope="col">Modul</th><th scope="col">Fungsi</th><th scope="col">Hasil</th><th scope="col"></th></tr></thead>
                    <tbody>
                        @forelse ($cases as $case)
                            <tr>
                                <td class="cell-title">{{ $case->test_id }}</td>
                                <td class="cell-muted">{{ $case->module }}</td>
                                <td class="cell-muted">{{ $case->function_name }}</td>
                                <td class="cell-muted">{{ ucfirst($case->result) }}</td>
                                <td><a href="{{ route('test-cases.show', $case) }}" class="btn btn-secondary btn-sm">Buka</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="cell-muted">Tidak ada test case yang cocok.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header"><h2>Temuan ({{ $findings->count() }})</h2></div>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th scope="col">Temuan</th><th scope="col">Modul</th><th scope="col">Severity</th><th scope="col">Status</th><th scope="col"></th></tr></thead>
                    <tbody>
                        @forelse ($findings as $finding)
                            <tr>
                                <td class="cell-title">{{ $finding->title }}</td>
                                <td class="cell-muted">{{ $finding->testCase?->module ?? '—' }}</td>
                                <td class="cell-muted">{{ $finding->severityLabel() }}</td>
                                <td class="cell-muted">{{ $finding->statusLabel() }}</td>
                                <td><a href="{{ route('findings.show', $finding) }}" class="btn btn-secondary btn-sm">Buka</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="cell-muted">Tidak ada temuan yang cocok.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
