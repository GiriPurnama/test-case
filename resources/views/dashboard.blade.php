@extends('layouts.app')

@section('title', 'Dashboard')
@section('subtitle', 'Ringkasan hasil pengujian UAT sesuai filter yang dipilih')

@section('content')
    <div class="page-head">
        <div>
            <h2>Ringkasan Pengujian</h2>
            <p>
                @if ($filters['from'] || $filters['to'])
                    Periode {{ $filters['from'] ? \Illuminate\Support\Carbon::parse($filters['from'])->format('d/m/Y') : '…' }}
                    s.d. {{ $filters['to'] ? \Illuminate\Support\Carbon::parse($filters['to'])->format('d/m/Y') : '…' }}
                @else
                    Seluruh periode pengujian
                @endif
                · {{ number_format($stats['total'], 0, ',', '.') }} test case
            </p>
        </div>
        @if (! auth()->user()->isDeveloper())
            <div class="page-actions">
                <a href="{{ route('test-cases.create') }}" class="btn btn-secondary">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                    Test Case Baru
                </a>
                <a href="{{ route('export.index', array_filter(['period' => 'daily', 'date' => now()->toDateString()] + $filters)) }}" class="btn btn-primary">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/></svg>
                    Export Excel
                </a>
            </div>
        @endif
    </div>

    <div class="card filter-card">
        <div class="card-body">
            <form method="GET" action="{{ route('dashboard') }}">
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
                    <div class="field col-2">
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
                    <div class="field col-6">
                        <label for="q">Pencarian</label>
                        <input id="q" type="search" name="q" value="{{ $filters['q'] }}" class="input" placeholder="Cari Test ID, skenario, fungsi, atau tester…">
                    </div>
                    <div class="field col-3">
                        <label>&nbsp;</label>
                        <div class="flex">
                            <button type="submit" class="btn btn-primary" style="flex:1">Terapkan Filter</button>
                            <a href="{{ route('dashboard') }}" class="btn btn-secondary">Reset</a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Total Test Case</div>
            <div class="stat-value">{{ number_format($stats['total'], 0, ',', '.') }}</div>
            <div class="stat-hint">{{ $stats['executed'] }} sudah dieksekusi</div>
        </div>
        <div class="stat-card green">
            <div class="stat-label">Passed</div>
            <div class="stat-value" style="color:var(--green)">{{ number_format($stats['passed'], 0, ',', '.') }}</div>
            <div class="stat-hint">Hasil sesuai harapan</div>
        </div>
        <div class="stat-card red">
            <div class="stat-label">Failed</div>
            <div class="stat-value" style="color:var(--red)">{{ number_format($stats['failed'], 0, ',', '.') }}</div>
            <div class="stat-hint">Perlu perbaikan</div>
        </div>
        <div class="stat-card amber">
            <div class="stat-label">Blocked</div>
            <div class="stat-value" style="color:var(--amber)">{{ number_format($stats['blocked'], 0, ',', '.') }}</div>
            <div class="stat-hint">Terhambat data / akses</div>
        </div>
        <div class="stat-card slate">
            <div class="stat-label">Belum Diuji</div>
            <div class="stat-value" style="color:#475569">{{ number_format($stats['not_run'], 0, ',', '.') }}</div>
            <div class="stat-hint">Menunggu eksekusi</div>
        </div>
        <div class="stat-card teal">
            <div class="stat-label">Pass Rate</div>
            <div class="stat-value" style="color:#0f766e">{{ $stats['pass_rate'] }}<small>%</small></div>
            <div class="stat-hint">Dari {{ $stats['executed'] }} test dieksekusi</div>
        </div>
    </div>

    <div class="card trend-card">
        <div class="card-header">
            <div>
                <h2>Tren Hasil Harian</h2>
                <p>Jumlah test case per tanggal uji sesuai filter yang aktif.</p>
            </div>
            <div class="legend">
                <span><i style="background:#16a34a"></i>Passed</span>
                <span><i style="background:#dc2626"></i>Failed</span>
                <span><i style="background:#d97706"></i>Blocked</span>
                <span><i style="background:#cbd5e1"></i>Belum</span>
            </div>
        </div>
        <div class="card-body">
            @if ($dailyStats->isEmpty())
                <div class="empty">
                    <h3>Belum ada data harian</h3>
                    <p>Ubah filter tanggal atau tambahkan test case dengan tanggal uji.</p>
                </div>
            @else
                @php $maxDaily = max(1, (int) $dailyStats->max('total')); @endphp
                <div class="trend-scroll">
                    <div class="trend-chart">
                        @foreach ($dailyStats as $day)
                            @php
                                $dayDate = \Illuminate\Support\Carbon::parse($day->test_date);
                                $dayTotal = (int) $day->total;
                                $dayPassed = (int) $day->passed;
                                $dayFailed = (int) $day->failed;
                                $dayBlocked = (int) $day->blocked;
                                $dayNotRun = max($dayTotal - $dayPassed - $dayFailed - $dayBlocked, 0);
                            @endphp
                            <div class="trend-col" title="{{ $dayDate->format('d/m/Y') }}: {{ $dayPassed }} passed, {{ $dayFailed }} failed, {{ $dayBlocked }} blocked, {{ $dayNotRun }} belum diuji">
                                <div class="trend-total">{{ $dayTotal }}</div>
                                <div class="trend-bars">
                                    <div class="trend-seg passed" style="height: {{ $dayPassed ? max(3, round($dayPassed / $maxDaily * 150)) : 0 }}px"></div>
                                    <div class="trend-seg failed" style="height: {{ $dayFailed ? max(3, round($dayFailed / $maxDaily * 150)) : 0 }}px"></div>
                                    <div class="trend-seg blocked" style="height: {{ $dayBlocked ? max(3, round($dayBlocked / $maxDaily * 150)) : 0 }}px"></div>
                                    <div class="trend-seg notrun" style="height: {{ $dayNotRun ? max(3, round($dayNotRun / $maxDaily * 150)) : 0 }}px"></div>
                                </div>
                                <div class="trend-label">{{ $dayDate->format('d/m') }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Distribusi Hasil per Modul</h2>
                    <p>Proporsi passed, failed, blocked, dan belum diuji.</p>
                </div>
                <div class="legend">
                    <span><i style="background:#16a34a"></i>Passed</span>
                    <span><i style="background:#dc2626"></i>Failed</span>
                    <span><i style="background:#d97706"></i>Blocked</span>
                    <span><i style="background:#cbd5e1"></i>Belum</span>
                </div>
            </div>
            <div class="card-body">
                @forelse ($moduleStats as $module)
                    @php
                        $total = (int) $module->total;
                        $passed = (int) $module->passed;
                        $failed = (int) $module->failed;
                        $blocked = (int) $module->blocked;
                        $notRun = max($total - $passed - $failed - $blocked, 0);
                    @endphp
                    <div class="dist-row">
                        <div class="dist-head">
                            <strong>{{ $module->module }}</strong>
                            <span>{{ $passed }}/{{ $total }} passed</span>
                        </div>
                        <div class="bar-track">
                            <div class="bar-fill" style="width: {{ $total ? $passed / $total * 100 : 0 }}%"></div>
                            <div class="bar-fill failed" style="width: {{ $total ? $failed / $total * 100 : 0 }}%"></div>
                            <div class="bar-fill blocked" style="width: {{ $total ? $blocked / $total * 100 : 0 }}%"></div>
                            <div class="bar-fill notrun" style="width: {{ $total ? $notRun / $total * 100 : 0 }}%"></div>
                        </div>
                    </div>
                @empty
                    <div class="empty">
                        <h3>Belum ada data modul</h3>
                        <p>Ubah filter atau tambahkan test case terlebih dahulu.</p>
                    </div>
                @endforelse
            </div>
        </div>

        <div class="stack">
            <div class="card">
                <div class="card-header">
                    <h2>Hasil per Jenis Test</h2>
                </div>
                <div class="card-body">
                    <div class="type-grid">
                        @forelse ($typeStats as $type)
                            @php $typeTotal = (int) $type->total; @endphp
                            <div class="type-box">
                                <div class="label">{{ $type->type ?: 'Tanpa Jenis' }}</div>
                                <div class="value">{{ $typeTotal }}</div>
                                <div class="bar-track">
                                    <div class="bar-fill" style="width: {{ $typeTotal ? (int) $type->passed / $typeTotal * 100 : 0 }}%"></div>
                                    <div class="bar-fill notrun" style="width: {{ $typeTotal ? ($typeTotal - (int) $type->passed) / $typeTotal * 100 : 0 }}%"></div>
                                </div>
                                <div class="small muted mt-2">{{ (int) $type->passed }} passed · {{ $typeTotal - (int) $type->passed }} lainnya</div>
                            </div>
                        @empty
                            <div class="muted small">Belum ada data.</div>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Export Cepat</h2>
                </div>
                <div class="card-body">
                    <p class="small muted mt-0">Unduh laporan hasil test case sesuai periode:</p>
                    <div class="period-pills">
                        <a class="period-pill" href="{{ route('export.index', array_filter(['period' => 'daily', 'date' => now()->toDateString()] + $filters)) }}">Harian</a>
                        <a class="period-pill" href="{{ route('export.index', array_filter(['period' => 'weekly', 'date' => now()->toDateString()] + $filters)) }}">Mingguan</a>
                        <a class="period-pill" href="{{ route('export.index', array_filter(['period' => 'monthly', 'date' => now()->toDateString()] + $filters)) }}">Bulanan</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="grid-2 mt-3" style="align-items:stretch">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Temuan UAT Terbuka</h2>
                    <p>Severity temuan yang masih menunggu tindak lanjut.</p>
                </div>
                <a href="{{ route('findings.index') }}" class="btn btn-secondary btn-sm">Kelola Temuan</a>
            </div>
            <div class="card-body">
                <div class="meta-grid">
                    <div class="meta-item">
                        <div class="label">Temuan Terbuka</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ number_format($findingStats['open'], 0, ',', '.') }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Siap Diuji</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ number_format($findingStats['ready'], 0, ',', '.') }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Melewati Target</div>
                        <div class="value" style="font-size:22px;font-weight:800;color:var(--red)">{{ number_format($findingStats['overdue'], 0, ',', '.') }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Total Temuan</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ number_format($findingStats['total'], 0, ',', '.') }}</div>
                    </div>
                    @foreach (\App\Models\UatFinding::SEVERITIES as $value => $label)
                        <div class="meta-item">
                            <div class="label">{{ $label }}</div>
                            <div class="value">{{ number_format((int) ($findingStats['by_severity'][$value] ?? 0), 0, ',', '.') }}</div>
                        </div>
                    @endforeach
                </div>

                @if ($findingStats['oldest'])
                    <div class="small muted mt-3">
                        Temuan tertua: <strong>{{ $findingStats['oldest']->title }}</strong>
                        ({{ $findingStats['oldest']->ageInDays() }} hari, {{ $findingStats['oldest']->severityLabel() }}).
                    </div>
                @endif

                @if (($attentionFindings ?? collect())->isNotEmpty())
                    <div class="divider"></div>
                    <div class="small" style="font-weight:700;color:var(--red);margin-bottom:6px">Perlu Perhatian</div>
                    <div class="stack" style="gap:8px">
                        @foreach ($attentionFindings as $finding)
                            <div class="small" style="display:flex;justify-content:space-between;gap:8px;align-items:baseline;flex-wrap:wrap">
                                <span>
                                    <a href="{{ route('findings.show', $finding) }}"><strong>{{ \Illuminate\Support\Str::limit($finding->title, 60) }}</strong></a>
                                    <span class="muted">· {{ $finding->assignee?->name ?? 'Tanpa PIC' }}</span>
                                </span>
                                <span class="badge {{ $finding->sla_escalated_at ? 'badge-failed' : 'badge-blocked' }}">
                                    {{ $finding->sla_escalated_at ? 'Eskalasi' : 'Terlambat' }} {{ $finding->due_date?->format('d/m/Y') }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Beban Kerja Tester</h2>
                    <p>Jumlah test case yang ditugaskan ke setiap tester.</p>
                </div>
            </div>
            <div class="card-body">
                <div class="table-wrap">
                    <table class="data">
                        <thead>
                            <tr>
                                <th scope="col">Tester</th>
                                <th scope="col">Total</th>
                                <th scope="col">Passed</th>
                                <th scope="col">Failed</th>
                                <th scope="col">Menunggu</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($testerWorkload as $row)
                                <tr>
                                    <td class="cell-title">{{ $row->tester?->name ?? 'Tester #'.$row->tester_id }}</td>
                                    <td class="cell-muted">{{ (int) $row->total }}</td>
                                    <td class="cell-muted" style="color:var(--green)">{{ (int) $row->passed }}</td>
                                    <td class="cell-muted" style="color:var(--red)">{{ (int) $row->failed }}</td>
                                    <td class="cell-muted">{{ (int) $row->pending }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="cell-muted">Belum ada test case yang ditugaskan.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Beban Kerja Developer</h2>
                <p>Issue yang ditugaskan ke setiap developer beserta prioritasnya.</p>
            </div>
            <a href="{{ route('findings.index') }}" class="btn btn-secondary btn-sm">Kelola Temuan</a>
        </div>
        <div class="card-body">
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th scope="col">Developer</th>
                            <th scope="col">Total</th>
                            <th scope="col">Dikerjakan</th>
                            <th scope="col">Siap Diuji</th>
                            <th scope="col">Terlambat</th>
                            <th scope="col">Bloker</th>
                            <th scope="col">High</th>
                            <th scope="col">Medium</th>
                            <th scope="col">Low</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($developerWorkload as $row)
                            <tr>
                                <td class="cell-title">{{ $row->developer?->name ?? 'Developer #'.$row->assignee_id }}</td>
                                <td class="cell-muted">{{ (int) $row->total }}</td>
                                <td class="cell-muted">{{ (int) $row->active }}</td>
                                <td class="cell-muted">{{ (int) $row->ready }}</td>
                                <td class="cell-muted" style="color:{{ ((int) $row->overdue) > 0 ? 'var(--red)' : 'inherit' }}">{{ (int) $row->overdue }}</td>
                                <td class="cell-muted">{{ (int) $row->blocker }}</td>
                                <td class="cell-muted">{{ (int) $row->high }}</td>
                                <td class="cell-muted">{{ (int) $row->medium }}</td>
                                <td class="cell-muted">{{ (int) $row->low }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="cell-muted">Belum ada issue yang ditugaskan ke developer.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="grid-2 mt-3" style="align-items:stretch">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Kesiapan Manual Guide</h2>
                    <p>Test case Passed yang sudah punya screenshot siap dijadikan panduan.</p>
                </div>
                <a href="{{ route('manual-guide.index') }}" class="btn btn-secondary btn-sm">Buka Manual Guide</a>
            </div>
            <div class="card-body">
                <div class="flex-between">
                    <strong>{{ $guideReadiness['with_images'] }} dari {{ $guideReadiness['passed'] }} test case Passed</strong>
                    <span>{{ $guideReadiness['percent'] }}%</span>
                </div>
                <div class="bar-track mt-2">
                    <div class="bar-fill" style="width: {{ $guideReadiness['percent'] }}%"></div>
                </div>
                <div class="meta-grid mt-3">
                    <div class="meta-item">
                        <div class="label">Siap Jadi Guide</div>
                        <div class="value">{{ $guideReadiness['with_images'] }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Punya Temuan Terbuka</div>
                        <div class="value" style="color:var(--amber)">{{ $guideReadiness['with_open_findings'] }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Export Tersimpan</div>
                        <div class="value">{{ $guideReadiness['exports'] }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Sudah Final</div>
                        <div class="value">{{ $guideReadiness['final_exports'] }}</div>
                    </div>
                </div>
                @if ($guideReadiness['with_open_findings'] > 0)
                    <div class="small muted mt-3">Pertimbangkan menyelesaikan temuan terbuka sebelum menandai panduan sebagai final.</div>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Temuan per Modul &amp; Umur</h2>
                    <p>Sebaran temuan terbuka untuk prioritas perbaikan.</p>
                </div>
                <a href="{{ route('findings.index', ['status' => 'terbuka']) }}" class="btn btn-secondary btn-sm">Lihat Temuan</a>
            </div>
            <div class="card-body">
                <div class="table-wrap">
                    <table class="data">
                        <thead>
                            <tr>
                                <th scope="col">Modul</th>
                                <th scope="col" style="width:90px">Terbuka</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($findingModuleStats as $row)
                                <tr>
                                    <td class="cell-title">{{ $row->module ?: 'Tanpa Modul' }}</td>
                                    <td class="cell-muted">{{ (int) $row->total }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="2" class="cell-muted">Tidak ada temuan terbuka.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="divider"></div>
                <div class="meta-grid">
                    @foreach ($findingAging as $label => $count)
                        <div class="meta-item">
                            <div class="label">{{ $label }}</div>
                            <div class="value" style="font-size:18px;font-weight:800">{{ $count }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    @if ($activeCycles->isNotEmpty())
        <div class="card mt-3">
            <div class="card-header">
                <div>
                    <h2>Progres Ronde UAT Aktif</h2>
                    <p>Ronde pengujian yang sedang berjalan.</p>
                </div>
                <a href="{{ route('cycles.index') }}" class="btn btn-secondary btn-sm">Kelola Ronde</a>
            </div>
            <div class="card-body">
                <div class="grid-2-even">
                    @foreach ($activeCycles as $cycle)
                        <div>
                            <div class="flex-between" style="gap:10px">
                                <strong>{{ $cycle->name }}</strong>
                                <span class="small muted">{{ $cycle->progress['passed'] }}/{{ $cycle->progress['total'] }} selesai · {{ number_format($cycle->progress['percent'], 1) }}%</span>
                            </div>
                            <div class="bar-track mt-2">
                                <div class="bar-fill" style="width: {{ $cycle->progress['percent'] }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Test Case Terbaru</h2>
                <p>8 test case terakhir berdasarkan tanggal uji dan waktu input.</p>
            </div>
            <a href="{{ route('test-cases.index', $filters) }}" class="btn btn-secondary btn-sm">Lihat Semua</a>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col">Test ID</th>
                        <th scope="col">Modul / Fungsi</th>
                        <th scope="col">Jenis</th>
                        <th scope="col">Hasil</th>
                        <th scope="col">Tester</th>
                        <th scope="col">Tanggal Uji</th>
                        <th scope="col"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recent as $case)
                        <tr>
                            <td class="mono nowrap">{{ $case->test_id ?: '-' }}</td>
                            <td>
                                <div class="cell-title">{{ $case->function_name ?: $case->module }}</div>
                                <div class="cell-sub">{{ $case->module }}</div>
                            </td>
                            <td><x-type-badge :type="$case->type" /></td>
                            <td><x-result-badge :result="$case->result" /></td>
                            <td class="cell-muted">{{ $case->tester_name ?: '—' }}</td>
                            <td class="cell-muted nowrap">{{ $case->test_date?->format('d/m/Y') ?? '—' }}</td>
                            <td class="text-right">
                                <a href="{{ route('test-cases.show', $case) }}" class="btn btn-secondary btn-sm">Detail</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty">
                                    <h3>Tidak ada test case pada filter ini</h3>
                                    <p>Ubah rentang tanggal atau tambahkan test case baru.</p>
                                    <a href="{{ route('test-cases.create') }}" class="btn btn-primary">Buat Test Case</a>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
