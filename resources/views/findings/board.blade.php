@extends('layouts.app')

@section('title', 'Papan Temuan UAT')
@section('subtitle', 'Seret kartu untuk mengubah status temuan')

@section('content')
    <div class="page-head">
        <div>
            <h2>Papan Temuan</h2>
            <p>{{ $findings->count() }} temuan pada filter ini. Seret kartu antar kolom untuk memperbarui status.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('findings.index') }}" class="btn btn-secondary">Tampilan Tabel</a>
            <a href="{{ route('findings.create') }}" class="btn btn-primary">Catat Temuan</a>
        </div>
    </div>

    <div class="card filter-card">
        <div class="card-body">
            <form method="GET" action="{{ route('findings.board') }}">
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
                        <label>&nbsp;</label>
                        <div class="flex">
                            <button type="submit" class="btn btn-primary" style="flex:1">Terapkan</button>
                            <a href="{{ route('findings.board') }}" class="btn btn-secondary">Reset</a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card filter-card">
        <div class="card-body">
            <div class="flex-between" style="gap:12px;flex-wrap:wrap">
                <div class="flex" style="gap:8px;flex-wrap:wrap">
                    @forelse ($savedViews as $saved)
                        <span class="badge badge-neutral" style="display:inline-flex;gap:6px;align-items:center">
                            <a href="{{ route('findings.board', $saved->filters) }}">{{ $saved->name }}</a>
                            <form method="POST" action="{{ route('saved-finding-views.destroy', $saved) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" style="background:none;border:0;color:#b91c1c;cursor:pointer" title="Hapus view">×</button>
                            </form>
                        </span>
                    @empty
                        <span class="small muted">Belum ada view tersimpan.</span>
                    @endforelse
                </div>

                <details>
                    <summary class="btn btn-secondary btn-sm" style="display:inline-block;cursor:pointer">Simpan View</summary>
                    <form method="POST" action="{{ route('saved-finding-views.store') }}" class="flex mt-2" style="gap:8px;flex-wrap:wrap">
                        @csrf
                        <input type="hidden" name="project_id" value="{{ $filters['project_id'] }}">
                        <input type="hidden" name="module" value="{{ $filters['module'] }}">
                        <input type="hidden" name="assignee_id" value="{{ $filters['assignee_id'] }}">
                        <input type="text" name="name" class="input" placeholder="Nama view…" maxlength="100" required style="min-width:180px">
                        <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                    </form>
                </details>
            </div>
        </div>
    </div>

    <div class="kanban">
        @foreach (\App\Models\UatFinding::STATUSES as $value => $label)
            <div class="kanban-column" data-status="{{ $value }}">
                <div class="kanban-head">
                    <strong>{{ $label }}</strong>
                    <span class="badge badge-neutral">{{ $findings->where('status', $value)->count() }}</span>
                </div>

                <div class="kanban-body">
                    @foreach ($findings->where('status', $value) as $finding)
                        <div class="kanban-card" draggable="true" data-id="{{ $finding->id }}" data-url="{{ route('findings.status', $finding) }}" data-allowed="{{ implode(',', $allowedStatuses[$finding->id] ?? []) }}">
                            <div class="flex-between" style="gap:8px">
                                <a href="{{ route('findings.show', $finding) }}" class="cell-title" style="text-decoration:none">{{ $finding->title }}</a>
                                <span class="badge {{ $finding->priority === 'blocker' ? 'badge-failed' : ($finding->priority === 'high' ? 'badge-blocked' : 'badge-neutral') }}">{{ $finding->priorityLabel() }}</span>
                            </div>
                            <div class="cell-sub">{{ $finding->testCase?->test_id }} · {{ $finding->testCase?->module ?: 'Tanpa Modul' }}</div>
                            <div class="kanban-meta">
                                <span>{{ $finding->assignee?->name ?? 'Tanpa PIC' }}</span>
                                @if ($finding->estimated_mandays)
                                    <span>{{ number_format($finding->estimated_mandays, 1, ',', '.') }} md</span>
                                @endif
                                @if ($finding->due_date)
                                    <span class="{{ $finding->isOpen() && $finding->due_date->isPast() ? 'text-danger' : '' }}">{{ $finding->due_date->format('d/m/Y') }}</span>
                                @endif
                            </div>
                        </div>
                    @endforeach

                    @if ($findings->where('status', $value)->isEmpty())
                        <div class="kanban-empty">Tidak ada temuan.</div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endsection

@push('styles')
    <style>
        .kanban { display: grid; grid-template-columns: repeat(5, minmax(220px, 1fr)); gap: 14px; align-items: start; overflow-x: auto; }
        .kanban-column { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; min-height: 200px; }
        .kanban-head { display: flex; justify-content: space-between; align-items: center; padding: 12px 14px; border-bottom: 1px solid #e2e8f0; }
        .kanban-body { padding: 10px; display: flex; flex-direction: column; gap: 10px; min-height: 160px; }
        .kanban-body.drag-over { background: #eef4fb; outline: 2px dashed #1e3a5f; outline-offset: -6px; border-radius: 8px; }
        .kanban-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 12px; cursor: grab; }
        .kanban-card.dragging { opacity: .45; }
        .kanban-meta { display: flex; justify-content: space-between; margin-top: 8px; font-size: 11px; color: #64748b; }
        .kanban-empty { font-size: 12px; color: #94a3b8; text-align: center; padding: 16px 0; }
        .text-danger { color: #b91c1c; }
        @media (max-width: 900px) { .kanban { grid-template-columns: repeat(2, minmax(220px, 1fr)); } }
    </style>
@endpush

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var dragged = null;
            var isDragging = false;
            var signature = null;

            document.querySelectorAll('.kanban-card').forEach(function (card) {
                card.addEventListener('dragstart', function () {
                    dragged = card;
                    isDragging = true;
                    card.classList.add('dragging');
                });

                card.addEventListener('dragend', function () {
                    card.classList.remove('dragging');
                    dragged = null;
                    isDragging = false;
                });
            });

            document.querySelectorAll('.kanban-column').forEach(function (column) {
                var body = column.querySelector('.kanban-body');

                body.addEventListener('dragover', function (event) {
                    event.preventDefault();
                    body.classList.add('drag-over');
                });

                body.addEventListener('dragleave', function () {
                    body.classList.remove('drag-over');
                });

                body.addEventListener('drop', function (event) {
                    event.preventDefault();
                    body.classList.remove('drag-over');

                    if (! dragged) {
                        return;
                    }

                    var status = column.getAttribute('data-status');
                    var url = dragged.getAttribute('data-url');
                    var allowed = (dragged.getAttribute('data-allowed') || '').split(',').filter(Boolean);

                    if (allowed.length && allowed.indexOf(status) === -1) {
                        alert('Status tidak dapat diubah ke kolom ini.');
                        return;
                    }

                    fetch(url, {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                        },
                        body: JSON.stringify({ status: status })
                    }).then(function (response) {
                        if (response.ok) {
                            window.location.reload();
                        } else {
                            alert('Status gagal diperbarui.');
                        }
                    }).catch(function () {
                        alert('Status gagal diperbarui.');
                    });
                });
            });

            function checkState() {
                if (document.hidden || isDragging) {
                    return;
                }

                fetch('{{ route('findings.board.state', request()->query()) }}', {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                }).then(function (response) {
                    return response.json();
                }).then(function (data) {
                    var next = JSON.stringify(data);

                    if (signature === null) {
                        signature = next;
                        return;
                    }

                    if (next !== signature) {
                        window.location.reload();
                    }
                }).catch(function () {});
            }

            if (window.Echo) {
                window.Echo.channel('findings').listen('.finding.activity', function () {
                    window.location.reload();
                });
            }

            checkState();
            window.setInterval(checkState, 15000);
        });
    </script>
@endpush
