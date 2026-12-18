<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Ringkasan Harian</title>
</head>
<body style="margin:0;padding:24px;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <div style="max-width:620px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
        <div style="background:#1e3a5f;color:#ffffff;padding:20px 24px;">
            <div style="font-size:12px;letter-spacing:1px;text-transform:uppercase;opacity:.75;">TestFlow UAT</div>
            <h1 style="margin:6px 0 2px;font-size:18px;">Ringkasan harian, {{ $user->name }}</h1>
        </div>
        <div style="padding:20px 24px;">
            <h2 style="font-size:14px;margin:0 0 8px;">Temuan terbuka untuk Anda ({{ $findings->count() }})</h2>
            @forelse ($findings as $finding)
                @php
                    $remaining = $finding->remainingDays();
                    $overdue = $remaining !== null && $remaining < 0;
                    $dueSoon = $remaining !== null && $remaining >= 0 && $remaining <= 3;
                @endphp
                <div style="padding:8px 0;border-bottom:1px solid #e2e8f0;font-size:13px;">
                    <a href="{{ route('findings.show', $finding) }}" style="color:#1e3a5f;font-weight:bold;text-decoration:none;">{{ $finding->title }}</a>
                    <div style="font-size:11px;color:{{ $overdue ? '#b91c1c' : '#64748b' }};">
                        {{ $finding->severityLabel() }} · {{ $finding->statusLabel() }} · target {{ $finding->due_date?->format('d/m/Y') ?? '—' }}
                        @if ($overdue) · TERLAMBAT {{ abs($remaining) }} hari @elseif ($dueSoon) · jatuh tempo {{ $remaining }} hari lagi @endif
                    </div>
                </div>
            @empty
                <p style="font-size:12px;color:#64748b;">Tidak ada temuan terbuka yang ditugaskan kepada Anda.</p>
            @endforelse

            <h2 style="font-size:14px;margin:18px 0 8px;">Tugas retest ({{ $retests->count() }})</h2>
            @forelse ($retests as $retest)
                <div style="padding:8px 0;border-bottom:1px solid #e2e8f0;font-size:13px;">
                    <a href="{{ route('findings.show', $retest) }}" style="color:#1e3a5f;font-weight:bold;text-decoration:none;">{{ $retest->title }}</a>
                    <div style="font-size:11px;color:#64748b;">
                        Siap diuji · jadwal {{ $retest->retest_date?->format('d/m/Y') ?? '—' }} · target {{ $retest->due_date?->format('d/m/Y') ?? '—' }}
                    </div>
                </div>
            @empty
                <p style="font-size:12px;color:#64748b;">Tidak ada tugas retest untuk Anda.</p>
            @endforelse

            <h2 style="font-size:14px;margin:18px 0 8px;">Test case perlu dikerjakan ({{ $cases->count() }})</h2>
            @forelse ($cases as $case)
                <div style="padding:8px 0;border-bottom:1px solid #e2e8f0;font-size:13px;">
                    <a href="{{ route('test-cases.show', $case) }}" style="color:#1e3a5f;font-weight:bold;text-decoration:none;">{{ $case->test_id ?: '#'.$case->id }} — {{ $case->module }}</a>
                    <div style="font-size:11px;color:#64748b;">{{ $case->result }}</div>
                </div>
            @empty
                <p style="font-size:12px;color:#64748b;">Tidak ada test case yang menunggu Anda.</p>
            @endforelse

            <p style="font-size:11px;color:#94a3b8;margin:22px 0 0;">Anda dapat mengatur notifikasi ini di Profil → Preferensi Notifikasi.</p>
        </div>
    </div>
</body>
</html>
