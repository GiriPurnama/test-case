<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekap UAT Harian</title>
</head>
<body style="margin:0;padding:24px;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    @php
        $total = $cases->count();
        $passed = $cases->where('result', \App\Models\TestCase::RESULT_PASSED)->count();
        $failed = $cases->where('result', \App\Models\TestCase::RESULT_FAILED)->count();
        $blocked = $cases->where('result', \App\Models\TestCase::RESULT_BLOCKED)->count();
        $notRun = $cases->where('result', \App\Models\TestCase::RESULT_NOT_RUN)->count();
        $executed = $passed + $failed + $blocked;
        $passRate = $executed > 0 ? round($passed / $executed * 100, 1) : 0;
        $failedCases = $cases->where('result', \App\Models\TestCase::RESULT_FAILED);
    @endphp

    <div style="max-width:640px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
        <div style="background:#1e3a5f;color:#ffffff;padding:20px 24px;">
            <div style="font-size:12px;letter-spacing:1px;text-transform:uppercase;opacity:.75;">TestFlow UAT</div>
            <h1 style="margin:6px 0 2px;font-size:20px;">Rekap Hasil UAT Harian</h1>
            <div style="font-size:13px;opacity:.85;">{{ $date->translatedFormat('l, d F Y') }}</div>
        </div>

        <div style="padding:20px 24px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;border-spacing:6px 0;">
                <tr>
                    <td style="border:1px solid #e2e8f0;border-radius:6px;padding:10px 6px;text-align:center;background:#f8fafc;">
                        <div style="font-size:20px;font-weight:bold;color:#1e3a5f;">{{ $total }}</div>
                        <div style="font-size:10px;color:#64748b;">Total</div>
                    </td>
                    <td style="border:1px solid #e2e8f0;border-radius:6px;padding:10px 6px;text-align:center;background:#f8fafc;">
                        <div style="font-size:20px;font-weight:bold;color:#15803d;">{{ $passed }}</div>
                        <div style="font-size:10px;color:#64748b;">Passed</div>
                    </td>
                    <td style="border:1px solid #e2e8f0;border-radius:6px;padding:10px 6px;text-align:center;background:#f8fafc;">
                        <div style="font-size:20px;font-weight:bold;color:#b91c1c;">{{ $failed }}</div>
                        <div style="font-size:10px;color:#64748b;">Failed</div>
                    </td>
                    <td style="border:1px solid #e2e8f0;border-radius:6px;padding:10px 6px;text-align:center;background:#f8fafc;">
                        <div style="font-size:20px;font-weight:bold;color:#b45309;">{{ $blocked }}</div>
                        <div style="font-size:10px;color:#64748b;">Blocked</div>
                    </td>
                    <td style="border:1px solid #e2e8f0;border-radius:6px;padding:10px 6px;text-align:center;background:#f8fafc;">
                        <div style="font-size:20px;font-weight:bold;color:#475569;">{{ $notRun }}</div>
                        <div style="font-size:10px;color:#64748b;">Belum Diuji</div>
                    </td>
                    <td style="border:1px solid #e2e8f0;border-radius:6px;padding:10px 6px;text-align:center;background:#f8fafc;">
                        <div style="font-size:20px;font-weight:bold;color:#1e3a5f;">{{ $passRate }}%</div>
                        <div style="font-size:10px;color:#64748b;">Pass Rate</div>
                    </td>
                </tr>
            </table>

            <h2 style="font-size:14px;color:#1e3a5f;margin:22px 0 8px;border-bottom:1px solid #e2e8f0;padding-bottom:6px;">Test Case Failed</h2>

            @if ($failedCases->isEmpty())
                <p style="font-size:13px;color:#64748b;margin:0;">Tidak ada test case yang gagal pada tanggal ini. 🎉</p>
            @else
                <table width="100%" cellpadding="6" cellspacing="0" style="border-collapse:collapse;font-size:12px;">
                    <thead>
                        <tr style="background:#f1f5f9;color:#475569;text-align:left;">
                            <th scope="col" style="border:1px solid #e2e8f0;">Test ID</th>
                            <th scope="col" style="border:1px solid #e2e8f0;">Modul</th>
                            <th scope="col" style="border:1px solid #e2e8f0;">Catatan</th>
                            <th scope="col" style="border:1px solid #e2e8f0;">Tester</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($failedCases as $case)
                            <tr>
                                <td style="border:1px solid #e2e8f0;white-space:nowrap;">{{ $case->test_id }}</td>
                                <td style="border:1px solid #e2e8f0;">{{ $case->module }}</td>
                                <td style="border:1px solid #e2e8f0;">{{ \Illuminate\Support\Str::limit((string) $case->actual_result, 120) ?: '—' }}</td>
                                <td style="border:1px solid #e2e8f0;">{{ $case->tester_name ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <p style="font-size:11px;color:#94a3b8;margin:22px 0 0;">
                Email ini dikirim otomatis oleh aplikasi TestFlow UAT. Buka dashboard untuk melihat detail lengkap.
            </p>
        </div>
    </div>
</body>
</html>
