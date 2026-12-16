<p><strong>Laporan Kualitas UAT</strong> — {{ now()->format('d/m/Y H:i') }}</p>

<h3>Test Case</h3>
<ul>
    <li>Total: {{ $metrics['cases']['total'] }}, sudah diuji: {{ $metrics['cases']['executed'] }}, lulus: {{ $metrics['cases']['passed'] }}, gagal: {{ $metrics['cases']['failed'] }}, blocked: {{ $metrics['cases']['blocked'] }}, belum diuji: {{ $metrics['cases']['not_run'] }}</li>
    <li>Pass rate: {{ $metrics['cases']['pass_rate'] }}%</li>
    <li>Progres eksekusi: {{ $metrics['cases']['execution_rate'] }}%</li>
</ul>

<h3>Cakupan Requirement</h3>
<ul>
    <li>Total requirement: {{ $metrics['coverage']['total'] }}</li>
    <li>Tertaut test case: {{ $metrics['coverage']['linked'] }} ({{ $metrics['coverage']['percent_linked'] }}%)</li>
    <li>Sudah diuji: {{ $metrics['coverage']['executed'] }} ({{ $metrics['coverage']['percent_executed'] }}%)</li>
    <li>Lulus: {{ $metrics['coverage']['passed'] }} ({{ $metrics['coverage']['percent_passed'] }}%)</li>
</ul>

<h3>Temuan</h3>
<ul>
    <li>Total: {{ $metrics['findings']['total'] }}, terbuka: {{ $metrics['findings']['open'] }}, lewat SLA: {{ $metrics['findings']['sla_breached'] }}</li>
    <li>Reopen rate: {{ $metrics['findings']['reopen_rate'] }}% · Kepadatan temuan: {{ $metrics['findings']['density'] }} per test case</li>
    <li>Rata-rata umur temuan terbuka: {{ $metrics['findings']['avg_aging_days'] }} hari</li>
</ul>

<h3>Uji Otomatis</h3>
<ul>
    <li>Total run: {{ $metrics['automation']['total'] }}, pass rate: {{ $metrics['automation']['pass_rate'] }}%</li>
</ul>

<p>Buka halaman Laporan Kualitas di aplikasi untuk detail per build dan per tester.</p>
