@extends('layouts.app')

@section('title', 'Export Hasil Test Case')
@section('subtitle', 'Unduh laporan hasil pengujian dalam format Excel atau PDF')

@section('content')
    <div class="page-head">
        <div>
            <h2>Export Hasil Test Case</h2>
            <p>Pilih periode laporan (harian, mingguan, atau bulanan) lalu unduh dalam format Excel atau PDF.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('dashboard') }}" class="btn btn-secondary">Kembali</a>
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Parameter Laporan</h2>
                    <p>Filter tambahan akan diterapkan pada data yang diekspor.</p>
                </div>
            </div>
            <div class="card-body">
                <form method="GET" action="{{ route('export.download') }}">
                    <div class="field">
                        <label>Periode Laporan</label>
                        <div class="period-pills">
                            @foreach (\App\Support\PeriodRange::PERIODS as $key => $label)
                                <label class="period-pill {{ $period === $key ? 'active' : '' }}">
                                    <input type="radio" name="period" value="{{ $key }}" @checked($period === $key)>
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="form-grid mt-3">
                        <div class="field col-6">
                            <label for="date">Tanggal Acuan</label>
                            <input id="date" type="date" name="date" value="{{ $date->format('Y-m-d') }}" class="input">
                            <div class="hint">
                                @if ($period === 'weekly')
                                    Tanggal ini menentukan minggu laporan (Senin–Minggu).
                                @elseif ($period === 'monthly')
                                    Tanggal ini menentukan bulan laporan.
                                @elseif ($period === 'all')
                                    Tidak dipakai pada periode Semua Periode — seluruh tanggal diekspor.
                                @else
                                    Tanggal laporan harian.
                                @endif
                            </div>
                        </div>

                        <div class="field col-6">
                            <label for="project_id">Dokumen / Proyek UAT</label>
                            <select id="project_id" name="project_id" class="select">
                                <option value="">Semua proyek</option>
                                @foreach ($projects as $project)
                                    <option value="{{ $project->id }}" @selected((int) ($filters['project_id'] ?? 0) === $project->id)>{{ $project->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="field col-6">
                            <label for="type">Jenis Test</label>
                            <select id="type" name="type" class="select">
                                <option value="">Semua jenis</option>
                                @foreach (\App\Models\TestCase::TYPES as $type)
                                    <option value="{{ $type }}" @selected(($filters['type'] ?? null) === $type)>{{ $type }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="field col-6">
                            <label for="result">Hasil</label>
                            <select id="result" name="result" class="select">
                                <option value="">Semua hasil</option>
                                @foreach (\App\Models\TestCase::RESULTS as $result)
                                    <option value="{{ $result }}" @selected(($filters['result'] ?? null) === $result)>{{ $result }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="field col-6">
                            <label for="module">Modul</label>
                            <select id="module" name="module" class="select">
                                <option value="">Semua modul</option>
                                @foreach ($modules as $module)
                                    <option value="{{ $module }}" @selected(($filters['module'] ?? null) === $module)>{{ $module }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="field col-6">
                            <label for="q">Pencarian</label>
                            <input id="q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="input" placeholder="Test ID, skenario, tester…">
                        </div>
                    </div>

                    <div class="divider"></div>

                    <div class="field">
                        <label>Kelengkapan Laporan PDF</label>
                        <div class="stack" style="gap:8px">
                            <label class="checkbox">
                                <input type="checkbox" name="include_signoff" value="1" @checked(old('include_signoff', request()->boolean('include_signoff')))>
                                Sertakan lembar pengesahan (tanda tangan)
                            </label>
                            <label class="checkbox">
                                <input type="checkbox" name="include_evidence" value="1" @checked(old('include_evidence', request()->boolean('include_evidence')))>
                                Sertakan daftar evidence / lampiran
                            </label>
                        </div>
                        <div class="hint">Pilihan ini hanya memengaruhi unduhan PDF.</div>
                    </div>

                    <div class="form-grid mt-3">
                        <div class="field col-4">
                            <label for="signoff_prepared_by">Disusun oleh</label>
                            <input id="signoff_prepared_by" type="text" name="signoff_prepared_by" value="{{ old('signoff_prepared_by', request('signoff_prepared_by', auth()->user()->name)) }}" class="input" placeholder="Nama">
                            <input type="text" name="signoff_prepared_position" value="{{ old('signoff_prepared_position', request('signoff_prepared_position')) }}" class="input" style="margin-top:6px" placeholder="Jabatan">
                        </div>
                        <div class="field col-4">
                            <label for="signoff_tested_by">Diuji oleh</label>
                            <input id="signoff_tested_by" type="text" name="signoff_tested_by" value="{{ old('signoff_tested_by', request('signoff_tested_by')) }}" class="input" placeholder="Nama">
                            <input type="text" name="signoff_tested_position" value="{{ old('signoff_tested_position', request('signoff_tested_position')) }}" class="input" style="margin-top:6px" placeholder="Jabatan">
                        </div>
                        <div class="field col-4">
                            <label for="signoff_approved_by">Disetujui oleh</label>
                            <input id="signoff_approved_by" type="text" name="signoff_approved_by" value="{{ old('signoff_approved_by', request('signoff_approved_by')) }}" class="input" placeholder="Nama">
                            <input type="text" name="signoff_approved_position" value="{{ old('signoff_approved_position', request('signoff_approved_position')) }}" class="input" style="margin-top:6px" placeholder="Jabatan">
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" formaction="{{ route('export.index') }}" class="btn btn-secondary">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                            Pratinjau Data
                        </button>
                        <button type="submit" formaction="{{ route('export.pdf') }}?inline=1" target="_blank" class="btn btn-secondary">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/></svg>
                            Pratinjau PDF
                        </button>
                        <button type="submit" class="btn btn-primary">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/></svg>
                            Download Excel
                        </button>
                        <button type="submit" formaction="{{ route('export.pdf') }}" class="btn btn-secondary">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><path d="M9 15h6"/><path d="M9 18h6"/></svg>
                            Download PDF
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="stack">
            <div class="card">
                <div class="card-header">
                    <h2>Pratinjau Laporan</h2>
                </div>
                <div class="card-body">
                    <div class="meta-item">
                        <div class="label">Periode</div>
                        <div class="value">{{ $range->label }}</div>
                    </div>
                    <div class="meta-item mt-3">
                        <div class="label">Rentang Tanggal</div>
                        <div class="value">{{ $range->dateLabel() }}</div>
                    </div>

                    <div class="divider"></div>

                    <div class="meta-grid">
                        <div class="meta-item">
                            <div class="label">Total Test Case</div>
                            <div class="value" style="font-size:22px;font-weight:800">{{ number_format($previewCount, 0, ',', '.') }}</div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Passed / Failed</div>
                            <div class="value" style="font-size:22px;font-weight:800">
                                <span style="color:var(--green)">{{ $previewPassed }}</span>
                                /
                                <span style="color:var(--red)">{{ $previewFailed }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-info mt-3">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                        <div>File Excel berisi sheet <strong>Hasil Test Case</strong> (detail lengkap) dan <strong>Ringkasan</strong> (statistik per modul dan jenis test). File PDF berisi ringkasan hasil, rekap per modul dan jenis test, serta tabel detail dalam format siap cetak — dapat dilengkapi lembar pengesahan dan daftar evidence.</div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Definisi Periode</h2>
                </div>
                <div class="card-body">
                    <div class="steps">
                        <div class="step"><strong>Semua Periode</strong> — seluruh test case tanpa batas tanggal.</div>
                        <div class="step"><strong>Harian</strong> — hanya test case pada tanggal acuan.</div>
                        <div class="step"><strong>Mingguan</strong> — Senin sampai Minggu pada minggu tanggal acuan.</div>
                        <div class="step"><strong>Bulanan</strong> — tanggal 1 sampai akhir bulan pada bulan tanggal acuan.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Pratinjau Data</h2>
                <p>
                    Menampilkan {{ number_format($previewCases->count(), 0, ',', '.') }} dari
                    {{ number_format($previewCount, 0, ',', '.') }} test case yang akan diekspor.
                </p>
            </div>
        </div>
        <div class="card-body">
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th scope="col" style="width:52px">No</th>
                            <th scope="col">Test ID</th>
                            <th scope="col">Modul / Fungsi</th>
                            <th scope="col">Jenis</th>
                            <th scope="col">Hasil</th>
                            <th scope="col">Tester</th>
                            <th scope="col">Tanggal Uji</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($previewCases as $case)
                            <tr>
                                <td class="cell-muted">{{ $case->no ?? '—' }}</td>
                                <td class="mono nowrap">{{ $case->test_id ?: '—' }}</td>
                                <td>
                                    <div class="cell-title">{{ $case->function_name ?: $case->module }}</div>
                                    <div class="cell-sub">{{ $case->module }}</div>
                                </td>
                                <td><x-type-badge :type="$case->type" /></td>
                                <td><x-result-badge :result="$case->result" /></td>
                                <td class="cell-muted">{{ $case->tester_name ?: '—' }}</td>
                                <td class="cell-muted nowrap">{{ $case->test_date?->format('d/m/Y') ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7">
                                    <div class="empty">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/></svg>
                                        <h3>Tidak ada data untuk diekspor</h3>
                                        <p>Ubah periode atau filter di atas, lalu tekan Pratinjau kembali.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
