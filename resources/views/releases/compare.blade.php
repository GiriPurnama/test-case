@extends('layouts.app')

@section('title', 'Bandingkan Rilis')
@section('subtitle', 'Perbandingan baseline test case antar rilis')

@section('content')
    <div class="page-head">
        <div>
            <h2>Bandingkan Rilis</h2>
            <p>Pilih dua rilis yang baseline-nya sudah dibekukan untuk melihat test case baru, dihapus, dan yang hasilnya berubah.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('releases.index', array_filter(['project_id' => $projectId])) }}" class="btn btn-secondary">Kembali</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="GET" action="{{ route('releases.compare') }}" class="form-grid">
                <div class="field col-3">
                    <label for="project_id">Proyek</label>
                    <select id="project_id" name="project_id" class="select">
                        <option value="">Semua proyek</option>
                        @foreach ($projects as $project)
                            <option value="{{ $project->id }}" @selected($projectId === $project->id)>{{ $project->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field col-3">
                    <label for="from">Baseline Awal</label>
                    <select id="from" name="from" class="select">
                        <option value="">Pilih rilis…</option>
                        @foreach ($releases as $release)
                            <option value="{{ $release->id }}" @selected($fromId === $release->id)>
                                {{ $release->name }}{{ $release->version ? ' ('.$release->version.')' : '' }}{{ $release->hasBaseline() ? '' : ' — belum ada baseline' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="field col-3">
                    <label for="to">Baseline Pembanding</label>
                    <select id="to" name="to" class="select">
                        <option value="">Pilih rilis…</option>
                        @foreach ($releases as $release)
                            <option value="{{ $release->id }}" @selected($toId === $release->id)>
                                {{ $release->name }}{{ $release->version ? ' ('.$release->version.')' : '' }}{{ $release->hasBaseline() ? '' : ' — belum ada baseline' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="field col-3">
                    <label>&nbsp;</label>
                    <button type="submit" class="btn btn-primary" style="width:100%">Bandingkan</button>
                </div>
            </form>
        </div>
    </div>

    @if ($fromId && $toId && ! $diff)
        <div class="alert alert-error mt-3"><div>Rilis yang dipilih tidak ditemukan pada proyek yang terlihat.</div></div>
    @endif

    @if ($diff)
        <div class="alert alert-info mt-3">
            <div>
                Membandingkan <strong>{{ $diff['from']->name }}</strong> ({{ $diff['from']->baseline_frozen_at?->format('d/m/Y H:i') ?? 'belum dibekukan' }})
                dengan <strong>{{ $diff['to']->name }}</strong> ({{ $diff['to']->baseline_frozen_at?->format('d/m/Y H:i') ?? 'belum dibekukan' }}).
                Pastikan kedua rilis sudah dibekukan agar hasil perbandingan lengkap.
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header">
                <div>
                    <h2>Regresi ({{ ($diff['regressions'] ?? collect())->count() }})</h2>
                    <p>Test case yang sebelumnya Passed, tetapi sekarang Failed atau Blocked.</p>
                </div>
            </div>
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th scope="col">Test ID</th>
                            <th scope="col">Modul</th>
                            <th scope="col">Fungsi</th>
                            <th scope="col">Hasil Lama</th>
                            <th scope="col">Hasil Baru</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse (($diff['regressions'] ?? collect()) as $regression)
                            <tr>
                                <td class="mono">{{ $regression['new']->test_id ?: '#'.$regression['new']->test_case_id }}</td>
                                <td>{{ $regression['new']->module ?: '—' }}</td>
                                <td>{{ $regression['new']->function_name ?: '—' }}</td>
                                <td><span class="badge badge-passed">{{ $regression['old']->result }}</span></td>
                                <td><span class="badge badge-failed">{{ $regression['new']->result }}</span></td>
                                <td>
                                    @if (! empty($regression['finding']))
                                        <a href="{{ route('findings.show', $regression['finding']) }}" class="btn btn-secondary btn-sm">Lihat Temuan</a>
                                    @elseif (! auth()->user()->isDeveloper())
                                        <form method="POST" action="{{ route('releases.regression.store', $diff['to']) }}" data-confirm="Buat temuan regresi untuk test case ini?">
                                            @csrf
                                            <input type="hidden" name="test_case_id" value="{{ $regression['new']->test_case_id }}">
                                            <input type="hidden" name="from_release_id" value="{{ $diff['from']->id }}">
                                            <button type="submit" class="btn btn-primary btn-sm">Buat Temuan</button>
                                        </form>
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="cell-muted">Tidak ada regresi antar rilis yang dipilih.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header">
                <div>
                    <h2>Test Case Baru ({{ $diff['added']->count() }})</h2>
                    <p>Ada di rilis pembanding, tidak ada di baseline awal.</p>
                </div>
            </div>
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th scope="col">Test ID</th>
                            <th scope="col">Modul</th>
                            <th scope="col">Fungsi</th>
                            <th scope="col">Hasil</th>
                            <th scope="col">Versi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($diff['added'] as $row)
                            <tr>
                                <td class="mono">{{ $row->test_id ?: '#'.$row->test_case_id }}</td>
                                <td>{{ $row->module ?: '—' }}</td>
                                <td>{{ $row->function_name ?: '—' }}</td>
                                <td>{{ $row->result ?: '—' }}</td>
                                <td>v{{ $row->version }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="cell-muted">Tidak ada test case baru.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header">
                <div>
                    <h2>Test Case Dihapus ({{ $diff['removed']->count() }})</h2>
                    <p>Ada di baseline awal, tidak ada di rilis pembanding.</p>
                </div>
            </div>
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th scope="col">Test ID</th>
                            <th scope="col">Modul</th>
                            <th scope="col">Fungsi</th>
                            <th scope="col">Hasil</th>
                            <th scope="col">Versi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($diff['removed'] as $row)
                            <tr>
                                <td class="mono">{{ $row->test_id ?: '#'.$row->test_case_id }}</td>
                                <td>{{ $row->module ?: '—' }}</td>
                                <td>{{ $row->function_name ?: '—' }}</td>
                                <td>{{ $row->result ?: '—' }}</td>
                                <td>v{{ $row->version }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="cell-muted">Tidak ada test case yang dihapus.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header">
                <div>
                    <h2>Hasil Berubah ({{ $diff['changed']->count() }})</h2>
                    <p>Hasil uji, versi, atau status approval berubah antar rilis.</p>
                </div>
            </div>
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th scope="col">Test ID</th>
                            <th scope="col">Modul</th>
                            <th scope="col">Fungsi</th>
                            <th scope="col">Hasil</th>
                            <th scope="col">Versi</th>
                            <th scope="col">Approval</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($diff['changed'] as $row)
                            <tr>
                                <td class="mono">{{ $row['new']->test_id ?: '#'.$row['new']->test_case_id }}</td>
                                <td>{{ $row['new']->module ?: '—' }}</td>
                                <td>{{ $row['new']->function_name ?: '—' }}</td>
                                <td>
                                    @if ($row['old']->result !== $row['new']->result)
                                        <span class="badge badge-neutral">{{ $row['old']->result ?: '—' }}</span>
                                        →
                                        <span class="badge badge-blocked">{{ $row['new']->result ?: '—' }}</span>
                                    @else
                                        {{ $row['new']->result ?: '—' }}
                                    @endif
                                </td>
                                <td>
                                    @if ($row['old']->version !== $row['new']->version)
                                        v{{ $row['old']->version }} → v{{ $row['new']->version }}
                                    @else
                                        v{{ $row['new']->version }}
                                    @endif
                                </td>
                                <td>
                                    @if ($row['old']->approval_status !== $row['new']->approval_status)
                                        {{ \App\Models\TestCase::APPROVAL_STATUSES[$row['old']->approval_status] ?? $row['old']->approval_status }}
                                        →
                                        {{ \App\Models\TestCase::APPROVAL_STATUSES[$row['new']->approval_status] ?? $row['new']->approval_status }}
                                    @else
                                        {{ \App\Models\TestCase::APPROVAL_STATUSES[$row['new']->approval_status] ?? $row['new']->approval_status }}
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="cell-muted">Tidak ada perubahan hasil antar rilis.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @elseif ($fromId && $toId && $diff === null && $fromId === $toId)
        <div class="alert alert-info mt-3"><div>Pilih dua rilis yang berbeda.</div></div>
    @endif
@endsection
