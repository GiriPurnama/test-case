@extends('layouts.app')

@section('title', 'Celah Cakupan Requirement')
@section('subtitle', 'Requirement tanpa test case atau belum memiliki test case Passed')

@section('content')
    <div class="page-head">
        <div>
            <h2>Celah Cakupan</h2>
            <p>{{ $counts['total'] }} requirement butuh perhatian: {{ $counts['belum_ada'] }} belum punya test case, {{ $counts['belum_lulus'] }} belum lulus.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('requirements.index', array_filter(['project_id' => $projectId])) }}" class="btn btn-secondary">Kembali ke Requirement</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="GET" action="{{ route('requirements.gaps') }}" class="flex" style="gap:8px;flex-wrap:wrap">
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

    @if ($errors->any())
        <div class="alert alert-error mt-3"><div>{{ $errors->first() }}</div></div>
    @endif

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Requirement Belum Punya Test Case ({{ $counts['belum_ada'] }})</h2>
                <p>Belum ada test case yang ditautkan ke requirement ini.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col">Kode</th>
                        <th scope="col">Judul</th>
                        <th scope="col">Proyek</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($gaps->where('type', 'belum_ada') as $gap)
                        @php $req = $gap['requirement']; @endphp
                        <tr>
                            <td class="mono">{{ $req->code }}</td>
                            <td>{{ $req->title }}</td>
                            <td class="cell-muted">{{ $req->project?->name ?? '—' }}</td>
                            <td>
                                @if ($req->test_project_id)
                                    <form method="POST" action="{{ route('requirements.draft-test-case', $req) }}" data-confirm="Buat draft test case dari requirement {{ $req->code }}?">
                                        @csrf
                                        <button type="submit" class="btn btn-primary btn-sm">Buat Test Case Draft</button>
                                    </form>
                                @else
                                    <span class="small muted">Requirement belum terhubung ke proyek.</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="cell-muted">Tidak ada requirement yang belum punya test case.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Requirement dengan Test Case Belum Lulus ({{ $counts['belum_lulus'] }})</h2>
                <p>Sudah punya test case, tetapi belum ada yang berstatus Passed.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col">Kode</th>
                        <th scope="col">Judul</th>
                        <th scope="col">Proyek</th>
                        <th scope="col">Test Case</th>
                        <th scope="col">Hasil</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($gaps->where('type', 'belum_lulus') as $gap)
                        @php $req = $gap['requirement']; @endphp
                        <tr>
                            <td class="mono">{{ $req->code }}</td>
                            <td>{{ $req->title }}</td>
                            <td class="cell-muted">{{ $req->project?->name ?? '—' }}</td>
                            <td>
                                @foreach ($gap['cases'] as $case)
                                    <div><a href="{{ route('test-cases.show', $case) }}" class="mono">{{ $case->test_id ?: '#'.$case->id }}</a></div>
                                @endforeach
                            </td>
                            <td>
                                @foreach ($gap['cases'] as $case)
                                    <div>{{ $case->result }}</div>
                                @endforeach
                            </td>
                            <td>
                                @if ($req->test_project_id)
                                    <form method="POST" action="{{ route('requirements.draft-test-case', $req) }}" data-confirm="Tambahkan draft test case baru untuk requirement {{ $req->code }}?">
                                        @csrf
                                        <button type="submit" class="btn btn-secondary btn-sm">Tambah Test Case Draft</button>
                                    </form>
                                @else
                                    <span class="small muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="cell-muted">Semua requirement yang punya test case sudah memiliki hasil Passed.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
