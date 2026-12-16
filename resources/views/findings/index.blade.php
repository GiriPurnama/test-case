@extends('layouts.app')

@section('title', 'Temuan UAT')
@section('subtitle', 'Catat dan pantau temuan hasil pengujian')

@section('content')
    <div class="page-head">
        <div>
            <h2>Temuan UAT</h2>
            <p>{{ number_format($stats['total'], 0, ',', '.') }} temuan · {{ number_format($stats['open'], 0, ',', '.') }} masih terbuka · {{ number_format($stats['overdue'], 0, ',', '.') }} melewati target.</p>
            @if (auth()->user()->isDeveloper())
                <div class="hint">Daftar diurutkan berdasarkan prioritas (Bloker → Low), estimasi waktu pengerjaan, lalu deadline.</div>
            @endif
        </div>
        <div class="page-actions">
            <a href="{{ route('findings.board', request()->except('page')) }}" class="btn btn-secondary">Papan Kanban</a>
            <a href="{{ route('findings.analytics') }}" class="btn btn-secondary">Analitik</a>
            <a href="{{ route('findings.deleted') }}" class="btn btn-secondary">Recycle Bin</a>
            @if (! auth()->user()->isDeveloper())
                <a href="{{ route('findings.import') }}" class="btn btn-secondary">Import</a>
            @endif
            <a href="{{ route('findings.export.pdf', request()->except('page')) }}" class="btn btn-secondary">Export PDF</a>
            <a href="{{ route('findings.export.excel', request()->except('page')) }}" class="btn btn-secondary">Export Excel</a>
            <a href="{{ route('findings.create') }}" class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>
                Catat Temuan
            </a>
        </div>
    </div>

    <div class="card filter-card">
        <div class="card-body">
            <form method="GET" action="{{ route('findings.index') }}">
                <div class="filter-grid">
                    <div class="field col-3">
                        <label for="status">Status</label>
                        <select id="status" name="status" class="select">
                            <option value="">Semua status</option>
                            @foreach (\App\Models\UatFinding::STATUSES as $value => $label)
                                <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label for="severity">Severity</label>
                        <select id="severity" name="severity" class="select">
                            <option value="">Semua severity</option>
                            @foreach (\App\Models\UatFinding::SEVERITIES as $value => $label)
                                <option value="{{ $value }}" @selected($filters['severity'] === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label for="priority">Prioritas</label>
                        <select id="priority" name="priority" class="select">
                            <option value="">Semua prioritas</option>
                            @foreach (\App\Models\UatFinding::PRIORITIES as $value => $label)
                                <option value="{{ $value }}" @selected($filters['priority'] === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label for="assignee_id">PIC</label>
                        <select id="assignee_id" name="assignee_id" class="select">
                            <option value="">Semua PIC</option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}" @selected((int) $filters['assignee_id'] === $user->id)>{{ $user->name }}</option>
                            @endforeach
                        </select>
                    </div>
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
                        <label for="overdue">Keterlambatan</label>
                        <label class="checkbox-inline">
                            <input id="overdue" type="checkbox" name="overdue" value="1" @checked($filters['overdue'])>
                            Hanya yang lewat tenggat
                        </label>
                    </div>
                    <div class="field col-2">
                        <label for="from">Dibuat Dari</label>
                        <input id="from" type="date" name="from" value="{{ $filters['from'] }}" class="input">
                    </div>
                    <div class="field col-2">
                        <label for="to">Sampai</label>
                        <input id="to" type="date" name="to" value="{{ $filters['to'] }}" class="input">
                    </div>
                    <div class="field col-4">
                        <label for="q">Pencarian</label>
                        <input id="q" type="search" name="q" value="{{ $filters['q'] }}" class="input" placeholder="Judul atau deskripsi temuan…">
                    </div>
                    <div class="field col-3">
                        <label>&nbsp;</label>
                        <div class="flex">
                            <button type="submit" class="btn btn-primary" style="flex:1">Terapkan</button>
                            <a href="{{ route('findings.index') }}" class="btn btn-secondary">Reset</a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <form method="POST" action="{{ route('findings.bulk-update') }}" id="findingBulkForm">
            @csrf

            <div class="card-body" style="border-bottom:1px solid #e2e8f0">
                <div class="filter-grid">
                    <div class="field col-3">
                        <label for="bulk_status">Ubah Status</label>
                        <select id="bulk_status" name="status" class="select">
                            <option value="">Tidak diubah</option>
                            @foreach (\App\Models\UatFinding::STATUSES as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label for="bulk_severity">Ubah Severity</label>
                        <select id="bulk_severity" name="severity" class="select">
                            <option value="">Tidak diubah</option>
                            @foreach (\App\Models\UatFinding::SEVERITIES as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label for="bulk_assignee">Ubah PIC</label>
                        <select id="bulk_assignee" name="assignee_id" class="select">
                            <option value="">Tidak diubah</option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}">{{ $user->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label>&nbsp;</label>
                        <div class="flex">
                            <button type="submit" class="btn btn-primary" style="flex:1">Terapkan ke Terpilih</button>
                            @if (! auth()->user()->isDeveloper())
                            <button type="submit" class="btn btn-danger" formaction="{{ route('findings.bulk-delete') }}" data-confirm="Hapus semua temuan yang dipilih?">Hapus</button>
                            @endif
                        </div>
                        @error('bulk')<div class="error-text">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="small muted">Centang temuan pada tabel untuk menjalankan aksi massal.</div>
            </div>

            <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col" style="width:36px"><input type="checkbox" id="findingCheckAll" aria-label="Pilih semua"></th>
                        <th scope="col" style="width:52px">No</th>
                        <th scope="col">Temuan</th>
                        <th scope="col">Test Case</th>
                        <th scope="col">Prioritas</th>
                        <th scope="col">Severity</th>
                        <th scope="col">Status</th>
                        <th scope="col">PIC</th>
                        <th scope="col">Target</th>
                        <th scope="col" style="width:120px"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($findings as $finding)
                        <tr>
                            <td><input type="checkbox" class="finding-checkbox" name="ids[]" value="{{ $finding->id }}" aria-label="Pilih {{ $finding->title }}"></td>
                            <td class="cell-muted">{{ $loop->iteration + ($findings->firstItem() - 1) }}</td>
                            <td>
                                <div class="cell-title">{{ $finding->title }}</div>
                                <div class="cell-sub">Dibuat {{ $finding->created_at?->format('d/m/Y') }} · umur {{ $finding->ageInDays() }} hari</div>
                            </td>
                            <td>
                                @if ($finding->testCase)
                                    <a href="{{ route('test-cases.show', $finding->testCase) }}" class="mono nowrap">{{ $finding->testCase->test_id ?: 'TC-'.$finding->testCase->id }}</a>
                                    <div class="cell-sub">{{ $finding->testCase->module }}</div>
                                @else
                                    <span class="cell-muted">—</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ $finding->priority === 'blocker' ? 'badge-failed' : ($finding->priority === 'high' ? 'badge-blocked' : 'badge-neutral') }}">{{ $finding->priorityLabel() }}</span>
                                @if ($finding->estimated_mandays)
                                    <div class="cell-sub">{{ number_format($finding->estimated_mandays, 1, ',', '.') }} md</div>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ $finding->severity === 'kritis' ? 'badge-failed' : ($finding->severity === 'tinggi' ? 'badge-blocked' : 'badge-neutral') }}">{{ $finding->severityLabel() }}</span>
                            </td>
                            <td>
                                <span class="badge {{ $finding->status === 'ditutup' || $finding->status === 'selesai' ? 'badge-passed' : ($finding->status === 'siap_uji' ? 'badge-type' : 'badge-neutral') }}">{{ $finding->statusLabel() }}</span>
                            </td>
                            <td class="cell-muted">{{ $finding->assignee?->name ?? '—' }}</td>
                            <td class="cell-muted nowrap">
                                {{ $finding->due_date?->format('d/m/Y') ?? '—' }}
                                @if ($finding->isOpen() && $finding->due_date?->isPast())
                                    <span class="badge badge-failed">Terlambat</span>
                                @endif
                            </td>
                            <td>
                                <div class="actions">
                                    <a href="{{ route('findings.show', $finding) }}" class="icon-btn" title="Detail">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                    </a>
                                    @can('update', $finding)
                                    <a href="{{ route('findings.edit', $finding) }}" class="icon-btn" title="Edit">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                                    </a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10">
                                <div class="empty">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/></svg>
                                    <h3>Belum ada temuan</h3>
                                    <p>Catat temuan hasil pengujian agar mudah dilacak sampai selesai.</p>
                                    <a href="{{ route('findings.create') }}" class="btn btn-primary">Catat Temuan</a>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        </form>

        {{ $findings->links('partials.pagination') }}
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var checkAll = document.getElementById('findingCheckAll');
            var boxes = Array.prototype.slice.call(document.querySelectorAll('.finding-checkbox'));

            if (! checkAll) {
                return;
            }

            checkAll.addEventListener('change', function () {
                boxes.forEach(function (box) { box.checked = checkAll.checked; });
            });

            boxes.forEach(function (box) {
                box.addEventListener('change', function () {
                    checkAll.checked = boxes.length > 0 && boxes.every(function (item) { return item.checked; });
                });
            });
        });
    </script>
@endpush
