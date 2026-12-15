<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $meta['title'] }}</title>
    <style>
        @page {
            margin: 16mm 14mm 18mm 14mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 9.5px;
            color: #1f2937;
            margin: 0;
        }

        h1, h2, h3 {
            color: #1e3a5f;
            margin: 0;
        }

        .cover {
            page-break-after: always;
        }

        .cover-band {
            background: #1e3a5f;
            color: #ffffff;
            padding: 34px 32px 30px;
            border-radius: 6px;
        }

        .cover-kicker {
            font-size: 10px;
            letter-spacing: 2px;
            color: #a9c1db;
            margin-bottom: 10px;
        }

        .cover-band h1 {
            color: #ffffff;
            font-size: 27px;
            line-height: 1.25;
            margin-bottom: 10px;
        }

        .cover-band .subtitle {
            font-size: 13px;
            color: #dbe7f5;
        }

        .accent {
            width: 46px;
            height: 3px;
            background: #f59e0b;
            margin: 20px 0 0;
        }

        .cover-meta {
            width: 100%;
            border-collapse: collapse;
            margin-top: 26px;
        }

        .cover-meta td {
            padding: 6px 0;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
        }

        .cover-meta .label {
            width: 130px;
            color: #64748b;
        }

        .cover-meta .value {
            font-weight: bold;
        }

        .qr-wrap {
            margin-top: 16px;
        }

        .qr-wrap .qr-caption {
            font-size: 8px;
            color: #64748b;
            margin-top: 6px;
        }

        table.qr {
            border-collapse: collapse;
            margin: 0;
        }

        table.qr td {
            width: 3px;
            height: 3px;
            padding: 0;
            border: 0;
            font-size: 0;
            line-height: 0;
        }

        table.qr td.on {
            background: #111827;
        }

        table.qr td.off {
            background: #ffffff;
        }

        .note {
            margin-top: 20px;
            font-size: 8px;
            color: #94a3b8;
            line-height: 1.6;
        }

        .toc {
            page-break-after: auto;
        }

        .toc h1 {
            font-size: 20px;
            border-bottom: 2px solid #1e3a5f;
            padding-bottom: 8px;
            margin-bottom: 14px;
        }

        .toc table {
            width: 100%;
            border-collapse: collapse;
        }

        .toc th {
            background: #f1f5f9;
            color: #475569;
            text-align: left;
            font-size: 8.5px;
            padding: 7px 8px;
            border: 1px solid #cbd5e1;
        }

        .toc td {
            padding: 7px 8px;
            border: 1px solid #e2e8f0;
            font-size: 9px;
        }

        .toc .center {
            text-align: center;
        }

        .step {
            page-break-before: always;
        }

        .findings {
            margin-top: 22px;
        }

        .findings h1 {
            font-size: 20px;
            border-bottom: 2px solid #1e3a5f;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }

        .findings h2 {
            font-size: 11px;
            margin: 16px 0 6px;
        }

        table.findings-table {
            width: 100%;
            border-collapse: collapse;
        }

        table.findings-table th {
            background: #1e3a5f;
            color: #ffffff;
            text-align: left;
            font-size: 8px;
            padding: 5px;
            border: 1px solid #1e3a5f;
        }

        table.findings-table td {
            border: 1px solid #cbd5e1;
            font-size: 8.5px;
            padding: 5px;
            vertical-align: top;
        }

        table.findings-table tr:nth-child(even) td {
            background: #f8fafc;
        }

        .step-top {
            border-bottom: 2px solid #1e3a5f;
            padding-bottom: 6px;
            margin-bottom: 10px;
        }

        .step-number {
            display: inline-block;
            background: #1e3a5f;
            color: #ffffff;
            font-size: 8.5px;
            font-weight: bold;
            padding: 3px 8px;
            border-radius: 3px;
            letter-spacing: 0.5px;
        }

        .step-module {
            float: right;
            color: #64748b;
            font-size: 8.5px;
            padding-top: 3px;
        }

        .step h1 {
            font-size: 16px;
            line-height: 1.35;
            margin: 9px 0 4px;
        }

        .step-meta {
            color: #64748b;
            font-size: 8.5px;
            margin-bottom: 12px;
        }

        .block h2 {
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #1e3a5f;
            margin: 12px 0 4px;
        }

        .block .body {
            font-size: 9.5px;
            line-height: 1.55;
            white-space: normal;
        }

        table.checklist {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
        }

        table.checklist th {
            background: #1e3a5f;
            color: #ffffff;
            font-size: 8px;
            text-align: left;
            padding: 4px;
            border: 1px solid #1e3a5f;
        }

        table.checklist td {
            border: 1px solid #cbd5e1;
            font-size: 8.5px;
            padding: 4px;
            vertical-align: top;
        }

        .shot {
            margin-top: 12px;
            text-align: center;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 6px;
            background: #f8fafc;
        }

        .shot img {
            display: block;
            margin: 0 auto;
        }

        .caption {
            text-align: center;
            color: #64748b;
            font-size: 8px;
            margin-top: 5px;
        }

        .empty {
            padding: 18px;
            text-align: center;
            color: #64748b;
            border: 1px dashed #cbd5e1;
            margin-top: 14px;
        }
    </style>
</head>
<body>
    <div class="cover">
        <div class="cover-band" style="background:{{ $meta['cover_color'] ?? '#1e3a5f' }}">
            @if (! empty($meta['logo_src']))
                <img src="{{ $meta['logo_src'] }}" alt="Logo" style="float:right;max-height:46px;max-width:140px">
            @endif
            <div class="cover-kicker">MANUAL GUIDE</div>
            <h1>{{ $meta['title'] }}</h1>
            <div class="subtitle">{{ $meta['subtitle'] }}</div>
            <div class="accent"></div>
        </div>

        <table class="cover-meta">
            <tr>
                <td class="label">Aplikasi</td>
                <td class="value">{{ $meta['application'] }}</td>
            </tr>
            <tr>
                <td class="label">Work Order</td>
                <td class="value">{{ $meta['work_order'] }}</td>
            </tr>
            <tr>
                <td class="label">Environment</td>
                <td class="value">{{ $meta['environment'] }}</td>
            </tr>
            <tr>
                <td class="label">Periode UAT</td>
                <td class="value">{{ $meta['period_label'] }}</td>
            </tr>
            <tr>
                <td class="label">Isi Panduan</td>
                <td class="value">{{ count($steps) }} langkah dari {{ $cases->count() }} test case</td>
            </tr>
            <tr>
                <td class="label">Disusun</td>
                <td class="value">{{ $meta['generated_at'] }} oleh {{ $meta['generated_by'] }}</td>
            </tr>
        </table>

        @if (! empty($meta['qr_matrix']))
            <div class="qr-wrap">
                <table class="qr">
                    @foreach ($meta['qr_matrix'] as $row)
                        <tr>
                            @foreach ($row as $cell)
                                <td class="{{ $cell ? 'on' : 'off' }}">&nbsp;</td>
                            @endforeach
                        </tr>
                    @endforeach
                </table>
                <div class="qr-caption">Pindai untuk membuka versi digital: {{ $meta['share_url'] }}</div>
            </div>
        @endif

        <p class="note">
            Dokumen ini dihasilkan otomatis dari aplikasi TestFlow UAT berdasarkan hasil pengujian dan screenshot
            yang dilampirkan pada setiap test case. Gunakan dokumen ini sebagai panduan operasional aplikasi.
        </p>
    </div>

    <div class="toc">
        <h1>Daftar Isi</h1>

        @if (empty($toc))
            <div class="empty">Tidak ada langkah pada panduan ini.</div>
        @else
            <table>
                <thead>
                    <tr>
                        <th scope="col">Modul</th>
                        <th scope="col" class="center" style="width:16%">Jumlah Test Case</th>
                        <th scope="col" class="center" style="width:14%">Jumlah Langkah</th>
                        <th scope="col" class="center" style="width:14%">Mulai Langkah</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($toc as $entry)
                        <tr>
                            <td>{{ $entry['module'] }}</td>
                            <td class="center">{{ $entry['cases'] }}</td>
                            <td class="center">{{ $entry['steps'] }}</td>
                            <td class="center">{{ $entry['first_step'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @if (($options['include_findings'] ?? true) && ! empty($findingSummary))
        <div class="findings">
            <h1>Ringkasan Temuan</h1>
            <div class="block">
                <div class="body">Catatan temuan pada test case yang termasuk dalam panduan ini. Temuan terbuka tetap perlu diselesaikan meskipun panduan sudah dapat digunakan.</div>
            </div>

            <h2>Rekap per Modul</h2>
            <table class="findings-table">
                <thead>
                    <tr>
                        <th scope="col" style="width:46%">Modul</th>
                        <th scope="col" style="width:18%">Total Temuan</th>
                        <th scope="col" style="width:18%">Terbuka</th>
                        <th scope="col" style="width:18%">Selesai</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($findingSummary as $entry)
                        <tr>
                            <td>{{ $entry['module'] }}</td>
                            <td>{{ $entry['total'] }}</td>
                            <td>{{ $entry['open'] }}</td>
                            <td>{{ $entry['selesai'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @php
                $openItems = collect($findingSummary)->flatMap(fn ($entry) => collect($entry['items'])
                    ->where('is_open', true)
                    ->map(fn ($item) => ['module' => $entry['module']] + $item));
            @endphp

            @if ($openItems->isNotEmpty())
                <h2>Temuan yang Masih Terbuka</h2>
                <table class="findings-table">
                    <thead>
                        <tr>
                            <th scope="col" style="width:22%">Modul</th>
                            <th scope="col" style="width:40%">Temuan</th>
                            <th scope="col" style="width:12%">Severity</th>
                            <th scope="col" style="width:12%">Status</th>
                            <th scope="col" style="width:14%">PIC / Target</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($openItems as $item)
                            <tr>
                                <td>{{ $item['module'] }}</td>
                                <td>{{ $item['title'] }}</td>
                                <td>{{ $item['severity'] }}</td>
                                <td>{{ $item['status'] }}</td>
                                <td>{{ $item['assignee'] }}{{ $item['due_date'] ? ' · '.$item['due_date'] : '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @endif

    @foreach ($steps as $step)
        @php
            $case = $step['case'];
            $title = $step['evidence']->guide_caption ?: trim((string) ($case->function_name ?: $case->script_test));
            $stepsText = trim((string) ($aiSteps[$case->id] ?? ($case->procedure_test ?: $case->script_test)));
        @endphp

        <div class="step">
            <div class="step-top">
                <span class="step-number">LANGKAH {{ $step['number'] }}</span>
                <span class="step-module">{{ $case->module ?: 'Tanpa Modul' }}</span>
            </div>

            <h1>{{ $title !== '' ? $title : 'Langkah Pengujian' }}</h1>

            <div class="step-meta">
                {{ $case->test_id }}
                @if ($case->tester_name)
                    · Tester: {{ $case->tester_name }}
                @endif
                @if ($case->test_date)
                    · {{ $case->test_date->format('d/m/Y') }}
                @endif
                · Gambar {{ $step['image_index'] }} dari {{ $step['image_count'] }}
            </div>

            @if ($stepsText !== '')
                <div class="block">
                    <h2>{{ $useAi ? 'Langkah Penggunaan' : 'Langkah Pengujian' }}</h2>
                    <div class="body">{!! nl2br(e($stepsText)) !!}</div>
                </div>
            @endif

            @if (($options['include_checklist'] ?? true) && ! empty($step['case_steps']))
                <div class="block">
                    <h2>Checklist Eksekusi</h2>
                    <table class="checklist">
                        <thead>
                            <tr>
                                <th scope="col" style="width:8%">#</th>
                                <th scope="col" style="width:52%">Langkah</th>
                                <th scope="col" style="width:28%">Hasil Diharapkan</th>
                                <th scope="col" style="width:12%">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($step['case_steps'] as $caseStep)
                                <tr>
                                    <td>{{ $caseStep['position'] }}</td>
                                    <td>{{ $caseStep['step'] }}</td>
                                    <td>{{ $caseStep['expected'] ?: '—' }}</td>
                                    <td>{{ $caseStep['status_label'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if (trim((string) $case->expected_result) !== '')
                <div class="block">
                    <h2>Hasil yang Diharapkan</h2>
                    <div class="body">{!! nl2br(e((string) $case->expected_result)) !!}</div>
                </div>
            @endif

            @if (($options['include_notes'] ?? true) && trim((string) $case->actual_result) !== '')
                <div class="block">
                    <h2>Catatan Pengujian</h2>
                    <div class="body">{!! nl2br(e((string) $case->actual_result)) !!}</div>
                </div>
            @endif

            <div class="shot">
                <img src="{{ $step['src'] }}" width="{{ $step['width'] }}" height="{{ $step['height'] }}" alt="Screenshot {{ $case->test_id }}">
            </div>
            <div class="caption">{{ $step['evidence']->original_name }}</div>
        </div>
    @endforeach
</body>
</html>
