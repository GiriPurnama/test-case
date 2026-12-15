<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Pengingat SLA Temuan UAT</title>
</head>
<body style="margin:0;padding:24px;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <div style="max-width:640px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
        <div style="background:#1e3a5f;color:#ffffff;padding:20px 24px;">
            <div style="font-size:12px;letter-spacing:1px;text-transform:uppercase;opacity:.75;">TestFlow UAT</div>
            <h1 style="margin:6px 0 2px;font-size:20px;">Pengingat SLA Temuan</h1>
            <div style="font-size:13px;opacity:.85;">{{ $date->translatedFormat('l, d F Y') }}</div>
        </div>

        <div style="padding:20px 24px;">
            <p style="font-size:13px;color:#475569;margin:0 0 14px;">
                Ada <strong>{{ $findings->count() }} temuan</strong> yang perlu ditindaklanjuti,
                <strong style="color:#b91c1c;">{{ $overdue }}</strong> di antaranya sudah melewati target.
            </p>

            @if ($escalated)
                <div style="border:1px solid #fecaca;background:#fef2f2;color:#991b1b;border-radius:8px;padding:10px 12px;font-size:12px;margin-bottom:14px;">
                    Eskalasi: temuan pada email ini telah melewati target lebih dari batas eskalasi dan juga dikirim ke administrator.
                </div>
            @endif

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
                <thead>
                    <tr>
                        <th scope="col" align="left" style="font-size:11px;color:#475569;border-bottom:1px solid #cbd5e1;padding:6px 4px;">Temuan</th>
                        <th scope="col" align="left" style="font-size:11px;color:#475569;border-bottom:1px solid #cbd5e1;padding:6px 4px;">Severity</th>
                        <th scope="col" align="left" style="font-size:11px;color:#475569;border-bottom:1px solid #cbd5e1;padding:6px 4px;">Target</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($findings as $finding)
                        <tr>
                            <td style="font-size:12px;border-bottom:1px solid #e2e8f0;padding:8px 4px;">
                                <a href="{{ route('findings.show', $finding) }}" style="color:#1e3a5f;text-decoration:none;">{{ $finding->title }}</a>
                                <div style="font-size:10px;color:#64748b;">{{ $finding->testCase?->test_id }} · {{ $finding->testCase?->module }}</div>
                            </td>
                            <td style="font-size:12px;border-bottom:1px solid #e2e8f0;padding:8px 4px;">{{ $finding->severityLabel() }}</td>
                            <td style="font-size:12px;border-bottom:1px solid #e2e8f0;padding:8px 4px;">
                                {{ $finding->due_date?->format('d/m/Y') }}
                                @if ($finding->due_date?->isPast())
                                    <div style="font-size:10px;color:#b91c1c;">Terlambat {{ $finding->due_date->diffInDays(now()) }} hari</div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <p style="font-size:11px;color:#94a3b8;margin:22px 0 0;">Email ini dikirim otomatis oleh aplikasi TestFlow UAT.</p>
        </div>
    </div>
</body>
</html>
