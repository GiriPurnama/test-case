@extends('layouts.app')

@section('title', 'Persetujuan Modul')
@section('subtitle', 'Status persetujuan tiap modul hasil UAT')

@section('content')
    <div class="page-head">
        <div>
            <h2>Persetujuan Modul</h2>
            <p>Catat siapa yang telah menyetujui hasil pengujian tiap modul.</p>
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Daftar Persetujuan</h2>
                    <p>{{ number_format($approvals->total(), 0, ',', '.') }} modul tercatat.</p>
                </div>
            </div>
            <div class="card-body">
                <div class="table-wrap">
                    <table class="data">
                        <thead>
                            <tr>
                                <th scope="col">Modul</th>
                                <th scope="col">Proyek</th>
                                <th scope="col">Penyetuju</th>
                                <th scope="col">Status</th>
                                <th scope="col" style="width:90px"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($approvals as $approval)
                                <tr>
                                    <td class="cell-title">{{ $approval->module }}</td>
                                    <td class="cell-muted">{{ $approval->project?->name ?? '—' }}</td>
                                    <td class="cell-muted">
                                        {{ $approval->approver_name ?: '—' }}
                                        @if ($approval->approver_position)
                                            <div class="cell-sub">{{ $approval->approver_position }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge {{ $approval->status === 'disetujui' ? 'badge-passed' : ($approval->status === 'ditolak' ? 'badge-failed' : 'badge-neutral') }}">{{ $approval->statusLabel() }}</span>
                                        @if ($approval->approved_at)
                                            <div class="cell-sub">{{ $approval->approved_at->format('d/m/Y') }}@if ($approval->approver) · {{ $approval->approver->name }}@endif</div>
                                        @endif
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('approvals.destroy', $approval) }}" data-confirm="Hapus persetujuan modul ini?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="icon-btn danger" title="Hapus">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5">
                                        <div class="empty">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/></svg>
                                            <h3>Belum ada persetujuan</h3>
                                            <p>Tambahkan status persetujuan modul di panel sebelah.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{ $approvals->links('partials.pagination') }}
            </div>
        </div>

        <div class="stack">
            <div class="card">
                <div class="card-header">
                    <h2>Simpan Persetujuan</h2>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('approvals.store') }}">
                        @csrf

                        <div class="field">
                            <label for="module">Modul <span class="required">*</span></label>
                            <input id="module" list="module-list" type="text" name="module" value="{{ old('module') }}" class="input @error('module') is-invalid @enderror" required maxlength="150">
                            <datalist id="module-list">
                                @foreach ($modules as $module)
                                    <option value="{{ $module }}"></option>
                                @endforeach
                            </datalist>
                            @error('module')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field mt-3">
                            <label for="test_project_id">Dokumen / Proyek UAT</label>
                            <select id="test_project_id" name="test_project_id" class="select">
                                <option value="">Semua proyek</option>
                                @foreach ($projects as $project)
                                    <option value="{{ $project->id }}" @selected((int) old('test_project_id', $projectId) === $project->id)>{{ $project->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="field mt-3">
                            <label for="status">Status <span class="required">*</span></label>
                            <select id="status" name="status" class="select @error('status') is-invalid @enderror" required>
                                @foreach (\App\Models\ModuleApproval::STATUSES as $value => $label)
                                    <option value="{{ $value }}" @selected(old('status') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('status')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field mt-3">
                            <label for="approver_name">Nama Penyetuju</label>
                            <input id="approver_name" type="text" name="approver_name" value="{{ old('approver_name') }}" class="input" maxlength="150">
                        </div>

                        <div class="field mt-3">
                            <label for="approver_position">Jabatan</label>
                            <input id="approver_position" type="text" name="approver_position" value="{{ old('approver_position') }}" class="input" maxlength="150">
                        </div>

                        <div class="field mt-3">
                            <label for="note">Catatan</label>
                            <textarea id="note" name="note" rows="3" class="textarea">{{ old('note') }}</textarea>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Simpan Persetujuan</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
