<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Gantt Chart {{ $project->name }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8px; color: #1e293b; }
        h1 { font-size: 14px; margin: 0 0 2px 0; }
        .muted { color: #64748b; }
        .meta { margin-bottom: 10px; }
        .cards { width: 100%; margin-bottom: 10px; }
        .card-box { width: 16%; display: inline-block; border: 1px solid #e2e8f0; padding: 5px 6px; margin-right: 1%; }
        .card-box .label { font-size: 7px; color: #64748b; text-transform: uppercase; }
        .card-box .value { font-size: 12px; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        th { background: #1e3a5f; color: #ffffff; text-align: left; padding: 4px 5px; font-size: 7.5px; }
        td { border: 1px solid #e2e8f0; padding: 4px 5px; vertical-align: top; }
        .timeline-row { border-bottom: 1px solid #f1f5f9; }
        .timeline-label { width: 150px; display: inline-block; vertical-align: top; padding: 3px 0; }
        .timeline-track { width: 560px; display: inline-block; position: relative; height: 16px; vertical-align: top; background-color: #f8fafc; }
        .bar { position: absolute; top: 2px; height: 12px; border-radius: 2px; color: #fff; font-size: 6.5px; line-height: 12px; padding: 0 3px; }
        .bar-phase { background: #1e3a5f; }
        .bar-phase.phase-belum_mulai { background: #94a3b8; }
        .bar-phase.phase-berjalan { background: #1d4ed8; }
        .bar-phase.phase-selesai { background: #15803d; }
        .bar-phase.phase-tertunda { background: #b91c1c; }
        .bar-baseline { background: #cbd5e1; height: 4px; top: 0; }
        .bar-issue.priority-low { background: #64748b; }
        .bar-issue.priority-medium { background: #0f766e; }
        .bar-issue.priority-high { background: #c2410c; }
        .bar-issue.priority-blocker { background: #991b1b; }
        .months { margin-bottom: 4px; }
        .month { display: inline-block; font-size: 6.5px; color: #475569; border-left: 1px solid #e2e8f0; padding-left: 2px; }
        .legend span { margin-right: 8px; }
        .dot { display: inline-block; width: 7px; height: 7px; }
    </style>
</head>
<body>
    <h1>Gantt Chart · {{ $project->name }}</h1>
    <div class="meta muted">
        {{ $project->application_name ?: '—' }} ·
        Work Order {{ $project->work_order ?: '—' }} ·
        Periode {{ $timeline->start->format('d/m/Y') }} - {{ $timeline->end->format('d/m/Y') }} ({{ $timeline->totalDays }} hari) ·
        Dibuat {{ $generatedAt->format('d/m/Y H:i') }}
    </div>

    <div class="cards">
        <div class="card-box"><div class="label">Total Fase</div><div class="value">{{ $stats['phases'] }}</div></div>
        <div class="card-box"><div class="label">Fase Selesai</div><div class="value">{{ $stats['completed_phases'] }}</div></div>
        <div class="card-box"><div class="label">Jalur Kritis</div><div class="value">{{ $stats['critical_phases'] }}</div></div>
        <div class="card-box"><div class="label">Mandays Fase</div><div class="value">{{ number_format($stats['phase_mandays'], 1, ',', '.') }}</div></div>
        <div class="card-box"><div class="label">Issue</div><div class="value">{{ $stats['issues'] }}</div></div>
        <div class="card-box"><div class="label">Siap Diuji</div><div class="value">{{ $stats['ready_issues'] }}</div></div>
    </div>

    <div class="months">
        @foreach ($timeline->months() as $month)
            <div class="month" style="width: {{ $month['width'] }}%">{{ $month['label'] }}</div>
        @endforeach
    </div>

    <div class="legend muted" style="margin-bottom:6px">
        <span><i class="dot" style="background:#94a3b8"></i> Belum Mulai</span>
        <span><i class="dot" style="background:#1d4ed8"></i> Berjalan</span>
        <span><i class="dot" style="background:#15803d"></i> Selesai</span>
        <span><i class="dot" style="background:#b91c1c"></i> Tertunda</span>
        <span><i class="dot" style="background:#cbd5e1"></i> Baseline</span>
        <span><i class="dot" style="background:#991b1b"></i> Bloker</span>
        <span><i class="dot" style="background:#c2410c"></i> High</span>
        <span><i class="dot" style="background:#0f766e"></i> Medium</span>
        <span><i class="dot" style="background:#64748b"></i> Low</span>
    </div>

    @foreach ($phaseRows as $row)
        <div class="timeline-row">
            <div class="timeline-label">
                {{ $row['phase']->name }}
                @if ($row['critical'])<strong> (kritis)</strong>@endif
                @if ($row['slipped'])<strong> (terlambat)</strong>@endif
                <div class="muted">{{ $row['label'] }} · {{ number_format($row['phase']->mandays, 1, ',', '.') }} md</div>
            </div>
            <div class="timeline-track">
                @if ($row['baseline'])
                    <div class="bar bar-baseline" style="left: {{ $row['baseline']['left'] }}%; width: {{ $row['baseline']['width'] }}%"></div>
                @endif
                <div class="bar bar-phase phase-{{ $row['phase']->status }}" style="left: {{ $row['left'] }}%; width: {{ $row['width'] }}%"></div>
            </div>
        </div>
    @endforeach

    @foreach ($issueRows as $row)
        <div class="timeline-row">
            <div class="timeline-label">
                {{ \Illuminate\Support\Str::limit($row['finding']->title, 45) }}
                <div class="muted">{{ $row['finding']->priorityLabel() }} · {{ $row['finding']->statusLabel() }}</div>
            </div>
            <div class="timeline-track">
                <div class="bar bar-issue priority-{{ $row['finding']->priority }}" style="left: {{ $row['left'] }}%; width: {{ $row['width'] }}%"></div>
            </div>
        </div>
    @endforeach

    <h2 style="font-size:10px;margin:12px 0 4px 0">Rincian Fase</h2>
    <table>
        <thead>
            <tr>
                <th scope="col" style="width:22%">Fase</th>
                <th scope="col" style="width:10%">Mulai</th>
                <th scope="col" style="width:10%">Selesai</th>
                <th scope="col" style="width:10%">Baseline</th>
                <th scope="col" style="width:7%">Durasi</th>
                <th scope="col" style="width:7%">Mandays</th>
                <th scope="col" style="width:9%">Status</th>
                <th scope="col" style="width:8%">Jalur</th>
                <th scope="col" style="width:17%">Catatan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($phaseRows as $row)
                <tr>
                    <td>{{ $row['phase']->name }}</td>
                    <td>{{ $row['phase']->start_date->format('d/m/Y') }}</td>
                    <td>{{ $row['phase']->end_date->format('d/m/Y') }}</td>
                    <td>{{ $row['baseline']['label'] ?? '—' }}</td>
                    <td>{{ $row['phase']->durationInDays() }} hari</td>
                    <td>{{ number_format($row['phase']->mandays, 1, ',', '.') }}</td>
                    <td>{{ $row['phase']->statusLabel() }}</td>
                    <td>{{ $row['critical'] ? 'Kritis' : '—' }}{{ $row['slipped'] ? ' / Terlambat' : '' }}</td>
                    <td>{{ $row['phase']->notes ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="9">Belum ada fase pada proyek ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2 style="font-size:10px;margin:12px 0 4px 0">Rincian Issue</h2>
    <table>
        <thead>
            <tr>
                <th scope="col" style="width:30%">Issue</th>
                <th scope="col" style="width:9%">Prioritas</th>
                <th scope="col" style="width:9%">Status</th>
                <th scope="col" style="width:13%">PIC</th>
                <th scope="col" style="width:10%">Target</th>
                <th scope="col" style="width:8%">Estimasi</th>
                <th scope="col" style="width:11%">Test Case</th>
                <th scope="col" style="width:10%">Dibuat</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($issueRows as $row)
                <tr>
                    <td>{{ $row['finding']->title }}</td>
                    <td>{{ $row['finding']->priorityLabel() }}</td>
                    <td>{{ $row['finding']->statusLabel() }}</td>
                    <td>{{ $row['finding']->assignee?->name ?? '—' }}</td>
                    <td>{{ $row['finding']->due_date?->format('d/m/Y') ?? '—' }}</td>
                    <td>{{ $row['finding']->estimated_mandays ? number_format($row['finding']->estimated_mandays, 1, ',', '.').' md' : '—' }}</td>
                    <td>{{ $row['finding']->testCase?->test_id ?: '—' }}</td>
                    <td>{{ $row['finding']->created_at?->format('d/m/Y') }}</td>
                </tr>
            @empty
                <tr><td colspan="8">Belum ada issue pada proyek ini.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
