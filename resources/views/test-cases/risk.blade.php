@extends('layouts.app')

@section('title', 'Prioritas Uji Berbasis Risiko')
@section('subtitle', 'Urutan test case berdasarkan skor risiko')

@section('content')
    <div class="page-head">
        <div>
            <h2>Prioritas Uji Berbasis Risiko</h2>
            <p>{{ $rows->count() }} test case diurutkan dari risiko tertinggi. Skor dihitung dari temuan terbuka, tingkat risiko, regresi, dan hasil uji.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('test-cases.index') }}" class="btn btn-secondary">Kembali ke Test Case</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="GET" action="{{ route('test-cases.risk') }}" class="flex" style="gap:8px;flex-wrap:wrap">
                <label for="project_id" class="small muted" style="align-self:center">Proyek</label>
                <select id="project_id" name="project_id" class="select" style="max-width:320px">
                    <option value="">Semua proyek</option>
                    @foreach ($projects as $project)
                        <option value="{{ $project->id }}" @selected((string) $projectId === (string) $project->id)>{{ $project->name }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-secondary">Filter</button>
            </form>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Daftar Prioritas ({{ $rows->count() }})</h2>
                <p>Uji test case paling atas terlebih dahulu.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">Test ID</th>
                        <th scope="col">Modul</th>
                        <th scope="col">Fungsi</th>
                        <th scope="col">Proyek</th>
                        <th scope="col">Hasil</th>
                        <th scope="col">Skor</th>
                        <th scope="col">Level</th>
                        <th scope="col">Faktor Risiko</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $i => $row)
                        @php $case = $row['case']; @endphp
                        <tr>
                            <td class="cell-muted">{{ $i + 1 }}</td>
                            <td class="mono"><a href="{{ route('test-cases.show', $case) }}">{{ $case->test_id ?: '#'.$case->id }}</a></td>
                            <td>{{ $case->module ?: '—' }}</td>
                            <td>{{ $case->function_name ?: '—' }}</td>
                            <td class="cell-muted">{{ $case->project?->name ?? '—' }}</td>
                            <td>{{ $case->result }}</td>
                            <td><strong>{{ $row['score'] }}</strong></td>
                            <td>
                                <span class="badge {{ $row['level'] === 'Kritis' ? 'badge-failed' : ($row['level'] === 'Tinggi' ? 'badge-blocked' : ($row['level'] === 'Sedang' ? 'badge-type' : 'badge-neutral')) }}">{{ $row['level'] }}</span>
                            </td>
                            <td class="cell-muted small">{{ implode('; ', $row['reasons']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="cell-muted">Belum ada test case untuk dihitung.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
