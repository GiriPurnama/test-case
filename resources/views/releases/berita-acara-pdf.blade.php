<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Berita Acara UAT</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #0f172a; }
        h1 { font-size: 16px; text-align: center; margin: 0 0 2px; }
        h2 { font-size: 11.5px; margin: 14px 0 6px; }
        .sub { text-align: center; color: #475569; font-size: 9px; margin-bottom: 14px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: 5px 6px; vertical-align: top; text-align: left; }
        th { background: #e2e8f0; font-size: 9px; }
        .kv td { border: none; padding: 2px 4px; }
        .kv td:first-child { width: 28%; color: #475569; }
        .stats td { text-align: center; }
        .stats .num { font-size: 14px; font-weight: bold; }
        .sign { margin-top: 28px; width: 100%; }
        .sign td { border: none; text-align: center; padding: 4px; width: 33%; }
        .sign .line { margin-top: 48px; border-top: 1px solid #0f172a; padding-top: 4px; }
        .badge-ok { color: #166534; font-weight: bold; }
        .badge-bad { color: #991b1b; font-weight: bold; }
    </style>
</head>
<body>
    <h1>BERITA ACARA USER ACCEPTANCE TESTING (UAT)</h1>
    <div class="sub">Nomor: {{ $number }} · Dicetak {{ $generatedAt->format('d/m/Y H:i') }}</div>

    <table class="kv">
        <tr><td>Proyek / Aplikasi</td><td>: {{ $release->project?->name ?? '—' }}@if ($release->project?->application_name) ({{ $release->project->application_name }})@endif</td></tr>
        <tr><td>Rilis</td><td>: {{ $release->name }}</td></tr>
        <tr><td>Versi / Build</td><td>: {{ $release->version ?: '—' }}</td></tr>
        <tr><td>Environment</td><td>: {{ $release->environment ?: '—' }}</td></tr>
        <tr><td>Tanggal Rilis</td><td>: {{ $release->released_at?->format('d/m/Y H:i') ?? '—' }}</td></tr>
        <tr><td>Status Gate</td><td>: @if ($gate['ready'] ?? false)<span class="badge-ok">Terpenuhi</span>@else<span class="badge-bad">Ada blocker</span>@endif</td></tr>
    </table>

    <h2>Ringkasan Hasil Pengujian</h2>
    <table class="stats">
        <tr>
            <th>Total Test Case</th>
            <th>Passed</th>
            <th>Failed</th>
            <th>Blocked</th>
            <th>Belum Diuji</th>
        </tr>
        <tr>
            <td class="num">{{ $counts['total'] }}</td>
            <td class="num">{{ $counts['passed'] }}</td>
            <td class="num">{{ $counts['failed'] }}</td>
            <td class="num">{{ $counts['blocked'] }}</td>
            <td class="num">{{ $counts['not_run'] }}</td>
        </tr>
    </table>

    <h2>Ringkasan Temuan ({{ $findings->count() }} total, {{ $openFindings->count() }} terbuka)</h2>
    <table>
        <thead>
            <tr>
                <th style="width:5%">No</th>
                <th style="width:32%">Judul</th>
                <th style="width:9%">Severity</th>
                <th style="width:11%">Prioritas</th>
                <th style="width:11%">Status</th>
                <th style="width:12%">PIC</th>
                <th style="width:10%">Target</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($findings as $index => $finding)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $finding->title }}</td>
                    <td>{{ $finding->severityLabel() }}</td>
                    <td>{{ $finding->priorityLabel() }}</td>
                    <td>{{ $finding->statusLabel() }}</td>
                    <td>{{ $finding->assignee?->name ?? '—' }}</td>
                    <td>{{ $finding->due_date?->format('d/m/Y') ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7">Tidak ada temuan pada proyek ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if (! empty($gate['blockers']))
        <h2>Catatan Blocker</h2>
        <ul>
            @foreach ($gate['blockers'] as $blocker)
                <li>{{ $blocker }}</li>
            @endforeach
        </ul>
    @endif

    <p style="margin-top:14px">
        Berdasarkan hasil pengujian di atas, rilis {{ $release->name }} {{ $gate['ready'] ?? false ? 'dinyatakan memenuhi kriteria penerimaan UAT' : 'dicatat masih memiliki blocker yang perlu ditindaklanjuti' }}.
    </p>

    <table class="sign">
        <tr>
            @foreach (array_slice(array_values($signatories), 0, 3) as $signatory)
                <td>
                    <div>{{ $signatory['role'] ?? 'Penandatangan' }}</div>
                    <div class="line">{{ $signatory['name'] ?? '—' }}</div>
                </td>
            @endforeach
        </tr>
    </table>
</body>
</html>
