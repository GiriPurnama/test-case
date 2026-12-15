<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Daftar Temuan UAT</title>
    <style>
        @page {
            margin: 16mm 12mm 18mm 12mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 8px;
            color: #1f2937;
            margin: 0;
        }

        h1 {
            font-size: 16px;
            margin: 0 0 2px;
            color: #1e3a5f;
            letter-spacing: 0.5px;
        }

        .subtitle {
            font-size: 9px;
            color: #475569;
            margin: 0;
        }

        .header {
            border-bottom: 2px solid #1e3a5f;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }

        .meta {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }

        .meta td {
            padding: 2px 0;
            vertical-align: top;
            font-size: 8px;
        }

        .meta .label {
            color: #64748b;
            width: 90px;
        }

        .meta .value {
            font-weight: bold;
        }

        .stats {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }

        .stats td {
            border: 1px solid #e2e8f0;
            padding: 5px 8px;
            width: 33%;
        }

        .stats .number {
            font-size: 14px;
            font-weight: bold;
            color: #1e3a5f;
        }

        table.data {
            width: 100%;
            border-collapse: collapse;
        }

        table.data th {
            background: #1e3a5f;
            color: #ffffff;
            text-align: left;
            font-size: 7.5px;
            padding: 4px;
            border: 1px solid #1e3a5f;
        }

        table.data td {
            border: 1px solid #cbd5e1;
            padding: 4px;
            font-size: 7.5px;
            vertical-align: top;
        }

        table.data tr:nth-child(even) td {
            background: #f8fafc;
        }

        .muted {
            color: #64748b;
        }

        .empty {
            padding: 20px;
            text-align: center;
            color: #64748b;
            border: 1px dashed #cbd5e1;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Daftar Temuan UAT</h1>
        <p class="subtitle">Tracking issue hasil pengujian</p>
    </div>

    <table class="meta">
        <tr>
            <td class="label">Filter</td>
            <td class="value">{{ $meta['filter_label'] }}</td>
        </tr>
        <tr>
            <td class="label">Diekspor</td>
            <td class="value">{{ $meta['exported_at'] }} oleh {{ $meta['exported_by'] }}</td>
        </tr>
    </table>

    <table class="stats">
        <tr>
            <td>
                <div class="number">{{ $stats['total'] }}</div>
                <div class="muted">Total temuan pada filter</div>
            </td>
            <td>
                <div class="number">{{ $stats['open'] }}</div>
                <div class="muted">Masih terbuka / diproses</div>
            </td>
            <td>
                <div class="number">{{ $stats['overdue'] }}</div>
                <div class="muted">Melewati target</div>
            </td>
        </tr>
    </table>

    @if ($findings->isEmpty())
        <div class="empty">Tidak ada temuan pada filter ini.</div>
    @else
        <table class="data">
            <thead>
                <tr>
                    <th scope="col" style="width:3%">No</th>
                    <th scope="col" style="width:17%">Judul Temuan</th>
                    <th scope="col" style="width:21%">Deskripsi</th>
                    <th scope="col" style="width:6%">Severity</th>
                    <th scope="col" style="width:6%">Prioritas</th>
                    <th scope="col" style="width:7%">Status</th>
                    <th scope="col" style="width:8%">Test Case</th>
                    <th scope="col" style="width:8%">PIC</th>
                    <th scope="col" style="width:7%">Target</th>
                    <th scope="col" style="width:6%">Sisa</th>
                    <th scope="col" style="width:5%">Est. (md)</th>
                    <th scope="col" style="width:6%">Dibuat</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($findings as $index => $finding)
                    <tr>
                        <td>{{ $index + 1 }}</td>
                        <td>{{ $finding->title }}</td>
                        <td>{{ $finding->description ?: '—' }}</td>
                        <td>{{ $finding->severityLabel() }}</td>
                        <td>{{ $finding->priorityLabel() }}</td>
                        <td>{{ $finding->statusLabel() }}</td>
                        <td>
                            {{ $finding->testCase?->test_id ?: ($finding->test_case_id ? 'TC-'.$finding->test_case_id : '—') }}
                            @if ($finding->testCase?->module)
                                <div class="muted">{{ $finding->testCase->module }}</div>
                            @endif
                        </td>
                        <td>{{ $finding->assignee?->name ?? '—' }}</td>
                        <td>{{ $finding->due_date?->format('d/m/Y') ?? '—' }}</td>
                        <td>
                            @if ($finding->isOpen() && $finding->remainingDays() !== null)
                                {{ $finding->remainingDays() >= 0 ? $finding->remainingDays().' hr' : 'terlambat '.-$finding->remainingDays().' hr' }}
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ $finding->estimated_mandays ? number_format($finding->estimated_mandays, 1, ',', '.') : '—' }}</td>
                        <td>{{ $finding->created_at?->format('d/m/Y') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
