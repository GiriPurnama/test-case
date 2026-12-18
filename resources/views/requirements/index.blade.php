@extends('layouts.app')

@section('title', 'Requirement & Coverage')
@section('subtitle', 'Matriks keterlacakan requirement terhadap test case')

@section('content')
    <div class="page-head">
        <div>
            <h2>Requirement &amp; Coverage</h2>
            <p>{{ number_format($coverage['total'], 0, ',', '.') }} requirement · {{ number_format($coverage['covered'], 0, ',', '.') }} sudah punya test case · {{ number_format($coverage['uncovered'], 0, ',', '.') }} belum teruji.</p>
        </div>
        <div class="flex" style="gap:8px;flex-wrap:wrap">
            <a href="{{ route('requirements.rtm') }}" class="btn btn-secondary btn-sm">Traceability Matrix</a>
            <a href="{{ route('requirements.gaps') }}" class="btn btn-secondary btn-sm">Celah Cakupan</a>
            <a href="{{ route('requirements.coverage.export') }}" class="btn btn-secondary btn-sm">Export Coverage</a>
            <a href="{{ route('requirements.import') }}" class="btn btn-primary btn-sm">Import Requirement</a>
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Matriks Coverage</h2>
                    <p>Persentase requirement yang sudah memiliki test case.</p>
                </div>
                <span class="badge {{ $coverage['percent'] >= 80 ? 'badge-passed' : 'badge-blocked' }}">{{ number_format($coverage['percent'], 1) }}%</span>
            </div>
            <div class="card-body">
                <div class="meta-grid">
                    <div class="meta-item">
                        <div class="label">Total Requirement</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ number_format($coverage['total'], 0, ',', '.') }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Sudah Tercover</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ number_format($coverage['covered'], 0, ',', '.') }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Belum Teruji</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ number_format($coverage['uncovered'], 0, ',', '.') }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Persentase</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ number_format($coverage['percent'], 1) }}%</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2>Tambah Requirement</h2>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('requirements.store') }}">
                    @csrf

                    <div class="field">
                        <label for="code">Kode Requirement <span class="required">*</span></label>
                        <input id="code" type="text" name="code" value="{{ old('code') }}" class="input @error('code') is-invalid @enderror" required maxlength="50" placeholder="Contoh: BRD-LOGIN-001">
                        @error('code')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field mt-3">
                        <label for="title">Judul <span class="required">*</span></label>
                        <input id="title" type="text" name="title" value="{{ old('title') }}" class="input @error('title') is-invalid @enderror" required maxlength="200">
                        @error('title')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field mt-3">
                        <label for="test_project_id">Dokumen / Proyek UAT</label>
                        <select id="test_project_id" name="test_project_id" class="select">
                            <option value="">Semua proyek</option>
                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}" @selected((int) old('test_project_id') === $project->id)>{{ $project->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="field mt-3">
                        <label for="source">Sumber</label>
                        <input id="source" type="text" name="source" value="{{ old('source') }}" class="input" maxlength="100" placeholder="Contoh: BRD / UAT / Regulatory">
                    </div>

                    <div class="field mt-3">
                        <label for="parent_id">Requirement Induk</label>
                        <select id="parent_id" name="parent_id" class="select">
                            <option value="">Tanpa induk</option>
                            @foreach ($parents as $parent)
                                <option value="{{ $parent->id }}" @selected((int) old('parent_id') === $parent->id)>{{ $parent->code }} · {{ $parent->title }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="field mt-3">
                        <label for="description">Deskripsi</label>
                        <textarea id="description" name="description" rows="3" class="textarea">{{ old('description') }}</textarea>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Tambah Requirement</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Daftar Requirement</h2>
                <p>Setiap requirement wajib memiliki minimal satu test case.</p>
            </div>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('requirements.index') }}" class="filter-grid mb-3">
                <div class="field col-6">
                    <label for="project_id">Proyek</label>
                    <select id="project_id" name="project_id" class="select">
                        <option value="">Semua proyek</option>
                        @foreach ($projects as $project)
                            <option value="{{ $project->id }}" @selected($projectId === $project->id)>{{ $project->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field col-4">
                    <label for="q">Pencarian</label>
                    <input id="q" type="search" name="q" value="{{ $q }}" class="input" placeholder="Kode atau judul requirement">
                </div>
                <div class="field col-2">
                    <label>&nbsp;</label>
                    <button type="submit" class="btn btn-primary" style="width:100%">Terapkan</button>
                </div>
            </form>

            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th scope="col" style="width:140px">Kode</th>
                            <th scope="col">Judul</th>
                            <th scope="col">Proyek</th>
                            <th scope="col" style="width:110px">Test Case</th>
                            <th scope="col" style="width:120px">Status</th>
                            <th scope="col" style="width:90px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($requirements as $requirement)
                            <tr>
                                <td class="mono nowrap">
                                    {{ $requirement->code }}
                                    <div class="cell-sub">v{{ (int) $requirement->version }}</div>
                                    @if ($requirement->parent)
                                        <div class="cell-sub">Induk: {{ $requirement->parent->code }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="cell-title">{{ $requirement->title }}</div>
                                    @if ($requirement->description)
                                        <div class="cell-sub">{{ \Illuminate\Support\Str::limit($requirement->description, 120) }}</div>
                                    @endif
                                </td>
                                <td class="cell-muted">{{ $requirement->project?->name ?? '—' }}</td>
                                <td class="cell-muted">{{ $requirement->test_cases_count }}</td>
                                <td>
                                    <span class="badge {{ $requirement->test_cases_count > 0 ? 'badge-passed' : 'badge-failed' }}">
                                        {{ $requirement->test_cases_count > 0 ? 'Tercover' : 'Belum' }}
                                    </span>
                                </td>
                                <td>
                                    <div class="actions">
                                        <a href="{{ route('requirements.edit', $requirement) }}" class="icon-btn" title="Edit">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                                        </a>
                                        <form method="POST" action="{{ route('requirements.destroy', $requirement) }}" data-confirm="Hapus requirement ini?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="icon-btn danger" title="Hapus">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6">
                                    <div class="empty">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/></svg>
                                        <h3>Belum ada requirement</h3>
                                        <p>Tambahkan requirement agar matriks coverage tersusun.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $requirements->links('partials.pagination') }}
        </div>
    </div>
@endsection
