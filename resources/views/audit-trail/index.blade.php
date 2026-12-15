@extends('layouts.app')

@section('title', 'Jejak Audit')
@section('subtitle', 'Seluruh mutasi data yang tercatat otomatis oleh observer audit')

@section('content')
    <div class="page-head">
        <div>
            <h2>Jejak Audit</h2>
            <p>Setiap pembuatan, perubahan, dan penghapusan test case, temuan, requirement, ronde UAT, fase proyek, tag, serta persetujuan modul tercatat otomatis.</p>
        </div>
    </div>

    <div class="card filter-card">
        <div class="card-body">
            <form method="GET" action="{{ route('audit-trail.index') }}">
                <div class="filter-grid">
                    <div class="field col-4">
                        <label for="type">Jenis Data</label>
                        <select id="type" name="type" class="select">
                            <option value="">Semua jenis</option>
                            @foreach ($types as $availableType)
                                <option value="{{ $availableType }}" @selected($type === $availableType)>
                                    {{ class_basename($availableType) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label for="action">Aksi</label>
                        <select id="action" name="action" class="select">
                            <option value="">Semua aksi</option>
                            @foreach ($actions as $value => $label)
                                <option value="{{ $value }}" @selected($action === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label for="user_id">Pelaku</label>
                        <select id="user_id" name="user_id" class="select">
                            <option value="">Semua pelaku</option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}" @selected($userId === $user->id)>{{ $user->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-2">
                        <label>&nbsp;</label>
                        <div class="flex">
                            <button type="submit" class="btn btn-primary" style="flex:1">Terapkan</button>
                            <a href="{{ route('audit-trail.index') }}" class="btn btn-secondary">Reset</a>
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
                        <th scope="col">Waktu</th>
                        <th scope="col">Objek</th>
                        <th scope="col">Aksi</th>
                        <th scope="col">Pelaku</th>
                        <th scope="col">Perubahan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td class="cell-muted nowrap">{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                            <td class="nowrap">
                                @if ($log->subjectUrl())
                                    <a href="{{ $log->subjectUrl() }}">{{ $log->subjectLabel() }}</a>
                                @else
                                    {{ $log->subjectLabel() }}
                                @endif
                            </td>
                            <td>
                                @php($actionClass = $log->action === \App\Models\ChangeLog::ACTION_DELETED ? 'badge-failed' : ($log->action === \App\Models\ChangeLog::ACTION_CREATED ? 'badge-passed' : 'badge-neutral'))
                                <span class="badge {{ $actionClass }}">{{ $log->actionLabel() }}</span>
                            </td>
                            <td class="nowrap">{{ $log->user?->name ?? 'Sistem' }}</td>
                            <td class="cell-muted">
                                @php($fields = $log->changedFields())
                                @if ($fields === [])
                                    <span class="small">—</span>
                                @else
                                    <ul class="audit-diff">
                                        @foreach ($fields as $field => $values)
                                            <li>
                                                <span class="mono">{{ $field }}</span>:
                                                @if (($values['old'] ?? null) !== null)
                                                    <span class="old">{{ \Illuminate\Support\Str::limit((string) $values['old'], 60) }}</span>
                                                    →
                                                @endif
                                                <span class="new">{{ \Illuminate\Support\Str::limit((string) ($values['new'] ?? '—'), 60) }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="empty">Belum ada jejak audit.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $logs->links('partials.pagination') }}
    </div>
@endsection
