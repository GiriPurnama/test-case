<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Masuk') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <script>try{if(localStorage.getItem('theme')==='dark'){document.documentElement.setAttribute('data-theme','dark');}}catch(e){}</script>
</head>
<body>
<div class="auth-page">
    <section class="auth-hero">
        <div class="flex" style="gap:12px">
            <div class="brand-mark">TF</div>
            <div class="brand-text">
                <strong style="color:#fff">TestFlow UAT</strong>
                <span>Test Case Manager</span>
            </div>
        </div>

        <div>
            <h2>Kelola test case UAT harian dalam satu tempat.</h2>
            <p class="lead">Catat, impor, dan pantau hasil pengujian. Ekspor laporan harian, mingguan, dan bulanan langsung ke Excel.</p>
            <div class="auth-features">
                <div class="auth-feature"><span class="tick">✓</span><span>Dashboard interaktif dengan filter tanggal, modul, jenis, dan hasil pengujian.</span></div>
                <div class="auth-feature"><span class="tick">✓</span><span>Import test case massal dari file Excel atau CSV.</span></div>
                <div class="auth-feature"><span class="tick">✓</span><span>Export laporan hasil test case per hari, minggu, atau bulan.</span></div>
            </div>
        </div>

        <div class="auth-foot">© {{ date('Y') }} TestFlow UAT · Laravel &amp; PostgreSQL</div>
    </section>

    <section class="auth-panel">
        <div class="auth-card">
            <div class="brand">
                <div class="brand-mark">TF</div>
                <div class="brand-text">
                    <strong>TestFlow UAT</strong>
                    <span>Test Case Manager</span>
                </div>
            </div>

            @yield('content')
        </div>
    </section>
</div>
</body>
</html>
