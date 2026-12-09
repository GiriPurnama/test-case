@extends('layouts.app')

@section('title', 'Temuan UAT')
@section('subtitle', 'Catat dan pantau temuan hasil pengujian')

@section('content')
    <div class="page-head">
        <div>
            <h2>Temuan UAT</h2>
            <p>{{ number_format($stats['total'], 0, ',', '.') }} temuan · {{ number_format($stats['open'], 0, ',', '.') }} masih terbuka · {{ number_format($stats['overdue'], 0, ',', '.') }} melewati target.</p>
        </div>
        <div class="page-actions">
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
                        <label for="assignee_id">PIC</label>
                        <select id="assignee_id" name="assignee_id" class="select">
                            <option value="">Semua PIC</option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}" @selected((int) $filters['assignee_id'] === $user->id)>{{ $user->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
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
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th style="width:52px">No</th>
                        <th>Temuan</th>
                        <th>Test Case</th>
                        <th>Severity</th>
                        <th>Status</th>
                        <th>PIC</th>
                        <th>Target</th>
                        <th style="width:120px"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($findings as $finding)
                        <tr>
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
                                <span class="badge {{ $finding->severity === 'kritis' ? 'badge-failed' : ($finding->severity === 'tinggi' ? 'badge-blocked' : 'badge-neutral') }}">{{ $finding->severityLabel() }}</span>
                            </td>
                            <td>
                                <span class="badge {{ $finding->status === 'ditutup' || $finding->status === 'selesai' ? 'badge-passed' : 'badge-neutral' }}">{{ $finding->statusLabel() }}</span>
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
                                    <a href="{{ route('findings.edit', $finding) }}" class="icon-btn" title="Edit">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                                    </a>
                                    <form method="POST" action="{{ route('findings.destroy', $finding) }}" data-confirm="Hapus temuan ini?">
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
                            <td colspan="8">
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

        {{ $findings->links('partials.pagination') }}
    </div>
@endsection
