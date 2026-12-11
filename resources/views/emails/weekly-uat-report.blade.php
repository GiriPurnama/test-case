<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Hasil UAT Terjadwal</title>
</head>
<body style="margin:0;padding:24px;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <div style="max-width:640px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
        <div style="background:#1e3a5f;color:#ffffff;padding:20px 24px;">
            <div style="font-size:12px;letter-spacing:1px;text-transform:uppercase;opacity:.75;">TestFlow UAT</div>
            <h1 style="margin:6px 0 2px;font-size:20px;">Laporan Hasil UAT Terjadwal</h1>
            <div style="font-size:13px;opacity:.85;">{{ $periodLabel }}</div>
        </div>

        <div style="padding:20px 24px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;border-spacing:6px 0;">
                <tr>
                    <td style="border:1px solid #e2e8f0;border-radius:6px;padding:10px 6px;text-align:center;background:#f8fafc;">
                        <div style="font-size:20px;font-weight:bold;color:#1e3a5f;">{{ $cases->count() }}</div>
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
                        <div style="font-size:20px;font-weight:bold;color:#1e3a5f;">{{ $passRate }}%</div>
                        <div style="font-size:10px;color:#64748b;">Pass Rate</div>
                    </td>
                </tr>
            </table>

            <p style="font-size:13px;color:#475569;margin:18px 0 0;">Rentang tanggal: <strong>{{ $period }}</strong></p>
            <p style="font-size:13px;color:#475569;margin:6px 0 0;">Laporan Excel terlampir pada email ini.</p>

            <h2 style="font-size:14px;color:#1e3a5f;margin:22px 0 8px;border-bottom:1px solid #e2e8f0;padding-bottom:6px;">Temuan Terbuka</h2>

            @if ($openFindings->isEmpty())
                <p style="font-size:13px;color:#64748b;margin:0;">Tidak ada temuan terbuka saat laporan dibuat.</p>
            @else
                <p style="font-size:13px;color:#475569;margin:0 0 10px;">{{ $openFindings->count() }} temuan masih terbuka/diproses.</p>
                <ul style="margin:0;padding-left:18px;font-size:12px;color:#334155;">
                    @foreach ($openFindings->take(10) as $finding)
                        <li style="margin-bottom:6px;">
                            <strong>{{ $finding->title }}</strong>
                            ({{ $finding->severityLabel() }}, {{ $finding->statusLabel() }})
                            @if ($finding->due_date)
                                · target {{ $finding->due_date->format('d/m/Y') }}
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($openFindings->count() > 10)
                    <p style="font-size:11px;color:#64748b;margin:6px 0 0;">+{{ $openFindings->count() - 10 }} temuan lainnya.</p>
                @endif
            @endif

            <p style="font-size:11px;color:#94a3b8;margin:22px 0 0;">
                Email ini dikirim otomatis oleh aplikasi TestFlow UAT.
            </p>
        </div>
    </div>
</body>
</html>
