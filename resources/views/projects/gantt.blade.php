@extends('layouts.app')

@section('title', 'Gantt '.$project->name)
@section('subtitle', 'Status proses, timeline, dan mandays proyek step by step')

@section('content')
    <div class="page-head">
        <div>
            <h2>Gantt Chart · {{ $project->name }}</h2>
            <p>
                {{ $stats['phases'] }} fase · {{ number_format($stats['phase_mandays'], 1, ',', '.') }} mandays fase ·
                {{ $stats['issues'] }} issue ({{ $stats['open_issues'] }} terbuka) ·
                {{ number_format($stats['issue_mandays'], 1, ',', '.') }} mandays issue
            </p>
        </div>
        <div class="page-actions">
            <a href="{{ route('projects.index') }}" class="btn btn-secondary">Daftar Proyek</a>
            <a href="{{ route('projects.gantt.export.pdf', $project) }}" class="btn btn-secondary">Export PDF</a>
            @if (! auth()->user()->isDeveloper())
                <a href="{{ route('projects.edit', $project) }}" class="btn btn-secondary">Edit Proyek</a>
            @endif
            <a href="{{ route('findings.index', ['project_id' => $project->id]) }}" class="btn btn-secondary">Daftar Temuan</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="filter-grid">
                <div class="field col-3">
                    <div class="label">Total Fase</div>
                    <div class="value"><strong>{{ $stats['phases'] }}</strong></div>
                </div>
                <div class="field col-3">
                    <div class="label">Fase Selesai</div>
                    <div class="value"><strong>{{ $stats['completed_phases'] }}</strong> ({{ $stats['progress'] }}%)</div>
                </div>
                <div class="field col-3">
                    <div class="label">Jalur Kritis</div>
                    <div class="value"><strong>{{ $stats['critical_phases'] }}</strong> fase tanpa cadangan waktu</div>
                </div>
                <div class="field col-3">
                    <div class="label">Mandays Fase</div>
                    <div class="value"><strong>{{ number_format($stats['phase_mandays'], 1, ',', '.') }}</strong> md</div>
                </div>
                <div class="field col-3">
                    <div class="label">Mandays Issue</div>
                    <div class="value"><strong>{{ number_format($stats['issue_mandays'], 1, ',', '.') }}</strong> md</div>
                </div>
                <div class="field col-3">
                    <div class="label">Issue</div>
                    <div class="value"><strong>{{ $stats['issues'] }}</strong> ({{ $stats['open_issues'] }} terbuka)</div>
                </div>
                <div class="field col-3">
                    <div class="label">Siap Diuji</div>
                    <div class="value"><strong>{{ $stats['ready_issues'] }}</strong> menunggu verifikasi</div>
                </div>
            </div>

            <div class="progress-track mt-3">
                <div class="progress-bar" style="width: {{ $stats['progress'] }}%"></div>
            </div>
            <div class="small muted mt-2">Perkiraan total durasi: {{ $timeline->totalDays }} hari ({{ $timeline->start->format('d/m/Y') }} - {{ $timeline->end->format('d/m/Y') }}).</div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Gantt Chart</h2>
                <p>Bar batang menampilkan rentang waktu tiap fase dan issue. Semakin ke kanan berarti semakin akhir.</p>
                @if ($canManage)
                    <p class="gantt-drag-hint">Seret batang fase untuk menggeser tanggal rencana.</p>
                @endif
            </div>
            <div class="flex" style="gap:6px;align-items:center">
                <span class="small muted">Zoom:</span>
                <a href="{{ route('projects.gantt', ['project' => $project, 'zoom' => 'normal']) }}" class="btn btn-sm {{ $zoom === 'normal' ? 'btn-primary' : 'btn-secondary' }}">Normal</a>
                <a href="{{ route('projects.gantt', ['project' => $project, 'zoom' => 'compact']) }}" class="btn btn-sm {{ $zoom === 'compact' ? 'btn-primary' : 'btn-secondary' }}">Padat</a>
            </div>
        </div>
        <div class="card-body">
            <div class="gantt gantt-{{ $zoom }}">
                <div class="gantt-head">
                    <div class="gantt-label gantt-label-head">Item</div>
                    <div class="gantt-track gantt-track-head">
                        @foreach ($timeline->months() as $month)
                            <div class="gantt-month" style="width: {{ $month['width'] }}%">{{ $month['label'] }}</div>
                        @endforeach
                    </div>
                </div>

                <div class="gantt-body">
                    @foreach ($phaseRows as $row)
                        <div class="gantt-row">
                            <div class="gantt-label">
                                <div class="cell-title">
                                    {{ $row['phase']->name }}
                                    @if ($row['critical'])
                                        <span class="badge badge-failed">Kritis</span>
                                    @endif
                                    @if ($row['slipped'])
                                        <span class="badge badge-blocked">Melewati rencana</span>
                                    @endif
                                </div>
                                <div class="cell-sub">
                                    {{ $row['label'] }} · {{ number_format($row['phase']->mandays, 1, ',', '.') }} md · {{ $row['phase']->statusLabel() }}
                                    @if ($row['float'] !== null)
                                        · cadangan {{ $row['float'] }} hari
                                    @endif
                                </div>
                                @if ($row['owner'] || $row['depends_on'] || $row['actual'])
                                    <div class="cell-sub">
                                        @if ($row['owner'])PIC: {{ $row['owner'] }}@endif
                                        @if ($row['depends_on']) · Setelah: {{ $row['depends_on'] }}@endif
                                        @if ($row['actual'])
                                            · Aktual {{ $row['actual'] }}
                                            @if ($row['variance'] !== null)
                                                ({{ $row['variance'] > 0 ? '+' : '' }}{{ number_format($row['variance'], 1, ',', '.') }} md)
                                            @endif
                                        @endif
                                    </div>
                                @endif
                            </div>
                            <div class="gantt-track">
                                @if ($todayPercent !== null)
                                    <div class="gantt-today" style="left: {{ $todayPercent }}%" title="Hari ini"></div>
                                @endif
                                @if ($row['baseline'])
                                    <div class="gantt-bar gantt-bar-baseline"
                                        style="left: {{ $row['baseline']['left'] }}%; width: {{ $row['baseline']['width'] }}%"
                                        title="Rencana awal: {{ $row['baseline']['label'] }}"></div>
                                @endif
                                <div class="gantt-bar gantt-bar-phase phase-{{ $row['phase']->status }} @if ($row['critical']) is-critical @endif"
                                    style="left: {{ $row['left'] }}%; width: {{ $row['width'] }}%"
                                    @if ($canManage)
                                        data-phase-drag="1"
                                        data-url="{{ route('projects.phases.update', [$project, $row['phase']]) }}"
                                        data-name="{{ $row['phase']->name }}"
                                        data-start="{{ $row['phase']->start_date->format('Y-m-d') }}"
                                        data-end="{{ $row['phase']->end_date->format('Y-m-d') }}"
                                        data-mandays="{{ $row['phase']->mandays }}"
                                        data-status="{{ $row['phase']->status }}"
                                        title="{{ $row['phase']->name }} · {{ $row['label'] }} · {{ number_format($row['phase']->mandays, 1, ',', '.') }} mandays. Seret untuk menggeser tanggal."
                                    @else
                                        title="{{ $row['phase']->name }} · {{ $row['label'] }} · {{ number_format($row['phase']->mandays, 1, ',', '.') }} mandays"
                                    @endif
                                ><span>{{ number_format($row['phase']->mandays, 1, ',', '.') }} md</span></div>
                            </div>
                        </div>
                    @endforeach

                    @foreach ($issueRows as $row)
                        <div class="gantt-row">
                            <div class="gantt-label">
                                <div class="cell-title">
                                    <a href="{{ route('findings.show', $row['finding']) }}">{{ $row['finding']->title }}</a>
                                </div>
                                <div class="cell-sub">
                                    {{ $row['finding']->priorityLabel() }} · {{ $row['finding']->statusLabel() }} ·
                                    {{ $row['finding']->assignee?->name ?? 'Tanpa PIC' }}
                                    @if ($row['finding']->estimated_mandays)
                                        · {{ number_format($row['finding']->estimated_mandays, 1, ',', '.') }} md
                                    @endif
                                </div>
                            </div>
                            <div class="gantt-track">
                                @if ($todayPercent !== null)
                                    <div class="gantt-today" style="left: {{ $todayPercent }}%" title="Hari ini"></div>
                                @endif
                                <div class="gantt-bar gantt-bar-issue priority-{{ $row['finding']->priority }} status-{{ $row['finding']->status }}"
                                    style="left: {{ $row['left'] }}%; width: {{ $row['width'] }}%"
                                    title="{{ $row['label'] }} · {{ $row['finding']->statusLabel() }} · {{ $row['finding']->priorityLabel() }}">
                                    <span>{{ $row['label'] }}</span>
                                </div>
                            </div>
                        </div>
                    @endforeach

                    @if ($phaseRows->isEmpty() && $issueRows->isEmpty())
                        <div class="empty">
                            <h3>Belum ada timeline</h3>
                            <p>Tambahkan fase proyek atau issue agar Gantt chart dapat ditampilkan.</p>
                        </div>
                    @endif
                </div>
            </div>

            <div class="legend">
                <span class="legend-item"><i class="legend-dot phase-belum_mulai"></i> Belum Mulai</span>
                <span class="legend-item"><i class="legend-dot phase-berjalan"></i> Berjalan</span>
                <span class="legend-item"><i class="legend-dot phase-selesai"></i> Selesai</span>
                <span class="legend-item"><i class="legend-dot phase-tertunda"></i> Tertunda</span>
                <span class="legend-item"><i class="legend-dot legend-baseline"></i> Rencana Awal (Baseline)</span>
                <span class="legend-item"><i class="legend-dot legend-critical"></i> Jalur Kritis</span>
                <span class="legend-item"><i class="legend-dot priority-blocker"></i> Bloker</span>
                <span class="legend-item"><i class="legend-dot priority-high"></i> High</span>
                <span class="legend-item"><i class="legend-dot priority-medium"></i> Medium</span>
                <span class="legend-item"><i class="legend-dot priority-low"></i> Low</span>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Fase Proyek</h2>
                <p>Timeline step by step beserta alokasi mandays tiap fase.</p>
            </div>
        </div>
        <div class="card-body">
            @if ($canManage)
                <form method="POST" action="{{ route('projects.phases.store', $project) }}" class="filter-grid">
                    @csrf
                    <div class="field col-3">
                        <label for="phase_name">Nama Fase</label>
                        <input id="phase_name" type="text" name="name" class="input @error('name') is-invalid @enderror" required placeholder="Contoh: Development Modul Login">
                        @error('name')<div class="error-text">{{ $message }}</div>@enderror
                    </div>
                    <div class="field col-2">
                        <label for="phase_start">Mulai</label>
                        <input id="phase_start" type="date" name="start_date" class="input @error('start_date') is-invalid @enderror" required>
                        @error('start_date')<div class="error-text">{{ $message }}</div>@enderror
                    </div>
                    <div class="field col-2">
                        <label for="phase_end">Selesai</label>
                        <input id="phase_end" type="date" name="end_date" class="input @error('end_date') is-invalid @enderror" required>
                        @error('end_date')<div class="error-text">{{ $message }}</div>@enderror
                    </div>
                    <div class="field col-2">
                        <label for="phase_mandays">Mandays</label>
                        <input id="phase_mandays" type="number" step="0.5" min="0" name="mandays" value="0" class="input @error('mandays') is-invalid @enderror">
                        @error('mandays')<div class="error-text">{{ $message }}</div>@enderror
                    </div>
                    <div class="field col-3">
                        <label for="phase_status">Status</label>
                        <select id="phase_status" name="status" class="select">
                            @foreach (\App\Models\ProjectPhase::STATUSES as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-4">
                        <label for="phase_baseline_start">Rencana Awal (Baseline)</label>
                        <input id="phase_baseline_start" type="date" name="baseline_start_date" class="input @error('baseline_start_date') is-invalid @enderror">
                        @error('baseline_start_date')<div class="error-text">{{ $message }}</div>@enderror
                    </div>
                    <div class="field col-4">
                        <label for="phase_baseline_end">Rencana Awal Selesai</label>
                        <input id="phase_baseline_end" type="date" name="baseline_end_date" class="input @error('baseline_end_date') is-invalid @enderror">
                        @error('baseline_end_date')<div class="error-text">{{ $message }}</div>@enderror
                    </div>
                    <div class="field col-4">
                        <label for="phase_owner">PIC / Penanggung Jawab</label>
                        <select id="phase_owner" name="owner_id" class="select">
                            <option value="">Tanpa PIC</option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}">{{ $user->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-4">
                        <label for="phase_depends">Bergantung Pada Fase</label>
                        <select id="phase_depends" name="depends_on_id" class="select">
                            <option value="">Tanpa dependensi</option>
                            @foreach ($phaseOptions as $option)
                                <option value="{{ $option->id }}">{{ $option->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label for="phase_actual_start">Aktual Mulai</label>
                        <input id="phase_actual_start" type="date" name="actual_start_date" class="input">
                    </div>
                    <div class="field col-3">
                        <label for="phase_actual_end">Aktual Selesai</label>
                        <input id="phase_actual_end" type="date" name="actual_end_date" class="input">
                    </div>
                    <div class="field col-3">
                        <label for="phase_actual_mandays">Mandays Aktual</label>
                        <input id="phase_actual_mandays" type="number" step="0.5" min="0" name="actual_mandays" class="input">
                    </div>
                    <div class="field col-12">
                        <button type="submit" class="btn btn-primary">Tambah Fase</button>
                        <span class="hint" style="margin-left:10px">Isi baseline untuk membandingkan rencana awal dengan realisasi (jalur kritis & keterlambatan).</span>
                    </div>
                </form>

                <div class="divider"></div>
            @endif

            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th scope="col">Fase</th>
                            <th scope="col">Mulai</th>
                            <th scope="col">Selesai</th>
                            <th scope="col">Durasi</th>
                            <th scope="col">Mandays</th>
                            <th scope="col">Status</th>
                            @if ($canManage)
                                <th scope="col" style="width:150px"></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($phaseRows as $row)
                            <tr>
                                <td>
                                    <div class="cell-title">{{ $row['phase']->name }}</div>
                                    @if ($row['phase']->notes)
                                        <div class="cell-sub">{{ $row['phase']->notes }}</div>
                                    @endif
                                </td>
                                <td class="cell-muted nowrap">{{ $row['phase']->start_date->format('d/m/Y') }}</td>
                                <td class="cell-muted nowrap">{{ $row['phase']->end_date->format('d/m/Y') }}</td>
                                <td class="cell-muted">{{ $row['phase']->durationInDays() }} hari</td>
                                <td class="cell-muted">{{ number_format($row['phase']->mandays, 1, ',', '.') }}</td>
                                <td>
                                    <span class="badge {{ $row['phase']->status === 'selesai' ? 'badge-passed' : ($row['phase']->status === 'tertunda' ? 'badge-failed' : 'badge-neutral') }}">
                                        {{ $row['phase']->statusLabel() }}
                                    </span>
                                    @if ($row['phase']->isOverdue())
                                        <span class="badge badge-failed">Terlambat</span>
                                    @endif
                                </td>
                                @if ($canManage)
                                    @php
                                        $phaseData = [
                                            'id' => $row['phase']->id,
                                            'name' => $row['phase']->name,
                                            'start_date' => $row['phase']->start_date->format('Y-m-d'),
                                            'end_date' => $row['phase']->end_date->format('Y-m-d'),
                                            'baseline_start_date' => $row['phase']->baseline_start_date?->format('Y-m-d'),
                                            'baseline_end_date' => $row['phase']->baseline_end_date?->format('Y-m-d'),
                                            'mandays' => $row['phase']->mandays,
                                            'status' => $row['phase']->status,
                                            'notes' => $row['phase']->notes,
                                        ];
                                    @endphp
                                    <td>
                                        <div class="actions">
                                            <button type="button" class="btn btn-secondary btn-sm" data-phase-edit="{{ json_encode($phaseData) }}">Edit</button>
                                            <form method="POST" action="{{ route('projects.phases.destroy', [$project, $row['phase']]) }}" data-confirm="Hapus fase {{ $row['phase']->name }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $canManage ? 7 : 6 }}">
                                    <div class="empty">
                                        <h3>Belum ada fase</h3>
                                        <p>Tambahkan fase proyek untuk membentuk timeline Gantt chart.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Issue pada Proyek Ini</h2>
                <p>Urutan berdasarkan prioritas, estimasi waktu pengerjaan, dan deadline.</p>
            </div>
        </div>
        <div class="card-body">
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th scope="col">Issue</th>
                            <th scope="col">Prioritas</th>
                            <th scope="col">Status</th>
                            <th scope="col">PIC</th>
                            <th scope="col">Target</th>
                            <th scope="col">Mandays</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($issueRows as $row)
                            <tr>
                                <td>
                                    <a href="{{ route('findings.show', $row['finding']) }}" class="cell-title">{{ $row['finding']->title }}</a>
                                    <div class="cell-sub">{{ $row['finding']->testCase?->test_id ?: 'Tanpa test case' }}</div>
                                </td>
                                <td><span class="badge badge-{{ $row['finding']->priority === 'blocker' ? 'failed' : ($row['finding']->priority === 'high' ? 'blocked' : 'neutral') }}">{{ $row['finding']->priorityLabel() }}</span></td>
                                <td><span class="badge {{ $row['finding']->isClosed() ? 'badge-passed' : 'badge-neutral' }}">{{ $row['finding']->statusLabel() }}</span></td>
                                <td class="cell-muted">{{ $row['finding']->assignee?->name ?? '—' }}</td>
                                <td class="cell-muted nowrap">{{ $row['finding']->due_date?->format('d/m/Y') ?? '—' }}</td>
                                <td class="cell-muted">{{ $row['finding']->estimated_mandays ? number_format($row['finding']->estimated_mandays, 1, ',', '.') : '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6">
                                    <div class="empty">
                                        <h3>Belum ada issue</h3>
                                        <p>Belum ada temuan yang tercatat pada proyek ini.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if ($canManage)
        <div class="card mt-3" id="phaseEditCard" style="display:none">
            <div class="card-header">
                <div>
                    <h2>Edit Fase</h2>
                    <p>Perbarui detail fase timeline proyek.</p>
                </div>
            </div>
            <div class="card-body">
                <form method="POST" action="" id="phaseEditForm">
                    @csrf
                    @method('PUT')
                    <div class="filter-grid">
                        <div class="field col-3">
                            <label for="edit_phase_name">Nama Fase</label>
                            <input id="edit_phase_name" type="text" name="name" class="input" required>
                        </div>
                        <div class="field col-2">
                            <label for="edit_phase_start">Mulai</label>
                            <input id="edit_phase_start" type="date" name="start_date" class="input" required>
                        </div>
                        <div class="field col-2">
                            <label for="edit_phase_end">Selesai</label>
                            <input id="edit_phase_end" type="date" name="end_date" class="input" required>
                        </div>
                        <div class="field col-2">
                            <label for="edit_phase_mandays">Mandays</label>
                            <input id="edit_phase_mandays" type="number" step="0.5" min="0" name="mandays" class="input" value="0">
                        </div>
                        <div class="field col-3">
                            <label for="edit_phase_status">Status</label>
                            <select id="edit_phase_status" name="status" class="select">
                                @foreach (\App\Models\ProjectPhase::STATUSES as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field col-4">
                            <label for="edit_phase_baseline_start">Rencana Awal (Baseline)</label>
                            <input id="edit_phase_baseline_start" type="date" name="baseline_start_date" class="input">
                        </div>
                        <div class="field col-4">
                            <label for="edit_phase_baseline_end">Rencana Awal Selesai</label>
                            <input id="edit_phase_baseline_end" type="date" name="baseline_end_date" class="input">
                        </div>
                        <div class="field col-12">
                            <label for="edit_phase_notes">Catatan</label>
                            <input id="edit_phase_notes" type="text" name="notes" class="input" maxlength="2000">
                        </div>
                        <div class="field col-12">
                            <div class="flex" style="gap:8px">
                                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                                <button type="button" class="btn btn-secondary" id="phaseEditCancel">Batal</button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endsection

@push('styles')
    <style>
        .gantt { border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .gantt-head { display: flex; background: #f8fafc; border-bottom: 1px solid #e2e8f0; min-width: 760px; }
        .gantt-body { max-height: 520px; overflow-y: auto; }
        .gantt-row { display: flex; border-bottom: 1px solid #f1f5f9; min-height: 54px; min-width: 760px; }
        .gantt-label { width: 300px; flex: 0 0 300px; padding: 8px 12px; border-right: 1px solid #e2e8f0; }
        .gantt-label-head { font-weight: 600; font-size: 12px; color: #475569; text-transform: uppercase; }
        .gantt-track { position: relative; flex: 1; min-height: 54px; background-image: linear-gradient(to right, #f1f5f9 1px, transparent 1px); background-size: 8.333% 100%; }
        .gantt-today { position: absolute; top: 0; bottom: 0; width: 2px; background: #ef4444; opacity: .8; pointer-events: none; z-index: 3; }
        .gantt-today::before { content: ''; position: absolute; top: 0; left: -3px; width: 8px; height: 8px; border-radius: 50%; background: #ef4444; }
        .gantt-track-head { display: flex; align-items: center; min-height: 38px; }
        .gantt-month { font-size: 11px; color: #475569; border-left: 1px solid #e2e8f0; padding: 4px 6px; }
        .gantt-bar { position: absolute; top: 14px; height: 26px; border-radius: 6px; color: #fff; font-size: 10px; line-height: 26px; padding: 0 8px; overflow: hidden; white-space: nowrap; box-shadow: 0 1px 2px rgba(15, 23, 42, .18); }
        .gantt-bar-phase { background: #1e3a5f; }
        .gantt-bar-phase.phase-belum_mulai { background: #94a3b8; }
        .gantt-bar-phase.phase-berjalan { background: #1d4ed8; }
        .gantt-bar-phase.phase-selesai { background: #15803d; }
        .gantt-bar-phase.phase-tertunda { background: #b91c1c; }
        .gantt-bar-phase.is-critical { box-shadow: 0 0 0 2px #b91c1c; }
        .gantt-bar-baseline { top: 4px; height: 8px; background: #cbd5e1; border-radius: 3px; box-shadow: none; }
        .gantt-bar-phase[data-phase-drag] { cursor: ew-resize; }
        .gantt-bar-phase.dragging { opacity: .7; }
        .gantt-drag-hint { font-size: 11px; color: #64748b; }
        .gantt-bar-issue.priority-low { background: #64748b; }
        .gantt-bar-issue.priority-medium { background: #0f766e; }
        .gantt-bar-issue.priority-high { background: #c2410c; }
        .gantt-bar-issue.priority-blocker { background: #991b1b; }
        .gantt-bar-issue.status-siap_uji { outline: 2px solid #1d4ed8; }
        .gantt-bar-issue.status-selesai, .gantt-bar-issue.status-ditutup { opacity: .65; }
        .legend { display: flex; flex-wrap: wrap; gap: 14px; margin-top: 12px; font-size: 12px; color: #475569; }
        .legend-item { display: inline-flex; align-items: center; gap: 6px; }
        .legend-dot { width: 12px; height: 12px; border-radius: 3px; display: inline-block; background: #94a3b8; }
        .legend-dot.phase-belum_mulai { background: #94a3b8; }
        .legend-dot.phase-berjalan { background: #1d4ed8; }
        .legend-dot.phase-selesai { background: #15803d; }
        .legend-dot.phase-tertunda { background: #b91c1c; }
        .legend-dot.priority-low { background: #64748b; }
        .legend-dot.legend-baseline { background: #cbd5e1; }
        .legend-dot.legend-critical { background: #b91c1c; }
        .legend-dot.priority-medium { background: #0f766e; }
        .legend-dot.priority-high { background: #c2410c; }
        .legend-dot.priority-blocker { background: #991b1b; }
        .progress-track { height: 8px; background: #e2e8f0; border-radius: 999px; overflow: hidden; }
        .progress-bar { height: 100%; background: #15803d; }
        .gantt-compact .gantt-row { min-height: 34px; }
        .gantt-compact .gantt-track { min-height: 34px; }
        .gantt-compact .gantt-bar { top: 6px; height: 20px; line-height: 20px; }
        .gantt-compact .gantt-label .cell-sub { display: none; }
        @media (max-width: 900px) {
            .gantt-label { width: 180px; flex-basis: 180px; }
        }
    </style>
@endpush

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var card = document.getElementById('phaseEditCard');
            var form = document.getElementById('phaseEditForm');

            if (card && form) {
                document.querySelectorAll('[data-phase-edit]').forEach(function (button) {
                    button.addEventListener('click', function () {
                        var data = JSON.parse(button.getAttribute('data-phase-edit'));

                        form.action = '{{ route('projects.phases.update', [$project, ':phase']) }}'.replace(':phase', data.id);
                        form.querySelector('#edit_phase_name').value = data.name || '';
                        form.querySelector('#edit_phase_start').value = data.start_date || '';
                        form.querySelector('#edit_phase_end').value = data.end_date || '';
                        form.querySelector('#edit_phase_mandays').value = data.mandays || 0;
                        form.querySelector('#edit_phase_status').value = data.status || 'belum_mulai';
                        form.querySelector('#edit_phase_baseline_start').value = data.baseline_start_date || '';
                        form.querySelector('#edit_phase_baseline_end').value = data.baseline_end_date || '';
                        form.querySelector('#edit_phase_notes').value = data.notes || '';

                        card.style.display = '';
                        card.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    });
                });

                var cancel = document.getElementById('phaseEditCancel');

                if (cancel) {
                    cancel.addEventListener('click', function () {
                        card.style.display = 'none';
                    });
                }
            }

            // Seret batang fase untuk menggeser tanggal rencana.
            var totalDays = {{ $timeline->totalDays }};
            var dragging = null;

            function parseDate(value) {
                var parts = value.split('-');
                return new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
            }

            function formatDate(date) {
                var month = String(date.getMonth() + 1).padStart(2, '0');
                var day = String(date.getDate()).padStart(2, '0');
                return date.getFullYear() + '-' + month + '-' + day;
            }

            function shiftDays(value, days) {
                var date = parseDate(value);
                date.setDate(date.getDate() + days);
                return formatDate(date);
            }

            document.querySelectorAll('[data-phase-drag]').forEach(function (bar) {
                bar.addEventListener('mousedown', function (event) {
                    event.preventDefault();
                    dragging = {
                        bar: bar,
                        startX: event.clientX,
                        start: bar.getAttribute('data-start'),
                        end: bar.getAttribute('data-end'),
                        left: parseFloat(bar.style.left) || 0,
                        width: parseFloat(bar.style.width) || 0,
                        moved: false
                    };

                    bar.classList.add('dragging');
                });
            });

            document.addEventListener('mousemove', function (event) {
                if (! dragging) {
                    return;
                }

                var track = dragging.bar.parentElement;
                var pixelsPerDay = track.clientWidth / totalDays;

                if (! pixelsPerDay) {
                    return;
                }

                var delta = Math.round((event.clientX - dragging.startX) / pixelsPerDay);

                if (delta === 0) {
                    return;
                }

                dragging.moved = true;
                dragging.delta = delta;

                dragging.bar.style.left = Math.max(0, dragging.left + (delta / totalDays) * 100) + '%';
            });

            document.addEventListener('mouseup', function () {
                if (! dragging) {
                    return;
                }

                var current = dragging;
                dragging = null;

                current.bar.classList.remove('dragging');

                if (! current.moved || ! current.delta) {
                    return;
                }

                var payload = {
                    name: current.bar.getAttribute('data-name'),
                    start_date: shiftDays(current.start, current.delta),
                    end_date: shiftDays(current.end, current.delta),
                    mandays: current.bar.getAttribute('data-mandays'),
                    status: current.bar.getAttribute('data-status')
                };

                fetch(current.bar.getAttribute('data-url'), {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    },
                    body: JSON.stringify(payload)
                }).then(function (response) {
                    if (response.ok) {
                        window.location.reload();
                    } else {
                        alert('Tanggal fase gagal diperbarui.');
                    }
                }).catch(function () {
                    alert('Tanggal fase gagal diperbarui.');
                });
            });
        });
    </script>
@endpush
