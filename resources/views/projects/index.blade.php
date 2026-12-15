@extends('layouts.app')

@section('title', 'Proyek UAT')
@section('subtitle', 'Dokumen dan environment pengujian')

@section('content')
    <div class="page-head">
        <div>
            <h2>Proyek / Dokumen UAT</h2>
            <p>{{ number_format($projects->total(), 0, ',', '.') }} proyek terdaftar.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('projects.create') }}" class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                Proyek Baru
            </a>
        </div>
    </div>

    <div class="card filter-card">
        <div class="card-body">
            <form method="GET" action="{{ route('projects.index') }}">
                <div class="filter-grid">
                    <div class="field col-8">
                        <label for="q">Pencarian</label>
                        <input id="q" type="search" name="q" value="{{ $q }}" class="input" placeholder="Nama proyek, aplikasi, atau work order…">
                    </div>
                    <div class="field col-4">
                        <label>&nbsp;</label>
                        <div class="flex">
                            <button type="submit" class="btn btn-primary" style="flex:1">Cari</button>
                            <a href="{{ route('projects.index') }}" class="btn btn-secondary">Reset</a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col">Proyek</th>
                        <th scope="col">Work Order</th>
                        <th scope="col">Ref. BRD / UAT</th>
                        <th scope="col">Environment</th>
                        <th scope="col">Test Case</th>
                        <th scope="col" style="width:130px"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($projects as $project)
                        <tr>
                            <td>
                                <div class="cell-title">{{ $project->name }}</div>
                                <div class="cell-sub">{{ $project->application_name ?: '—' }}</div>
                            </td>
                            <td class="cell-muted nowrap">{{ $project->work_order ?: '—' }}</td>
                            <td class="cell-muted">{{ $project->brd_reference ?: '—' }}</td>
                            <td class="cell-muted">{{ $project->environment ?: '—' }}</td>
                            <td>
                                <span class="badge badge-neutral">{{ $project->test_cases_count }} test case</span>
                            </td>
                            <td>
                                <div class="actions">
                                    <a href="{{ route('projects.show', $project) }}" class="btn btn-secondary btn-sm">Ringkasan</a>
                                    <a href="{{ route('projects.gantt', $project) }}" class="btn btn-secondary btn-sm">Gantt</a>
                                    <a href="{{ route('projects.edit', $project) }}" class="btn btn-secondary btn-sm">Edit</a>
                                    <form method="POST" action="{{ route('projects.destroy', $project) }}" data-confirm="Hapus proyek {{ $project->name }}?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty">
                                    <h3>Belum ada proyek</h3>
                                    <p>Buat proyek UAT untuk mengelompokkan test case dan metadata dokumen.</p>
                                    <a href="{{ route('projects.create') }}" class="btn btn-primary">Buat Proyek</a>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $projects->links('partials.pagination') }}
    </div>
@endsection
