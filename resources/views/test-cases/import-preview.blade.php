@extends('layouts.app')

@section('title', 'Pratinjau Import')
@section('subtitle', 'Periksa hasil import sebelum menyimpan')

@section('content')
    <div class="page-head">
        <div>
            <h2>Pratinjau Import</h2>
            <p>{{ $originalName }} · {{ $project?->name }} · mode {{ $mode === 'update' ? 'perbarui berdasarkan Test ID' : 'tambah baru' }}</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('test-cases.import') }}" class="btn btn-secondary">Unggah Ulang</a>
        </div>
    </div>

    <div class="stats-grid">
        <div class="card stat-card">
            <div class="stat-label">Baris Baru</div>
            <div class="stat-value" style="color:var(--green)">{{ $counts['new'] }}</div>
        </div>
        <div class="card stat-card">
            <div class="stat-label">Akan Diperbarui</div>
            <div class="stat-value" style="color:var(--primary)">{{ $counts['update'] }}</div>
        </div>
        <div class="card stat-card">
            <div class="stat-label">Tidak Berubah</div>
            <div class="stat-value">{{ $counts['unchanged'] }}</div>
        </div>
        <div class="card stat-card">
            <div class="stat-label">Baris Dilewati</div>
            <div class="stat-value" style="color:var(--red)">{{ $skipped }}</div>
        </div>
    </div>

    <div class="alert alert-info">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
        <div>Belum ada data yang disimpan. Periksa daftar di bawah, lalu klik <strong>Simpan Import</strong>.</div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col" style="width:110px">Status</th>
                        <th scope="col">Test ID</th>
                        <th scope="col">Modul</th>
                        <th scope="col">Fungsi / Skenario</th>
                        <th scope="col">Hasil</th>
                        <th scope="col">Tanggal</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>
                                @if ($row['status'] === 'new')
                                    <span class="badge badge-passed">Baru</span>
                                @elseif ($row['status'] === 'update')
                                    <span class="badge badge-blocked">Diperbarui</span>
                                @else
                                    <span class="badge badge-neutral">Tidak berubah</span>
                                @endif
                            </td>
                            <td class="mono nowrap">{{ $row['data']['test_id'] ?: '—' }}</td>
                            <td>{{ $row['data']['module'] ?: '—' }}</td>
                            <td>
                                <div class="cell-title">{{ $row['data']['function_name'] ?: '—' }}</div>
                                <div class="cell-sub">{{ \Illuminate\Support\Str::limit((string) $row['data']['script_test'], 90) }}</div>
                            </td>
                            <td>{{ $row['data']['result'] ?: '—' }}</td>
                            <td class="cell-muted nowrap">
                                {{ $row['data']['test_date'] ? \Illuminate\Support\Carbon::parse($row['data']['test_date'])->format('d/m/Y') : '—' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <form method="POST" action="{{ route('test-cases.import.confirm') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <input type="hidden" name="test_project_id" value="{{ $project?->id }}">
        <input type="hidden" name="test_date" value="{{ $defaultDate }}">
        <input type="hidden" name="mode" value="{{ $mode }}">

        <div class="form-actions" style="border-top:0;padding-top:0">
            <a href="{{ route('test-cases.import') }}" class="btn btn-secondary">Batal</a>
            <button type="submit" class="btn btn-primary">Simpan Import ({{ $counts['new'] + $counts['update'] }} baris)</button>
        </div>
    </form>
@endsection
