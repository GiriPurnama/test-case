<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Kartu Test Case - {{ $testCase->test_id }}</title>
    <style>
        @page { margin: 14mm; }

        * { box-sizing: border-box; }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 10px;
            color: #1f2937;
            margin: 0;
        }

        h1 { font-size: 16px; margin: 0 0 2px; color: #1e3a5f; }
        h2 { font-size: 11px; margin: 14px 0 5px; color: #1e3a5f; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px; }

        .header { border-bottom: 2px solid #1e3a5f; padding-bottom: 8px; margin-bottom: 10px; }
        .subtitle { font-size: 11px; color: #475569; margin: 0; }

        .meta { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        .meta td { padding: 3px 6px; border: 1px solid #cbd5e1; vertical-align: top; }
        .meta .label { background: #f1f5f9; color: #475569; width: 130px; font-weight: bold; }

        .block { border: 1px solid #cbd5e1; padding: 6px 8px; white-space: pre-line; line-height: 1.5; }

        .checklist { width: 100%; border-collapse: collapse; margin-top: 4px; }
        .checklist th { background: #1e3a5f; color: #fff; font-size: 9px; text-align: left; padding: 4px 6px; border: 1px solid #1e3a5f; }
        .checklist td { border: 1px solid #cbd5e1; padding: 6px; vertical-align: top; }
        .box { width: 14px; height: 14px; border: 1px solid #94a3b8; display: inline-block; }

        .footer { margin-top: 14px; border-top: 1px solid #cbd5e1; padding-top: 8px; font-size: 9px; color: #64748b; }
        .sign { display: flex; gap: 24px; margin-top: 24px; font-size: 9px; }
        .sign div { flex: 1; text-align: center; }
        .sign .space { height: 44px; }

        @media print {
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom:12px;">
        <button onclick="window.print()" style="padding:8px 14px;border-radius:6px;border:1px solid #1e3a5f;background:#1e3a5f;color:#fff;cursor:pointer;">Cetak Kartu</button>
        <a href="{{ route('test-cases.show', $testCase) }}" style="margin-left:8px;font-size:12px;color:#1e3a5f;">Kembali ke detail</a>
    </div>

    <div class="header">
        <h1>{{ $testCase->test_id ?: 'Test Case #'.$testCase->id }}</h1>
        <p class="subtitle">{{ $testCase->function_name ?: $testCase->module }} · {{ $testCase->module }} · {{ $testCase->project?->name ?? 'Tanpa proyek' }}</p>
    </div>

    <table class="meta">
        <tr>
            <td class="label">No</td>
            <td>{{ $testCase->no ?? '-' }}</td>
            <td class="label">Jenis Test</td>
            <td>{{ $testCase->type }}</td>
        </tr>
        <tr>
            <td class="label">Kode Fitur</td>
            <td>{{ $testCase->feature_code ?: '-' }}</td>
            <td class="label">Ref. BRD / UAT</td>
            <td>{{ $testCase->reference ?: '-' }}</td>
        </tr>
        <tr>
            <td class="label">Hasil Terakhir</td>
            <td>{{ $testCase->result }}</td>
            <td class="label">Tanggal Uji</td>
            <td>{{ $testCase->test_date?->format('d/m/Y') ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Tester</td>
            <td>{{ $testCase->tester_name ?: '-' }}</td>
            <td class="label">Requirement</td>
            <td>{{ $testCase->requirements->pluck('code')->implode(', ') ?: '-' }}</td>
        </tr>
        <tr>
            <td class="label">Tag</td>
            <td colspan="3">{{ $testCase->tags->pluck('name')->implode(', ') ?: '-' }}</td>
        </tr>
    </table>

    <h2>Script Test (Skenario Uji)</h2>
    <div class="block">{{ $testCase->script_test ?: '-' }}</div>

    <h2>Procedure Test</h2>
    <div class="block">{{ $testCase->procedure_test ?: '-' }}</div>

    <h2>Expected Result</h2>
    <div class="block">{{ $testCase->expected_result ?: '-' }}</div>

    @if ($testCase->steps->isNotEmpty())
        <h2>Langkah Eksekusi</h2>
        <table class="checklist">
            <thead>
                <tr>
                    <th scope="col" style="width:26px">#</th>
                    <th scope="col" style="width:46px">Lulus</th>
                    <th scope="col">Langkah</th>
                    <th scope="col">Hasil yang Diharapkan</th>
                    <th scope="col" style="width:110px">Catatan</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($testCase->steps as $step)
                    <tr>
                        <td>{{ $step->position }}</td>
                        <td style="text-align:center"><span class="box"></span></td>
                        <td>{{ $step->step }}</td>
                        <td>{{ $step->expected ?: '-' }}</td>
                        <td></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Test Explain (Catatan / Aktual Hasil)</h2>
    <div class="block" style="min-height:48px;">{{ $testCase->actual_result ?: '' }}</div>

    <div class="sign">
        <div>Tester<div class="space"></div>{{ $testCase->tester_name ?: '..............................' }}</div>
        <div>Reviewer<div class="space"></div>..............................</div>
        <div>Approver<div class="space"></div>..............................</div>
    </div>

    <div class="footer">
        Dicetak dari TestFlow UAT · {{ now()->format('d/m/Y H:i') }} · Halaman {{ $testCase->id }}
    </div>
</body>
</html>
