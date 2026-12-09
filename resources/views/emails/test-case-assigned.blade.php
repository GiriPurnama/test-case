<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Penugasan Test Case</title>
</head>
<body style="margin:0;padding:24px;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <div style="max-width:640px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
        <div style="background:#1e3a5f;color:#ffffff;padding:20px 24px;">
            <div style="font-size:12px;letter-spacing:1px;text-transform:uppercase;opacity:.75;">TestFlow UAT</div>
            <h1 style="margin:6px 0 2px;font-size:20px;">Test Case Ditugaskan</h1>
            <div style="font-size:13px;opacity:.85;">Halo {{ $tester->name }}, ada test case yang perlu Anda eksekusi.</div>
        </div>

        <div style="padding:20px 24px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;border-spacing:0 8px;font-size:13px;">
                <tr>
                    <td style="width:140px;color:#64748b;">Test ID</td>
                    <td style="font-weight:bold;">{{ $testCase->test_id ?: 'TC-'.$testCase->id }}</td>
                </tr>
                <tr>
                    <td style="color:#64748b;">Modul</td>
                    <td>{{ $testCase->module ?: '—' }}</td>
                </tr>
                <tr>
                    <td style="color:#64748b;">Fungsi</td>
                    <td>{{ $testCase->function_name ?: '—' }}</td>
                </tr>
                <tr>
                    <td style="color:#64748b;">Jenis Test</td>
                    <td>{{ $testCase->type }}</td>
                </tr>
                <tr>
                    <td style="color:#64748b;">Status Saat Ini</td>
                    <td>{{ $testCase->result }}</td>
                </tr>
                <tr>
                    <td style="color:#64748b;">Tanggal Uji</td>
                    <td>{{ $testCase->test_date?->format('d/m/Y') ?? 'Belum diuji' }}</td>
                </tr>
            </table>

            @if ($testCase->script_test)
                <h2 style="font-size:14px;color:#1e3a5f;margin:22px 0 8px;border-bottom:1px solid #e2e8f0;padding-bottom:6px;">Skenario Uji</h2>
                <div style="font-size:13px;line-height:1.6;color:#334155;white-space:pre-line;">{{ $testCase->script_test }}</div>
            @endif

            <p style="font-size:11px;color:#94a3b8;margin:22px 0 0;">
                Email ini dikirim otomatis oleh aplikasi TestFlow UAT. Buka dashboard untuk melihat detail lengkap.
            </p>
        </div>
    </div>
</body>
</html>
