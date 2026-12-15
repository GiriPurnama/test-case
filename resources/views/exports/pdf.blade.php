<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Hasil UAT</title>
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
            color: #1f2937;
        }

        .section-title {
            font-size: 10px;
            font-weight: bold;
            color: #1e3a5f;
            margin: 12px 0 5px;
            padding-bottom: 3px;
            border-bottom: 1px solid #cbd5e1;
        }

        .stats {
            width: 100%;
            border-collapse: separate;
            border-spacing: 4px 0;
            margin: 0 -4px;
        }

        .stats td {
            width: 16.66%;
            border: 1px solid #cbd5e1;
            border-radius: 3px;
            padding: 6px 4px;
            text-align: center;
            background: #f8fafc;
        }

        .stats .number {
            display: block;
            font-size: 14px;
            font-weight: bold;
            color: #1e3a5f;
        }

        .stats .caption {
            display: block;
            font-size: 7px;
            color: #64748b;
            margin-top: 1px;
        }

        .stats .passed .number { color: #15803d; }
        .stats .failed .number { color: #b91c1c; }
        .stats .blocked .number { color: #b45309; }

        table.data {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
        }

        table.data th {
            background: #1e3a5f;
            color: #ffffff;
            font-size: 7.5px;
            text-align: left;
            padding: 4px 4px;
            border: 1px solid #1e3a5f;
        }

        table.data td {
            font-size: 7.5px;
            padding: 3px 4px;
            border: 1px solid #cbd5e1;
            vertical-align: top;
        }

        table.data tbody tr:nth-child(even) td {
            background: #f8fafc;
        }

        table.data thead {
            display: table-header-group;
        }

        table.data tr {
            page-break-inside: avoid;
        }

        .center { text-align: center; }
        .nowrap { white-space: nowrap; }

        .badge {
            display: inline-block;
            padding: 1px 4px;
            border-radius: 2px;
            font-size: 7px;
            font-weight: bold;
        }

        .badge-passed { background: #dcfce7; color: #15803d; }
        .badge-failed { background: #fee2e2; color: #b91c1c; }
        .badge-blocked { background: #fef3c7; color: #b45309; }
        .badge-not-run { background: #e2e8f0; color: #475569; }

        .empty {
            padding: 14px;
            text-align: center;
            color: #64748b;
            border: 1px dashed #cbd5e1;
        }

        .footer-note {
            margin-top: 10px;
            font-size: 7px;
            color: #94a3b8;
        }

        .signoff-page {
            page-break-before: always;
        }

        .signoff-page h1 {
            font-size: 15px;
            margin-bottom: 2px;
        }

        .signoff-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 28px;
        }

        .signoff-table td {
            width: 33.33%;
            text-align: center;
            vertical-align: top;
            padding: 0 14px;
        }

        .signoff-role {
            font-size: 8px;
            font-weight: bold;
            color: #1e3a5f;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        .signoff-space {
            height: 95px;
        }

        .signoff-line {
            border-top: 1px solid #1f2937;
            margin: 0 8px;
        }

        .signoff-name {
            font-size: 9px;
            font-weight: bold;
            padding-top: 5px;
        }

        .signoff-position {
            font-size: 7.5px;
            color: #475569;
            padding-top: 2px;
        }

        .signoff-date {
            font-size: 7.5px;
            color: #64748b;
            padding-top: 2px;
        }
    </style>
</head>
<body>
    <div class="header" style="border-bottom-color:{{ $meta['cover_color'] ?? '#1e3a5f' }}">
        @if (! empty($meta['logo_src']))
            <img src="{{ $meta['logo_src'] }}" alt="Logo" style="float:right;max-height:42px;max-width:120px">
        @endif
        <h1 style="color:{{ $meta['cover_color'] ?? '#1e3a5f' }}">LAPORAN HASIL UAT</h1>
        <p class="subtitle">{{ $meta['application'] }}</p>
    </div>

    <table class="meta">
        <tr>
            <td class="label">Periode</td>
            <td class="value">{{ str_replace(['·', '–'], ['|', '-'], $meta['period_label']) }}</td>
            <td class="label">Work Order</td>
            <td class="value">{{ $meta['work_order'] }}</td>
        </tr>
        <tr>
            <td class="label">Rentang Tanggal</td>
            <td class="value">{{ $range->dateLabel() }}</td>
            <td class="label">Environment</td>
            <td class="value">{{ $meta['environment'] }}</td>
        </tr>
        <tr>
            <td class="label">Diekspor</td>
            <td class="value">{{ $meta['exported_at'] }}</td>
            <td class="label">Oleh</td>
            <td class="value">{{ $meta['exported_by'] }}</td>
        </tr>
    </table>

    <div class="section-title">Ringkasan Hasil</div>
    <table class="stats">
        <tr>
            <td>
                <span class="number">{{ number_format($summary->total(), 0, ',', '.') }}</span>
                <span class="caption">Total Test Case</span>
            </td>
            <td class="passed">
                <span class="number">{{ $summary->count(\App\Models\TestCase::RESULT_PASSED) }}</span>
                <span class="caption">Passed</span>
            </td>
            <td class="failed">
                <span class="number">{{ $summary->count(\App\Models\TestCase::RESULT_FAILED) }}</span>
                <span class="caption">Failed</span>
            </td>
            <td class="blocked">
                <span class="number">{{ $summary->count(\App\Models\TestCase::RESULT_BLOCKED) }}</span>
                <span class="caption">Blocked</span>
            </td>
            <td>
                <span class="number">{{ $summary->count(\App\Models\TestCase::RESULT_NOT_RUN) }}</span>
                <span class="caption">Belum Diuji</span>
            </td>
            <td>
                <span class="number">{{ number_format($summary->passRate(), 1, ',', '.') }}%</span>
                <span class="caption">Pass Rate</span>
            </td>
        </tr>
    </table>

    <div class="section-title">Ringkasan per Modul</div>
    <table class="data">
        <thead>
            <tr>
                <th scope="col">Modul</th>
                <th scope="col" class="center" style="width:8%">Total</th>
                <th scope="col" class="center" style="width:8%">Passed</th>
                <th scope="col" class="center" style="width:8%">Failed</th>
                <th scope="col" class="center" style="width:8%">Blocked</th>
                <th scope="col" class="center" style="width:10%">Belum Diuji</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($summary->byModule() as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    <td class="center">{{ $row['total'] }}</td>
                    <td class="center">{{ $row['passed'] }}</td>
                    <td class="center">{{ $row['failed'] }}</td>
                    <td class="center">{{ $row['blocked'] }}</td>
                    <td class="center">{{ $row['not_run'] }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="center">Tidak ada data pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-title">Ringkasan per Jenis Test</div>
    <table class="data">
        <thead>
            <tr>
                <th scope="col">Jenis Test</th>
                <th scope="col" class="center" style="width:8%">Total</th>
                <th scope="col" class="center" style="width:8%">Passed</th>
                <th scope="col" class="center" style="width:8%">Failed</th>
                <th scope="col" class="center" style="width:8%">Blocked</th>
                <th scope="col" class="center" style="width:10%">Belum Diuji</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($summary->byType() as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    <td class="center">{{ $row['total'] }}</td>
                    <td class="center">{{ $row['passed'] }}</td>
                    <td class="center">{{ $row['failed'] }}</td>
                    <td class="center">{{ $row['blocked'] }}</td>
                    <td class="center">{{ $row['not_run'] }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="center">Tidak ada data pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if (! empty($approvals) && $approvals->isNotEmpty())
        <div class="section-title">Persetujuan Modul</div>
        <table class="data">
            <thead>
                <tr>
                    <th scope="col" style="width:22%">Modul</th>
                    <th scope="col" style="width:20%">Proyek</th>
                    <th scope="col" style="width:22%">Penyetuju</th>
                    <th scope="col" style="width:14%">Jabatan</th>
                    <th scope="col" style="width:12%">Status</th>
                    <th scope="col" style="width:10%">Tanggal</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($approvals as $approval)
                    <tr>
                        <td>{{ $approval->module }}</td>
                        <td>{{ $approval->project?->name ?? '-' }}</td>
                        <td>{{ $approval->approver_name ?: '-' }}</td>
                        <td>{{ $approval->approver_position ?: '-' }}</td>
                        <td class="center">{{ $approval->statusLabel() }}</td>
                        <td class="center">{{ $approval->approved_at?->format('d/m/Y') ?: '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="section-title">Detail Hasil Test Case</div>
    <table class="data">
        <thead>
            <tr>
                <th scope="col" class="center" style="width:4%">No</th>
                <th scope="col" style="width:13%">Modul</th>
                <th scope="col" style="width:8%">Test ID</th>
                <th scope="col" style="width:22%">Skenario Uji</th>
                <th scope="col" style="width:20%">Hasil yang Diharapkan</th>
                <th scope="col" style="width:9%">Hasil</th>
                <th scope="col" style="width:13%">Catatan / Aktual</th>
                <th scope="col" style="width:7%">Tester</th>
                <th scope="col" style="width:6%">Tanggal</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($cases as $index => $case)
                <tr>
                    <td class="center">{{ $case->no ?? $index + 1 }}</td>
                    <td>{{ $case->module }}</td>
                    <td class="nowrap">{{ $case->test_id }}</td>
                    <td>{{ $case->script_test }}</td>
                    <td>{{ $case->expected_result }}</td>
                    <td class="center nowrap">
                        @php
                            $badge = match ($case->result) {
                                \App\Models\TestCase::RESULT_PASSED => 'badge-passed',
                                \App\Models\TestCase::RESULT_FAILED => 'badge-failed',
                                \App\Models\TestCase::RESULT_BLOCKED => 'badge-blocked',
                                default => 'badge-not-run',
                            };
                        @endphp
                        <span class="badge {{ $badge }}">{{ $case->result }}</span>
                    </td>
                    <td>{{ $case->actual_result }}</td>
                    <td>{{ $case->tester_name }}</td>
                    <td class="center nowrap">{{ $case->test_date?->format('d/m/Y') }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="center">Tidak ada test case pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($includeEvidence)
        <div style="page-break-before: always;">
            <div class="section-title" style="margin-top:0">Daftar Evidence / Lampiran</div>
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col" class="center" style="width:5%">No</th>
                        <th scope="col" style="width:14%">Test ID</th>
                        <th scope="col" style="width:22%">Skenario Uji</th>
                        <th scope="col" style="width:15%">Tester</th>
                        <th scope="col" style="width:9%">Tanggal</th>
                        <th scope="col">Evidence / Lampiran</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $evidenceCases = $cases->filter(fn ($case) => $case->evidence || $case->evidences->isNotEmpty())->values();
                    @endphp
                    @forelse ($evidenceCases as $index => $case)
                        <tr>
                            <td class="center">{{ $index + 1 }}</td>
                            <td class="nowrap">{{ $case->test_id }}</td>
                            <td>{{ \Illuminate\Support\Str::limit((string) $case->script_test, 120) }}</td>
                            <td>{{ $case->tester_name }}</td>
                            <td class="center nowrap">{{ $case->test_date?->format('d/m/Y') }}</td>
                            <td>
                                @if ($case->evidence)
                                    {{ \Illuminate\Support\Str::limit((string) $case->evidence, 100) }}
                                @endif
                                @if ($case->evidences->isNotEmpty())
                                    <div>{{ $case->evidences->pluck('original_name')->implode(', ') }}</div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="center">Tidak ada evidence pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    @if ($signoff)
        <div class="signoff-page">
            <div class="header">
                <h1>LEMBAR PENGESAHAN</h1>
                <p class="subtitle">Laporan Hasil UAT — {{ $meta['application'] }}</p>
            </div>

            <table class="meta">
                <tr>
                    <td class="label">Periode</td>
                    <td class="value">{{ str_replace(['·', '–'], ['|', '-'], $meta['period_label']) }}</td>
                    <td class="label">Work Order</td>
                    <td class="value">{{ $meta['work_order'] }}</td>
                </tr>
                <tr>
                    <td class="label">Environment</td>
                    <td class="value">{{ $meta['environment'] }}</td>
                    <td class="label">Total Test Case</td>
                    <td class="value">{{ number_format($summary->total(), 0, ',', '.') }}</td>
                </tr>
            </table>

            <p style="font-size:8.5px;line-height:1.6;margin-top:10px">
                Laporan hasil pengujian UAT periode <strong>{{ str_replace(['·', '–'], ['|', '-'], $meta['period_label']) }}</strong>
                untuk aplikasi <strong>{{ $meta['application'] }}</strong> telah disusun, diuji, dan disetujui
                oleh pihak-pihak di bawah ini.
            </p>

            <table class="signoff-table">
                <tr>
                    @foreach ($signoff as $signer)
                        <td>
                            <div class="signoff-role">{{ $signer['role'] }}</div>
                            <div class="signoff-space"></div>
                            <div class="signoff-line"></div>
                            <div class="signoff-name">{{ $signer['name'] ?: '................................' }}</div>
                            <div class="signoff-position">{{ $signer['position'] ?: '................................' }}</div>
                            <div class="signoff-date">Tanggal: {{ $meta['exported_at'] }}</div>
                        </td>
                    @endforeach
                </tr>
            </table>

            <p class="footer-note">
                Lembar pengesahan ini merupakan bagian tidak terpisahkan dari laporan hasil UAT yang dihasilkan
                aplikasi pada {{ $meta['exported_at'] }}.
            </p>
        </div>
    @endif

    <p class="footer-note">
        Laporan dibuat otomatis oleh aplikasi UAT pada {{ $meta['exported_at'] }}.
        Total {{ number_format($summary->total(), 0, ',', '.') }} test case ditampilkan.
    </p>
</body>
</html>
