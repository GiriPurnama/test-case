@extends('layouts.app')

@section('title', 'Test Case')
@section('subtitle', 'Daftar seluruh test case dan hasil eksekusinya')

@section('content')
    <div class="page-head">
        <div>
            <h2>Daftar Test Case</h2>
            <p>{{ number_format($testCases->total(), 0, ',', '.') }} test case ditemukan sesuai filter.</p>
        </div>
        @if (! auth()->user()->isDeveloper())
        <div class="page-actions">
            <a href="{{ route('test-cases.quick-run', array_filter(['project_id' => $filters['project_id'] ?? null, 'module' => $filters['module'] ?? null, 'result' => $filters['result'] ?? null])) }}" class="btn btn-secondary">Eksekusi Cepat</a>
            <a href="{{ route('test-cases.risk', array_filter(['project_id' => $filters['project_id'] ?? null])) }}" class="btn btn-secondary">Prioritas Risiko</a>
            <a href="{{ route('test-cases.duplicates', array_filter(['project_id' => $filters['project_id'] ?? null])) }}" class="btn btn-secondary">Deteksi Duplikat</a>
            <a href="{{ route('test-cases.import') }}" class="btn btn-secondary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/></svg>
                Import
            </a>
            <a href="{{ route('export.index', array_filter(['period' => 'all'] + \Illuminate\Support\Arr::except($filters, ['from', 'to']))) }}" class="btn btn-secondary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/></svg>
                Export
            </a>
            <a href="{{ route('test-cases.create') }}" class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                Test Case Baru
            </a>
        </div>
        @endif
    </div>

    <div class="card filter-card">
        <div class="card-body">
            <form method="GET" action="{{ route('test-cases.index') }}">
                <div class="filter-grid">
                    <div class="field col-2">
                        <label for="from">Dari Tanggal</label>
                        <input id="from" type="date" name="from" value="{{ $filters['from'] }}" class="input">
                    </div>
                    <div class="field col-2">
                        <label for="to">Sampai Tanggal</label>
                        <input id="to" type="date" name="to" value="{{ $filters['to'] }}" class="input">
                    </div>
                    <div class="field col-3">
                        <label for="project_id">Dokumen / Proyek UAT</label>
                        <select id="project_id" name="project_id" class="select">
                            <option value="">Semua proyek</option>
                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}" @selected((int) $filters['project_id'] === $project->id)>{{ $project->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-2">
                        <label for="type">Jenis Test</label>
                        <select id="type" name="type" class="select">
                            <option value="">Semua jenis</option>
                            @foreach (\App\Models\TestCase::TYPES as $type)
                                <option value="{{ $type }}" @selected($filters['type'] === $type)>{{ $type }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label for="result">Hasil</label>
                        <select id="result" name="result" class="select">
                            <option value="">Semua hasil</option>
                            @foreach (\App\Models\TestCase::RESULTS as $result)
                                <option value="{{ $result }}" @selected($filters['result'] === $result)>{{ $result }}</option>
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
                    <div class="field col-3">
                        <label for="tester_id">Tester</label>
                        <select id="tester_id" name="tester_id" class="select">
                            <option value="">Semua tester</option>
                            @foreach ($testers as $tester)
                                <option value="{{ $tester->id }}" @selected((int) $filters['tester_id'] === $tester->id)>{{ $tester->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label for="tag">Tag</label>
                        <select id="tag" name="tag" class="select">
                            <option value="">Semua tag</option>
                            @foreach ($tags as $tag)
                                <option value="{{ $tag->name }}" @selected($filters['tag'] === $tag->name)>{{ $tag->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label for="cycle_id">Ronde UAT</label>
                        <select id="cycle_id" name="cycle_id" class="select">
                            <option value="">Semua ronde</option>
                            @foreach ($cycles as $cycle)
                                <option value="{{ $cycle->id }}" @selected((int) $filters['cycle_id'] === $cycle->id)>{{ $cycle->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label for="finding">Temuan</label>
                        <select id="finding" name="finding" class="select">
                            <option value="">Semua test case</option>
                            <option value="ada" @selected($filters['finding'] === 'ada')>Punya temuan terbuka</option>
                            <option value="tidak" @selected($filters['finding'] === 'tidak')>Tanpa temuan terbuka</option>
                        </select>
                    </div>
                    <div class="field col-5">
                        <label for="q">Pencarian</label>
                        <input id="q" type="search" name="q" value="{{ $filters['q'] }}" class="input" placeholder="Test ID, skenario, fungsi, tester…">
                    </div>
                    <div class="field col-3">
                        <label>&nbsp;</label>
                        <div class="flex">
                            <button type="submit" class="btn btn-primary" style="flex:1">Terapkan</button>
                            <a href="{{ route('test-cases.index') }}" class="btn btn-secondary">Reset</a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card filter-card">
        <div class="card-body">
            <div class="flex-between" style="flex-wrap:wrap;gap:12px">
                <div class="flex" style="gap:8px;flex-wrap:wrap">
                    <span class="small muted">Filter tersimpan:</span>
                    @forelse ($savedFilters as $savedFilter)
                        <span class="badge badge-neutral">
                            <a href="{{ route('test-cases.index', $savedFilter->queryParams()) }}" style="color:inherit;text-decoration:none">{{ $savedFilter->name }}</a>
                            @if ($savedFilter->is_shared)
                                <span class="small muted" title="Dibagikan oleh {{ $savedFilter->user?->name }}">· dibagikan</span>
                            @endif
                            @if ($savedFilter->user_id === auth()->id())
                                <form method="POST" action="{{ route('saved-filters.destroy', $savedFilter) }}" style="display:inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" title="Hapus filter tersimpan" style="border:0;background:none;cursor:pointer;color:inherit">×</button>
                                </form>
                            @endif
                        </span>
                    @empty
                        <span class="small muted">Belum ada filter tersimpan.</span>
                    @endforelse
                </div>

                <form method="POST" action="{{ route('saved-filters.store') }}" class="flex saved-filter-form" style="gap:6px">
                    @csrf
                    @foreach ($filters as $key => $value)
                        @if (! in_array($key, ['from', 'to'], true) && $value !== null && $value !== '')
                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                        @endif
                    @endforeach
                    <input type="text" name="name" class="input" placeholder="Simpan filter sebagai…" maxlength="100" style="width:220px">
                    <label class="small muted" style="display:flex;align-items:center;gap:4px">
                        <input type="checkbox" name="shared" value="1"> Bagikan
                    </label>
                    <button type="submit" class="btn btn-secondary btn-sm">Simpan Filter</button>
                </form>
            </div>
        </div>
    </div>

    @if (! auth()->user()->isDeveloper())
    <form method="POST" action="{{ route('test-cases.bulk-update') }}" id="bulkForm">
        @csrf
        <input type="hidden" name="select_all" id="bulkSelectAll" value="0">
        <input type="hidden" name="filter[from]" value="{{ $filters['from'] }}">
        <input type="hidden" name="filter[to]" value="{{ $filters['to'] }}">
        <input type="hidden" name="filter[project_id]" value="{{ $filters['project_id'] }}">
        <input type="hidden" name="filter[type]" value="{{ $filters['type'] }}">
        <input type="hidden" name="filter[result]" value="{{ $filters['result'] }}">
        <input type="hidden" name="filter[module]" value="{{ $filters['module'] }}">
        <input type="hidden" name="filter[q]" value="{{ $filters['q'] }}">
        <input type="hidden" name="filter[tester_id]" value="{{ $filters['tester_id'] }}">
        <input type="hidden" name="filter[tag]" value="{{ $filters['tag'] }}">
        <input type="hidden" name="filter[cycle_id]" value="{{ $filters['cycle_id'] }}">
        <input type="hidden" name="filter[requirement_id]" value="{{ $filters['requirement_id'] }}">
        <input type="hidden" name="filter[finding]" value="{{ $filters['finding'] }}">

        <div class="card bulk-card">
            <div class="bulk-bar">
                <div class="bulk-head">
                    <div class="bulk-info">
                        <strong id="bulkCount">0</strong> test case dipilih
                        <div class="small muted" id="bulkHint">Centang test case, lalu ubah hasil/tester/tanggal sekaligus. Kotak centang di header tabel mencentang seluruh data sesuai filter (lintas halaman).</div>
                    </div>

                    <div class="bulk-actions">
                        <button type="submit" class="btn btn-primary" id="bulkSubmit" disabled>Terapkan ke Terpilih</button>
                        <button type="submit" formaction="{{ route('test-cases.bulk-assign-cycle') }}" class="btn btn-secondary" id="bulkCycle" disabled>Masukkan Ronde</button>
                        <button type="submit" formaction="{{ route('test-cases.bulk-assign-requirement') }}" class="btn btn-secondary" id="bulkRequirement" disabled>Tautkan Requirement</button>
                        <button type="submit" formaction="{{ route('test-cases.bulk-assign-tag') }}" class="btn btn-secondary" id="bulkTag" disabled>Tambah Tag</button>
                        <button type="submit" formaction="{{ route('test-cases.bulk-copy') }}" class="btn btn-secondary" id="bulkCopy" disabled>Duplikasi</button>
                        <button type="submit" formaction="{{ route('test-cases.bulk-delete') }}" class="btn btn-danger" id="bulkDelete" disabled data-confirm="Hapus semua test case yang dipilih? Tindakan ini tidak dapat dibatalkan.">Hapus Terpilih</button>
                    </div>
                </div>

                <div class="bulk-fields">
                    <div class="field">
                        <label for="bulk_result">Hasil</label>
                        <select id="bulk_result" name="result" class="select">
                            <option value="">Tidak diubah</option>
                            @foreach (\App\Models\TestCase::RESULTS as $result)
                                <option value="{{ $result }}">{{ $result }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="bulk_tester">Nama Tester</label>
                        <input id="bulk_tester" type="text" name="tester_name" class="input" placeholder="Tidak diubah">
                    </div>
                    <div class="field">
                        <label for="bulk_tester_id">Assign Tester</label>
                        <select id="bulk_tester_id" name="tester_id" class="select">
                            <option value="">Tidak diubah</option>
                            @foreach ($testers as $tester)
                                <option value="{{ $tester->id }}">{{ $tester->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="bulk_cycle_id">Ronde UAT</label>
                        <select id="bulk_cycle_id" name="cycle_id" class="select">
                            <option value="">Tidak diubah</option>
                            @foreach ($cycles as $cycle)
                                <option value="{{ $cycle->id }}">{{ $cycle->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="bulk_date">Tanggal Uji</label>
                        <input id="bulk_date" type="date" name="test_date" class="input">
                    </div>
                    <div class="field">
                        <label for="bulk_requirement_id">Requirement</label>
                        <select id="bulk_requirement_id" name="requirement_id" class="select">
                            <option value="">Tidak diubah</option>
                            @foreach ($requirements as $requirement)
                                <option value="{{ $requirement->id }}">{{ $requirement->code }} · {{ $requirement->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="bulk_tag_id">Tag</label>
                        <select id="bulk_tag_id" name="tag_id" class="select">
                            <option value="">Tidak diubah</option>
                            @foreach ($tags as $tag)
                                <option value="{{ $tag->id }}">{{ $tag->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="bulk_copy_date">Tanggal Duplikasi</label>
                        <input id="bulk_copy_date" type="date" name="copy_date" value="{{ now()->toDateString() }}" class="input">
                    </div>
                </div>
            </div>
        </div>
    </form>
    @endif

    <div class="card">
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        @if (! auth()->user()->isDeveloper())
                        <th scope="col" style="width:36px"><input type="checkbox" id="checkAll" data-total="{{ $testCases->total() }}" title="Pilih semua test case sesuai filter (lintas halaman)" aria-label="Pilih semua test case sesuai filter"></th>
                        @endif
                        <th scope="col" style="width:52px">No</th>
                        <th scope="col">Test ID</th>
                        <th scope="col">Modul / Fungsi</th>
                        <th scope="col">Jenis</th>
                        <th scope="col">Hasil</th>
                        <th scope="col">Tester</th>
                        <th scope="col">Tanggal Uji</th>
                        <th scope="col" style="width:120px"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($testCases as $case)
                        <tr>
                            @if (! auth()->user()->isDeveloper())
                            <td><input type="checkbox" class="case-checkbox" name="ids[]" value="{{ $case->id }}" form="bulkForm" aria-label="Pilih test case {{ $case->test_id }}"></td>
                            @endif
                            <td class="cell-muted">{{ $case->no ?? $loop->iteration }}</td>
                            <td class="mono nowrap">{{ $case->test_id ?: '-' }}</td>
                            <td>
                                <div class="cell-title">{{ $case->function_name ?: $case->module }}</div>
                                <div class="cell-sub">{{ $case->module }}@if ($case->feature_code) · {{ $case->feature_code }}@endif</div>
                                @if ($case->tags->isNotEmpty())
                                    <div class="cell-sub">
                                        @foreach ($case->tags as $tag)
                                            <span class="badge badge-neutral">{{ $tag->name }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td><x-type-badge :type="$case->type" /></td>
                            <td><x-result-badge :result="$case->result" /></td>
                            <td class="cell-muted">{{ $case->tester_name ?: '—' }}</td>
                            <td class="cell-muted nowrap">{{ $case->test_date?->format('d/m/Y') ?? '—' }}</td>
                            <td>
                                <div class="actions">
                                    <a href="{{ route('test-cases.show', $case) }}" class="icon-btn" title="Detail">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                    </a>
                                    @if (! auth()->user()->isDeveloper())
                                    <a href="{{ route('test-cases.copy', $case) }}" class="icon-btn" title="Copy test case">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                    </a>
                                    @endif
                                    @can('update', $case)
                                    <a href="{{ route('test-cases.edit', $case) }}" class="icon-btn" title="Edit">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                                    </a>
                                    @endcan
                                    @can('delete', $case)
                                    <form method="POST" action="{{ route('test-cases.destroy', $case) }}" data-confirm="Hapus test case {{ $case->test_id }}? Tindakan ini tidak dapat dibatalkan.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="icon-btn danger" title="Hapus">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                                        </button>
                                    </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9">
                                <div class="empty">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/></svg>
                                    <h3>Belum ada test case</h3>
                                    <p>Buat test case baru secara manual atau impor dari file Excel.</p>
                                    @if (! auth()->user()->isDeveloper())
                                    <div class="flex" style="justify-content:center">
                                        <a href="{{ route('test-cases.create') }}" class="btn btn-primary">Buat Test Case</a>
                                        <a href="{{ route('test-cases.import') }}" class="btn btn-secondary">Import Excel</a>
                                    </div>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $testCases->links('partials.pagination') }}
    </div>
@endsection
