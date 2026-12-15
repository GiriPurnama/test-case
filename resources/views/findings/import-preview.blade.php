@extends('layouts.app')

@section('title', 'Pratinjau Import Temuan')
@section('subtitle', 'Tinjau data sebelum disimpan')

@section('content')
    <div class="page-head">
        <div>
            <h2>Pratinjau Import</h2>
            <p>{{ $rows->count() }} baris terbaca. Periksa kembali sebelum menyimpan.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('findings.import') }}" class="btn btn-secondary">Unggah Ulang</a>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col" style="width:44px">#</th>
                        <th scope="col">Judul</th>
                        <th scope="col">Severity</th>
                        <th scope="col">Prioritas</th>
                        <th scope="col">Status</th>
                        <th scope="col">Test Case</th>
                        <th scope="col">Proyek</th>
                        <th scope="col">PIC Email</th>
                        <th scope="col">Target</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        @php
                            $severity = array_key_exists($row['severity'], \App\Models\UatFinding::SEVERITIES) ? $row['severity'] : 'sedang';
                            $priority = array_key_exists($row['priority'], \App\Models\UatFinding::PRIORITIES) ? $row['priority'] : 'medium';
                            $status = array_key_exists($row['status'], \App\Models\UatFinding::STATUSES) ? $row['status'] : 'terbuka';
                        @endphp
                        <tr>
                            <td class="cell-muted">{{ $loop->iteration }}</td>
                            <td>
                                <div class="cell-title">{{ $row['title'] }}</div>
                                @if ($row['description'])
                                    <div class="cell-sub">{{ \Illuminate\Support\Str::limit($row['description'], 90) }}</div>
                                @endif
                            </td>
                            <td><span class="badge badge-neutral">{{ \App\Models\UatFinding::SEVERITIES[$severity] }}</span></td>
                            <td><span class="badge badge-neutral">{{ \App\Models\UatFinding::PRIORITIES[$priority] }}</span></td>
                            <td><span class="badge badge-neutral">{{ \App\Models\UatFinding::STATUSES[$status] }}</span></td>
                            <td class="cell-muted">{{ $row['test_id'] ?: '—' }}</td>
                            <td class="cell-muted">{{ $row['project'] ?: '—' }}</td>
                            <td class="cell-muted">{{ $row['assignee_email'] ?: '—' }}</td>
                            <td class="cell-muted">{{ $row['due_date'] ?: 'SLA otomatis' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="card-body">
            <form method="POST" action="{{ route('findings.import.confirm') }}">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <div class="form-actions">
                    <a href="{{ route('findings.import') }}" class="btn btn-secondary">Batal</a>
                    <button type="submit" class="btn btn-primary">Simpan {{ $rows->count() }} Temuan</button>
                </div>
            </form>
        </div>
    </div>
@endsection
