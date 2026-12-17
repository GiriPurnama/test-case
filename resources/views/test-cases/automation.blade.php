@extends('layouts.app')

@section('title', 'Uji Otomatis')
@section('subtitle', $testCase->test_id ?: 'Test Case #'.$testCase->id)

@section('content')
    <div class="page-head">
        <div>
            <div class="flex" style="gap:10px;flex-wrap:wrap">
                <h2>Uji Otomatis · {{ $testCase->test_id ?: 'Test Case #'.$testCase->id }}</h2>
                <x-result-badge :result="$testCase->result" />
            </div>
            <p>{{ $testCase->function_name ?: $testCase->module }} · {{ $testCase->module }}</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('test-cases.api-tests.index', $testCase) }}" class="btn btn-secondary">Uji API</a>
            <a href="{{ route('automation.batch.index') }}" class="btn btn-secondary">Uji Massal</a>
            <a href="{{ route('test-cases.show', $testCase) }}" class="btn btn-secondary">Kembali ke Detail</a>
        </div>
    </div>

    <div class="detail-layout">
        <div class="detail-main">
            <div class="card">
                <div class="card-header">
                    <h2>Rekam Langkah Manual</h2>
                    <span class="small muted">1× rekam, bisa dijalankan berulang</span>
                </div>
                <div class="card-body">
                    <p class="small muted" style="margin-top:0">
                        Isi URL aplikasi yang diuji, lalu klik <strong>Mulai Rekam</strong>. Jendela browser terbuka —
                        lakukan pengujian seperti biasa (ketik email/username, klik tombol, dan seterusnya). Sistem
                        merekam setiap klik, isian, pilihan, dan tombol Enter. Isian pada kolom password disimpan
                        terenkripsi dan disamarkan di halaman ini. Klik <strong>Tandai Pengecekan</strong> lalu pilih
                        elemen di halaman untuk menyimpan teks, URL, dan selector sebagai pengecekan hasil. Setelah selesai, klik
                        <strong>Selesai Rekam</strong> di pojok kanan bawah jendela perekam atau <strong>Berhenti Rekam</strong> di halaman ini.
                    </p>

                    <form method="POST" action="{{ route('test-cases.automation.record', $testCase) }}" class="bulk-fields" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end">
                        @csrf
                        <div class="field" style="flex:2;min-width:280px">
                            <label for="start_url">URL Awal Aplikasi</label>
                            <input type="url" id="start_url" name="start_url" required class="input"
                                   placeholder="https://aplikasi-anda.example/login"
                                   value="{{ old('start_url', $recording?->start_url) }}">
                            <div class="hint">Halaman pertama yang dibuka saat merekam dan saat dijalankan ulang.</div>
                        </div>
                        <div class="field">
                            <button type="submit" class="btn btn-primary" @disabled($recording?->isRecording())>
                                {{ $recording?->isRecorded() ? 'Rekam Ulang' : 'Mulai Rekam' }}
                            </button>
                        </div>
                    </form>

                    @if ($recording && $recording->isRecording())
                        <div class="flex" style="gap:8px;flex-wrap:wrap;margin-top:12px;align-items:center">
                            <form method="POST" action="{{ route('test-cases.automation.stop', $testCase) }}"
                                  data-confirm="Hentikan perekaman? Langkah yang sudah terekam tetap disimpan.">
                                @csrf
                                <button type="submit" class="btn btn-danger">Berhenti Rekam</button>
                            </form>
                            <form method="POST" action="{{ route('test-cases.automation.cancel', $testCase) }}"
                                  data-confirm="Batalkan perekaman? Semua langkah yang terekam akan dibuang.">
                                @csrf
                                <button type="submit" class="btn btn-secondary">Batalkan Rekam</button>
                            </form>
                            <span class="small muted">Berhenti Rekam menyimpan langkah. Batalkan Rekam membuang semua langkah.</span>
                        </div>
                    @endif

                    <div class="small muted" style="margin-top:10px">
                        Butuh Node.js + Playwright di komputer server: <span class="mono">npm install</span> lalu
                        <span class="mono">npx playwright install chromium</span>.
                    </div>
                </div>
            </div>

            @if ($recording)
                <div class="card" id="assertionsCard">
                    <div class="card-header">
                        <h2>Pengecekan Hasil</h2>
                        <span class="small muted">Opsional — kosongkan yang tidak dipakai</span>
                    </div>
                    <div class="card-body">
                        <p class="small muted" style="margin-top:0">
                            Uji dinyatakan lulus bila semua pengecekan yang diisi terpenuhi setelah langkah terakhir.
                        </p>
                        <form method="POST" action="{{ route('test-cases.automation.assertions.update', $testCase) }}" style="display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(240px,1fr))">
                            @csrf
                            @method('PUT')
                            <div class="field">
                                <label for="expected_text">Teks tampil di halaman</label>
                                <input type="text" id="expected_text" name="expected_text" maxlength="255" class="input"
                                       placeholder="mis. Dashboard"
                                       value="{{ old('expected_text', $recording->expected_text) }}">
                            </div>
                            <div class="field">
                                <label for="expected_url">URL halaman memuat</label>
                                <input type="text" id="expected_url" name="expected_url" maxlength="500" class="input"
                                       placeholder="mis. /dashboard"
                                       value="{{ old('expected_url', $recording->expected_url) }}">
                            </div>
                            <div class="field">
                                <label for="expected_selector">Elemen tampil (selector)</label>
                                <input type="text" id="expected_selector" name="expected_selector" maxlength="1000" class="input"
                                       placeholder="mis. #dashboard atau h1:has-text(&quot;Beranda&quot;)"
                                       value="{{ old('expected_selector', $recording->expected_selector) }}">
                            </div>
                            <div class="field">
                                <label for="expected_value_selector">Selector kolom input</label>
                                <input type="text" id="expected_value_selector" name="expected_value_selector" maxlength="1000" class="input"
                                       placeholder="mis. #email"
                                       value="{{ old('expected_value_selector', $recording->expected_value_selector) }}">
                            </div>
                            <div class="field">
                                <label for="expected_value">Nilai input yang diharapkan</label>
                                <input type="text" id="expected_value" name="expected_value" maxlength="255" class="input"
                                       placeholder="mis. tester@example.com"
                                       value="{{ old('expected_value', $recording->expected_value) }}">
                            </div>
                            <div class="field" style="align-self:end">
                                <button type="submit" class="btn btn-primary" @disabled($recording->isRecording())>Simpan Pengecekan</button>
                            </div>
                        </form>

                        <hr style="margin:16px 0;border:0;border-top:1px solid var(--border,#e5e7eb)">
                        <h3 style="margin:0 0 6px;font-size:15px">Daftar Pengecekan Tambahan</h3>
                        <p class="small muted" style="margin-top:0">
                            Bisa lebih dari satu. Placeholder <span class="mono">&#123;&#123;nama&#125;&#125;</span> diisi dari Data Uji.
                        </p>

                        <form method="POST" action="{{ route('test-cases.automation.checks.update', $testCase) }}">
                            @csrf
                            @method('PUT')
                            @php($existingChecks = $recording->checksArray())
                            <div style="overflow-x:auto">
                                <table class="data">
                                    <thead>
                                        <tr>
                                            <th style="width:160px">Tipe</th>
                                            <th>Selector (jika perlu)</th>
                                            <th>Nilai / Teks diharapkan</th>
                                            <th style="width:100px">Status</th>
                                            <th style="width:90px">Hapus</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($existingChecks as $ci => $check)
                                            @php($checkId = (string) ($check['id'] ?? ''))
                                            @php($checkResult = $checkId !== '' ? ($checkResults[$checkId] ?? null) : null)
                                            <tr>
                                                <td>
                                                    <select name="checks[{{ $ci }}][type]" class="select">
                                                        @foreach (['text' => 'Teks tampil', 'url' => 'URL memuat', 'selector' => 'Elemen tampil', 'value' => 'Nilai input'] as $typeValue => $typeLabel)
                                                            <option value="{{ $typeValue }}" @selected(($check['type'] ?? 'text') === $typeValue)>{{ $typeLabel }}</option>
                                                        @endforeach
                                                    </select>
                                                </td>
                                                <td><input type="text" name="checks[{{ $ci }}][selector]" class="input" value="{{ $check['selector'] ?? '' }}"></td>
                                                <td><input type="text" name="checks[{{ $ci }}][expected]" class="input" value="{{ $check['expected'] ?? '' }}"></td>
                                                <td>
                                                    @if ($checkResult && ($checkResult['status'] ?? '') === 'ok')
                                                        <span class="badge badge-passed">Lulus</span>
                                                    @elseif ($checkResult && ($checkResult['status'] ?? '') === 'failed')
                                                        <span class="badge badge-failed">Gagal</span>
                                                    @else
                                                        <span class="small muted">Belum dicek</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    <input type="hidden" name="checks[{{ $ci }}][id]" value="{{ $checkId }}">
                                                    <label class="checkbox small"><input type="checkbox" name="checks[{{ $ci }}][_delete]" value="1"> Hapus</label>
                                                </td>
                                            </tr>
                                        @endforeach
                                        <tr>
                                            <td>
                                                <select name="checks[{{ count($existingChecks) }}][type]" class="select">
                                                    @foreach (['text' => 'Teks tampil', 'url' => 'URL memuat', 'selector' => 'Elemen tampil', 'value' => 'Nilai input'] as $typeValue => $typeLabel)
                                                        <option value="{{ $typeValue }}">{{ $typeLabel }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td><input type="text" name="checks[{{ count($existingChecks) }}][selector]" class="input" placeholder="mis. .judul"></td>
                                            <td><input type="text" name="checks[{{ count($existingChecks) }}][expected]" class="input" placeholder="Baris baru"></td>
                                            <td><span class="small muted">Baru</span></td>
                                            <td><input type="hidden" name="checks[{{ count($existingChecks) }}][id]" value=""></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm" style="margin-top:8px" @disabled($recording->isRecording())>Simpan Daftar Pengecekan</button>
                        </form>
                    </div>
                </div>

                @if (! $recording->isRecording())
                    <div class="card" id="testDataCard">
                        <div class="card-header">
                            <h2>Data Uji</h2>
                            <span class="small muted">Satu baris <span class="mono">kunci=nilai</span></span>
                        </div>
                        <div class="card-body">
                            <p class="small muted" style="margin-top:0">
                                Nilai ini mengganti placeholder <span class="mono">&#123;&#123;nama&#125;&#125;</span> pada langkah, URL awal, dan pengecekan.
                                Satu rekaman bisa dipakai untuk beberapa data tanpa merekam ulang. Data uji disimpan tanpa enkripsi.
                            </p>
                            <form method="POST" action="{{ route('test-cases.automation.data.update', $testCase) }}">
                                @csrf
                                @method('PUT')
                                <div class="field">
                                    <label for="test_data">Data uji (satu baris: kunci=nilai)</label>
                                    <textarea id="test_data" name="test_data" rows="5" class="textarea mono"
                                              placeholder="email=tester@example.com&#10;password=rahasia123">@foreach ($recording->testDataArray() as $dataKey => $dataValue){{ $dataKey }}={{ $dataValue }}
@endforeach</textarea>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm">Simpan Data Uji</button>
                            </form>
                        </div>
                    </div>

                    @php($rawDatasets = $recording->datasetsArray())
                    <div class="card" id="datasetsCard">
                        <div class="card-header">
                            <h2>Uji Berbasis Data (Data-Driven)</h2>
                            <span class="small muted">{{ count($rawDatasets) }} baris data</span>
                        </div>
                        <div class="card-body">
                            <p class="small muted" style="margin-top:0">
                                Satu baris menjadi satu run terpisah. Format: <span class="mono">Nama: kunci=nilai, kunci2=nilai</span>.
                                Placeholder <span class="mono">&#123;&#123;nama&#125;&#125;</span> diisi dari baris data. Nilai sensitif disimpan terenkripsi.
                            </p>
                            @if ($rawDatasets !== [])
                                <div style="overflow-x:auto;margin-bottom:10px">
                                    <table class="data">
                                        <thead><tr><th>#</th><th>Nama</th><th>Nilai</th></tr></thead>
                                        <tbody>
                                            @foreach ($rawDatasets as $di => $dataset)
                                                <tr>
                                                    <td>{{ $di + 1 }}</td>
                                                    <td class="small">{{ $dataset['name'] }}</td>
                                                    <td class="mono small">{{ collect($dataset['values'])->map(fn ($v, $k) => $k.'='.$v)->implode(', ') }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                            <form method="POST" action="{{ route('test-cases.automation.datasets.update', $testCase) }}">
                                @csrf
                                @method('PUT')
                                <div class="field">
                                    <label for="datasets">Daftar data uji (satu baris satu data)</label>
                                    <textarea id="datasets" name="datasets" rows="5" class="textarea mono"
                                              placeholder="Admin: email=admin@example.com, password=rahasia&#10;Tester: email=tester@example.com, password=rahasia">@foreach ($rawDatasets as $dataset){{ $dataset['name'] }}: {{ collect($dataset['values'])->map(fn ($v, $k) => $k.'='.$v)->implode(', ') }}
@endforeach</textarea>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm">Simpan Data Banyak</button>
                            </form>
                        </div>
                    </div>

                    <div class="card" id="settingsCard">
                        <div class="card-header">
                            <h2>Pengaturan Uji</h2>
                            <span class="small muted">Retry, karantina, visual, aksesibilitas</span>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('test-cases.automation.settings.update', $testCase) }}" style="display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr))">
                                @csrf
                                @method('PUT')
                                <div class="field">
                                    <label for="max_retries">Jumlah percobaan ulang (0-5)</label>
                                    <input type="number" id="max_retries" name="max_retries" min="0" max="5" class="input"
                                           placeholder="Bawaan: {{ (int) config('uat.automation_retry_count', 0) }}"
                                           value="{{ old('max_retries', $recording->max_retries) }}">
                                    <div class="hint">Uji diulang otomatis saat gagal. Lulus setelah gagal ditandai flaky.</div>
                                </div>
                                <div class="field">
                                    <label for="visual_threshold">Ambang selisih visual (%)</label>
                                    <input type="number" id="visual_threshold" name="visual_threshold" min="0" max="100" step="0.01" class="input"
                                           value="{{ old('visual_threshold', $recording->visual_threshold ?? config('uat.visual_diff_threshold', 1)) }}">
                                </div>
                                <div class="field">
                                    <label class="checkbox"><input type="hidden" name="quarantined" value="0"><input type="checkbox" name="quarantined" value="1" @checked($recording->quarantined)> Karantina (lewati uji massal)</label>
                                    <label class="checkbox"><input type="hidden" name="visual_enabled" value="0"><input type="checkbox" name="visual_enabled" value="1" @checked($recording->visual_enabled)> Visual regression (bandingkan screenshot)</label>
                                    <label class="checkbox"><input type="hidden" name="accessibility_enabled" value="0"><input type="checkbox" name="accessibility_enabled" value="1" @checked($recording->accessibility_enabled)> Pengecekan aksesibilitas (axe)</label>
                                    <label class="checkbox"><input type="hidden" name="video_enabled" value="0"><input type="checkbox" name="video_enabled" value="1" @checked($recording->video_enabled)> Rekam video saat uji gagal</label>
                                    <label class="checkbox"><input type="hidden" name="self_healing" value="0"><input type="checkbox" name="self_healing" value="1" @checked($recording->self_healing)> Selector memulihkan diri (self-healing)</label>
                                    <label class="checkbox"><input type="hidden" name="security_enabled" value="0"><input type="checkbox" name="security_enabled" value="1" @checked($recording->security_enabled)> Pemeriksaan keamanan dasar</label>
                                    <label class="checkbox"><input type="hidden" name="performance_enabled" value="0"><input type="checkbox" name="performance_enabled" value="1" @checked($recording->performance_enabled)> Ambang performa per langkah</label>
                                </div>
                                <div class="field">
                                    <label for="step_duration_threshold_ms">Ambang waktu per langkah (ms)</label>
                                    <input type="number" id="step_duration_threshold_ms" name="step_duration_threshold_ms" min="100" max="600000" class="input"
                                           value="{{ old('step_duration_threshold_ms', $recording->step_duration_threshold_ms ?? 2000) }}">
                                </div>
                                <div class="field">
                                    <label for="run_duration_threshold_ms">Ambang waktu total run (ms, opsional)</label>
                                    <input type="number" id="run_duration_threshold_ms" name="run_duration_threshold_ms" min="100" max="3600000" class="input"
                                           value="{{ old('run_duration_threshold_ms', $recording->run_duration_threshold_ms) }}">
                                </div>
                                <div class="field" style="grid-column:1/-1">
                                    <label>Browser &amp; ukuran layar (kosongkan untuk bawaan Chromium desktop)</label>
                                    <div class="flex" style="gap:12px;flex-wrap:wrap">
                                        @foreach (['chromium' => 'Chromium', 'firefox' => 'Firefox', 'webkit' => 'WebKit'] as $browserValue => $browserLabel)
                                            <label class="checkbox">
                                                <input type="checkbox" name="browsers[]" value="{{ $browserValue }}" @checked(in_array($browserValue, (array) old('browsers', $recording->browsers ?? []), true))>
                                                {{ $browserLabel }}
                                            </label>
                                        @endforeach
                                    </div>
                                    <div class="flex" style="gap:12px;flex-wrap:wrap;margin-top:6px">
                                        @foreach (['desktop' => 'Desktop', 'tablet' => 'Tablet', 'mobile' => 'Mobile'] as $viewportValue => $viewportLabel)
                                            <label class="checkbox">
                                                <input type="checkbox" name="viewports[]" value="{{ $viewportValue }}" @checked(in_array($viewportValue, (array) old('viewports', $recording->viewports ?? []), true))>
                                                {{ $viewportLabel }}
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                                <div class="field" style="align-self:end">
                                    <button type="submit" class="btn btn-primary btn-sm">Simpan Pengaturan</button>
                                </div>
                            </form>
                            @if ($recording->baseline_path)
                                <div class="small muted" style="margin-top:10px">
                                    Baseline visual tersimpan {{ $recording->baseline_at?->format('d/m/Y H:i') }} ·
                                    <a href="{{ route('test-cases.automation.baseline', $testCase) }}" target="_blank">Lihat baseline</a>
                                </div>
                            @endif
                            @if (isset($baselineHistories) && $baselineHistories->isNotEmpty())
                                <div style="margin-top:10px">
                                    <div class="small muted">Riwayat persetujuan baseline</div>
                                    <ul class="small">
                                        @foreach ($baselineHistories as $history)
                                            <li>
                                                {{ $history->created_at?->format('d/m/Y H:i') }} — {{ $history->reason ?: 'Tanpa alasan' }}
                                                @if ($history->approver)
                                                    (disetujui {{ $history->approver->name }})
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="card" id="networkMocksCard">
                        <div class="card-header">
                            <h2>Mock Jaringan</h2>
                            <span class="small muted">{{ count($recording->networkMocksArray()) }} aturan</span>
                        </div>
                        <div class="card-body">
                            <p class="small muted" style="margin-top:0">
                                Satu baris satu aturan: <span class="mono">[METHOD ]pola URL | status | body</span>.
                                Pola mendukung tanda bintang <span class="mono">*</span>. Contoh:
                                <span class="mono">GET */api/users* | 200 | {}</span>.
                            </p>
                            <form method="POST" action="{{ route('test-cases.automation.mocks.update', $testCase) }}">
                                @csrf
                                @method('PUT')
                                <div class="field">
                                    <label for="network_mocks">Aturan mock</label>
                                    <textarea id="network_mocks" name="network_mocks" rows="4" class="textarea mono"
                                              placeholder="GET */api/users* | 200 | []">@foreach ($recording->networkMocksArray() as $mock){{ $mock['method'] ? $mock['method'].' ' : '' }}{{ $mock['pattern'] }} | {{ $mock['status'] }} | {{ $mock['body'] }}
@endforeach</textarea>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm">Simpan Mock</button>
                            </form>
                        </div>
                    </div>

                    <div class="card" id="suitesCard">
                        <div class="card-header">
                            <h2>Suite Pengujian</h2>
                            <span class="small muted">{{ $suites->count() }} suite</span>
                        </div>
                        <div class="card-body">
                            @if ($suites->isEmpty())
                                <div class="small muted">Belum ada suite. Buat suite di halaman <a href="{{ route('automation.batch.index') }}">Uji Massal</a>.</div>
                            @else
                                @php($assignedSuiteIds = $recording->suites->pluck('id')->all())
                                <form method="POST" action="{{ route('test-cases.automation.suites.update', $testCase) }}">
                                    @csrf
                                    <div class="flex" style="gap:10px;flex-wrap:wrap">
                                        @foreach ($suites as $suite)
                                            <label class="checkbox">
                                                <input type="checkbox" name="suite_ids[]" value="{{ $suite->id }}" @checked(in_array($suite->id, $assignedSuiteIds, true))>
                                                {{ $suite->name }} <span class="badge badge-blocked">{{ $suite->kindLabel() }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    <button type="submit" class="btn btn-primary btn-sm" style="margin-top:8px">Simpan Suite</button>
                                </form>
                            @endif
                        </div>
                    </div>

                    <div class="card" id="templatesCard">
                        <div class="card-header">
                            <h2>Template Langkah Bersama</h2>
                            <span class="small muted">Pakai ulang di test case lain</span>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('test-cases.automation.templates.store', $testCase) }}" class="flex" style="gap:8px;flex-wrap:wrap;align-items:flex-end;margin-bottom:12px">
                                @csrf
                                <div class="field" style="flex:1;min-width:200px">
                                    <label for="template_name">Simpan langkah rekaman ini sebagai template</label>
                                    <input type="text" id="template_name" name="name" required maxlength="120" class="input" placeholder="mis. Login admin">
                                </div>
                                <button type="submit" class="btn btn-secondary">Simpan Template</button>
                            </form>

                            @if ($templates->isNotEmpty())
                                <form method="POST" action="{{ route('test-cases.automation.templates.apply', $testCase) }}" class="flex" style="gap:8px;flex-wrap:wrap;align-items:flex-end;margin-bottom:12px">
                                    @csrf
                                    <div class="field" style="flex:1;min-width:220px">
                                        <label for="template_id">Tambahkan langkah dari template ke akhir rekaman</label>
                                        <select id="template_id" name="template_id" required class="select">
                                            @foreach ($templates as $template)
                                                <option value="{{ $template->id }}">{{ $template->name }} ({{ count(is_array($template->steps) ? $template->steps : []) }} langkah)</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <button type="submit" class="btn btn-primary">Terapkan Template</button>
                                </form>

                                <div style="overflow-x:auto">
                                    <table class="data">
                                        <thead>
                                            <tr>
                                                <th>Nama</th>
                                                <th>Jumlah langkah</th>
                                                <th>Dibuat</th>
                                                <th style="width:90px">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($templates as $template)
                                                <tr>
                                                    <td class="small">{{ $template->name }}</td>
                                                    <td class="small">{{ count(is_array($template->steps) ? $template->steps : []) }} langkah</td>
                                                    <td class="small">{{ $template->created_at?->format('d/m/Y H:i') }}</td>
                                                    <td>
                                                        <form method="POST" action="{{ route('automation.templates.destroy', $template) }}" data-confirm="Hapus template {{ $template->name }}?">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @else
                                <div class="small muted">Belum ada template langkah.</div>
                            @endif
                        </div>
                    </div>

                    @if ($versions->isNotEmpty())
                        <div class="card" id="versionsCard">
                            <div class="card-header">
                                <h2>Riwayat Versi</h2>
                                <span class="small muted">{{ $versions->count() }} versi</span>
                            </div>
                            <div class="card-body">
                                <div style="overflow-x:auto">
                                    <table class="data">
                                        <thead>
                                            <tr>
                                                <th>Waktu</th>
                                                <th>Catatan</th>
                                                <th>Langkah</th>
                                                <th style="width:100px">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($versions as $version)
                                                <tr>
                                                    <td class="small">{{ $version->created_at?->format('d/m/Y H:i') }}</td>
                                                    <td class="small">
                                                        {{ $version->note ?: '—' }}
                                                        @if ($version->creator)
                                                            <div class="muted">oleh {{ $version->creator->name }}</div>
                                                        @endif
                                                    </td>
                                                    <td class="small">{{ count(is_array($version->steps) ? $version->steps : []) }} langkah</td>
                                                    <td>
                                                        <form method="POST" action="{{ route('test-cases.automation.versions.restore', [$testCase, $version]) }}"
                                                              data-confirm="Kembalikan rekaman ke versi ini?">
                                                            @csrf
                                                            <button type="submit" class="btn btn-secondary btn-sm">Kembalikan</button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    @endif
                @endif
            @endif

            <div class="card" id="recordingCard">
                <div class="card-header">
                    <h2>Langkah Terekam</h2>
                    <span class="small muted" id="recordingState">
                        @if (! $recording)
                            Belum ada rekaman
                        @elseif ($recording->isRecording())
                            Merekam... <span id="liveCount">{{ count($recording->displaySteps()) }}</span> langkah
                        @elseif ($recording->status === \App\Models\TestCaseRecording::STATUS_FAILED)
                            Gagal
                        @else
                            {{ count($recording->displaySteps()) }} langkah
                        @endif
                    </span>
                </div>
                <div class="card-body">
                    @if ($recording?->status === \App\Models\TestCaseRecording::STATUS_FAILED)
                        <div class="alert alert-error" style="margin-bottom:12px">
                            <div>{{ $recording->error ?: 'Perekaman gagal.' }}</div>
                        </div>
                    @endif

                    @if ($recording && $recording->isRecording())
                        <div class="alert alert-success" style="margin-bottom:12px">
                            <div>
                                Jendela perekam sedang terbuka. Lakukan pengujian manual di jendela itu, lalu klik
                                <strong>Selesai Rekam</strong> di jendela perekam atau <strong>Berhenti Rekam</strong> di halaman ini.
                                Halaman ini memperbarui daftar langkah otomatis.
                                <div class="flex" style="gap:8px;flex-wrap:wrap;margin-top:8px">
                                    <form method="POST" action="{{ route('test-cases.automation.stop', $testCase) }}"
                                          data-confirm="Hentikan perekaman? Langkah yang sudah terekam tetap disimpan.">
                                        @csrf
                                        <button type="submit" class="btn btn-danger btn-sm">Berhenti Rekam</button>
                                    </form>
                                    <form method="POST" action="{{ route('test-cases.automation.cancel', $testCase) }}"
                                          data-confirm="Batalkan perekaman? Semua langkah yang terekam akan dibuang.">
                                        @csrf
                                        <button type="submit" class="btn btn-secondary btn-sm">Batalkan Rekam</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endif

                    @if ($recording && $recording->displaySteps() !== [])
                        <div style="overflow-x:auto">
                            <table class="data" id="stepsTable">
                                <thead>
                                    <tr>
                                        <th style="width:44px">#</th>
                                        <th style="width:90px">Aksi</th>
                                        <th>Deskripsi</th>
                                        <th>Target</th>
                                        <th>Nilai</th>
                                        <th style="width:120px">Ubah</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($recording->displaySteps() as $i => $step)
                                        @php($action = $step['action'] ?? '-')
                                        <tr>
                                            <td>{{ $i + 1 }}</td>
                                            <td><span class="badge badge-blocked">{{ $action }}</span></td>
                                            <td class="small">{{ $step['description'] ?? '—' }}</td>
                                            <td class="mono small">{{ $step['selector'] ?? '—' }}</td>
                                            <td class="small">
                                                @if ($action === 'wait')
                                                    {{ $step['value'] ?? '' }} ms
                                                @elseif (! empty($step['secret']))
                                                    <span class="mono" title="Nilai rahasia (terenkripsi)">{{ $step['value'] ?: '—' }}</span>
                                                @elseif (! empty($step['value']))
                                                    {{ $step['value'] }}
                                                @elseif (! empty($step['key']))
                                                    {{ $step['key'] }}
                                                @elseif (! empty($step['text']))
                                                    {{ $step['text'] }}
                                                @else
                                                    —
                                                @endif
                                            </td>
                                            <td>
                                                @if (! $recording->isRecording())
                                                    <button type="button" class="btn btn-secondary btn-sm js-step-edit-toggle"
                                                            data-target="step-edit-{{ $i }}"
                                                            aria-controls="step-edit-{{ $i }}"
                                                            aria-expanded="false">Edit</button>
                                                @endif
                                            </td>
                                        </tr>
                                        <tr class="step-edit-row" id="step-edit-{{ $i }}" hidden>
                                            <td colspan="6">
                                                <form method="POST" action="{{ route('test-cases.automation.steps.update', [$testCase, $i]) }}"
                                                      class="step-edit-form">
                                                    @csrf
                                                    @method('PUT')
                                                    <div class="field">
                                                        <label class="small muted" for="step-action-{{ $i }}">Aksi</label>
                                                        <select name="action" id="step-action-{{ $i }}" class="select">
                                                            @foreach (['click', 'fill', 'select', 'check', 'uncheck', 'press', 'wait'] as $actionOption)
                                                                <option value="{{ $actionOption }}" @selected($action === $actionOption)>{{ $actionOption }}</option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                    <div class="field">
                                                        <label class="small muted" for="step-selector-{{ $i }}">Selector / Kelas</label>
                                                        <input type="text" name="selector" id="step-selector-{{ $i }}" value="{{ $step['selector'] ?? '' }}" class="input">
                                                        <div class="flex" style="gap:6px;margin-top:6px;align-items:center;flex-wrap:wrap">
                                                            <button type="button" class="btn btn-secondary btn-sm js-check-selector"
                                                                    data-url="{{ route('test-cases.automation.selector-check', $testCase) }}"
                                                                    data-index="{{ $i }}">Cek Selector</button>
                                                            <span class="small muted js-check-result"></span>
                                                        </div>
                                                    </div>
                                                    @if ($action === 'press' || ! empty($step['key']))
                                                        <div class="field">
                                                            <label class="small muted" for="step-key-{{ $i }}">Tombol</label>
                                                            <input type="text" name="key" id="step-key-{{ $i }}" value="{{ $step['key'] ?? '' }}" class="input">
                                                        </div>
                                                    @endif
                                                    @if (in_array($action, ['fill', 'select', 'wait', 'press'], true))
                                                        <div class="field">
                                                            <label class="small muted" for="step-value-{{ $i }}">{{ $action === 'wait' ? 'Lama tunggu (ms)' : 'Nilai' }}</label>
                                                            <input type="text" name="value" id="step-value-{{ $i }}"
                                                                   value="{{ $action === 'wait' || empty($step['secret']) ? ($step['value'] ?? '') : '' }}"
                                                                   placeholder="{{ ! empty($step['secret']) ? 'Kosongkan untuk tidak mengubah' : '' }}"
                                                                   class="input">
                                                        </div>
                                                    @endif
                                                    <div class="field step-edit-actions">
                                                        <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                                                    </div>
                                                </form>
                                                <div class="flex" style="gap:6px;margin-top:10px;flex-wrap:wrap">
                                                    <form method="POST" action="{{ route('test-cases.automation.steps.move', [$testCase, $i]) }}">
                                                        @csrf
                                                        <input type="hidden" name="direction" value="up">
                                                        <button type="submit" class="btn btn-secondary btn-sm" @disabled($i === 0)>Naik</button>
                                                    </form>
                                                    <form method="POST" action="{{ route('test-cases.automation.steps.move', [$testCase, $i]) }}">
                                                        @csrf
                                                        <input type="hidden" name="direction" value="down">
                                                        <button type="submit" class="btn btn-secondary btn-sm" @disabled($i === count($recording->displaySteps()) - 1)>Turun</button>
                                                    </form>
                                                    <form method="POST" action="{{ route('test-cases.automation.steps.destroy', [$testCase, $i]) }}" data-confirm="Hapus langkah {{ $i + 1 }}?" style="margin-top:0">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @elseif ($recording?->isRecording())
                        <div class="small muted">Belum ada langkah. Lakukan aksi di jendela perekam.</div>
                    @else
                        <div class="small muted">Belum ada langkah terekam. Mulai rekam di panel atas.</div>
                    @endif

                    @if ($recording && ! $recording->isRecording() && $recording->displaySteps() !== [])
                        <form method="POST" action="{{ route('test-cases.automation.steps.store', $testCase) }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;margin-top:14px">
                            @csrf
                            <div class="field">
                                <label for="duration">Tambah langkah tunggu (milidetik)</label>
                                <input type="number" id="duration" name="duration" min="100" max="60000" step="100" value="1000" required class="input">
                            </div>
                            <button type="submit" class="btn btn-secondary">Tambah Tunggu</button>
                        </form>
                    @endif

                    @if ($recording)
                        <div class="flex" style="gap:8px;flex-wrap:wrap;margin-top:14px;align-items:center">
                            @if ($recording->isRecorded())
                                @php($isRunning = $runs->firstWhere('status', \App\Models\TestCaseAutomationRun::STATUS_RUNNING))
                                <form method="POST" action="{{ route('test-cases.automation.run', $testCase) }}"
                                      class="flex" style="gap:12px;flex-wrap:wrap;align-items:center">
                                    @csrf
                                    <input type="hidden" name="headed" value="0">
                                    <button type="submit" class="btn btn-primary" @disabled((bool) $isRunning)>
                                        {{ $isRunning ? 'Sedang Menjalankan...' : 'Jalankan Otomatis' }}
                                    </button>
                                    <label class="checkbox" title="Tampilkan jendela Chromium saat langkah dijalankan">
                                        <input type="checkbox" name="headed" value="1" @checked($showBrowser)>
                                        Tampilkan browser
                                    </label>
                                </form>
                                @if ($isRunning)
                                    <form method="POST" action="{{ route('test-cases.automation.run.cancel', $testCase) }}" data-confirm="Batalkan uji otomatis yang sedang berjalan?">
                                        @csrf
                                        <button type="submit" class="btn btn-danger btn-sm">Batalkan Uji</button>
                                    </form>
                                @elseif ($runs->first() && in_array($runs->first()->status, [\App\Models\TestCaseAutomationRun::STATUS_FAILED, \App\Models\TestCaseAutomationRun::STATUS_CANCELLED], true))
                                    <form method="POST" action="{{ route('test-cases.automation.run.retry', [$testCase, $runs->first()]) }}"
                                          class="flex" style="gap:12px;flex-wrap:wrap;align-items:center">
                                        @csrf
                                        <input type="hidden" name="headed" value="0">
                                        <button type="submit" class="btn btn-secondary btn-sm">Ulangi Uji Terakhir</button>
                                        <label class="checkbox">
                                            <input type="checkbox" name="headed" value="1" @checked($showBrowser)>
                                            Tampilkan browser
                                        </label>
                                    </form>
                                @endif
                            @endif
                            <form method="POST" action="{{ route('test-cases.automation.reset', $testCase) }}" data-confirm="Hapus rekaman langkah test case ini?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger btn-sm">Hapus Rekaman</button>
                            </form>
                            <span class="small muted">
                                Centang <strong>Tampilkan browser</strong> agar jendela Chromium terlihat di layar
                                computer selama langkah dijalankan. Tanpa centang, browser berjalan tanpa jendela.
                            </span>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <aside class="detail-side">
            <div class="card">
                <div class="card-header">
                    <h2>Riwayat Uji Otomatis</h2>
                    <span class="small muted">{{ $runs->count() }} run</span>
                </div>
                <div class="card-body">
                    @if ($runs->isEmpty())
                        <div class="small muted">Belum ada uji otomatis yang dijalankan.</div>
                    @else
                        <table class="data" id="runsTable">
                            <thead>
                                <tr>
                                    <th>Waktu</th>
                                    <th>Status</th>
                                    <th>Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($runs as $run)
                                    <tr>
                                        <td class="small">
                                            {{ $run->created_at?->format('d/m/Y H:i') }}
                                            @if ($run->duration_ms)
                                                <div class="muted">{{ number_format($run->duration_ms / 1000, 1) }} dtk · {{ $run->steps_total }} langkah</div>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($run->status === \App\Models\TestCaseAutomationRun::STATUS_PASSED)
                                                <span class="badge badge-passed">Passed</span>
                                            @elseif ($run->status === \App\Models\TestCaseAutomationRun::STATUS_RUNNING)
                                                <span class="badge badge-blocked">Berjalan</span>
                                            @else
                                                <span class="badge badge-failed">Failed</span>
                                            @endif
                                        </td>
                                        <td class="small">
                                            {{ $run->message ?: '—' }}
                                            @if ($run->dataset_label || $run->browser || $run->viewport)
                                                <div class="muted">
                                                    @if ($run->dataset_label)Data: {{ $run->dataset_label }} · @endif
                                                    @if ($run->browser){{ $run->browser }}@endif
                                                    @if ($run->viewport) / {{ $run->viewport }}@endif
                                                </div>
                                            @endif
                                            @if ($run->is_flaky)
                                                <div><span class="badge badge-blocked">Flaky · {{ $run->attempts }}x</span></div>
                                            @elseif ($run->attempts > 1)
                                                <div class="muted">{{ $run->attempts }} percobaan</div>
                                            @endif
                                            @if ($run->visual_status === 'different')
                                                <div>
                                                    <span class="badge badge-failed">Visual berbeda {{ number_format((float) $run->diff_percentage, 2) }}%</span>
                                                    @if ($run->diff_path)
                                                        <a href="{{ route('test-cases.automation.run.diff', [$testCase, $run]) }}" target="_blank">Lihat diff</a>
                                                    @endif
                                                </div>
                                            @elseif ($run->visual_status === 'baseline_created')
                                                <div><span class="badge badge-passed">Baseline visual dibuat</span></div>
                                            @elseif ($run->visual_status === 'match')
                                                <div class="muted">Visual cocok dengan baseline</div>
                                            @endif
                                            @if (is_array($run->accessibility) && count($run->accessibility) > 0)
                                                <div class="muted">Aksesibilitas: {{ count($run->accessibility) }} pelanggaran</div>
                                            @endif
                                            @if ($run->visual_status === 'approved')
                                                <div><span class="badge badge-passed">Baseline baru disetujui</span></div>
                                            @endif
                                            @if ($run->visual_status === 'different' && $run->screenshot_path)
                                                <details style="margin-top:6px">
                                                    <summary>Setujui baseline baru</summary>
                                                    <form method="POST" action="{{ route('test-cases.automation.run.approve-baseline', [$testCase, $run]) }}" style="margin-top:6px;display:grid;gap:6px">
                                                        @csrf
                                                        <input type="text" name="reason" required maxlength="500" class="input" placeholder="Alasan perubahan tampilan">
                                                        <button type="submit" class="btn btn-primary btn-sm">Setujui Baseline</button>
                                                    </form>
                                                </details>
                                            @endif
                                            @if (is_array($run->security) && count($run->security) > 0)
                                                <div class="muted">Keamanan: {{ count($run->security) }} pelanggaran</div>
                                                <ul class="small muted" style="margin:4px 0 0 16px">
                                                    @foreach (array_slice($run->security, 0, 3) as $issue)
                                                        <li>[{{ $issue['severity'] ?? '-' }}] {{ $issue['message'] ?? $issue['id'] ?? '' }}</li>
                                                    @endforeach
                                                </ul>
                                            @endif
                                            @if (is_array($run->performance) && ! empty($run->performance['steps']))
                                                @php($slowSteps = array_values(array_filter($run->performance['steps'], fn ($s) => is_array($s) && ! empty($s['exceeded']))))
                                                @if ($slowSteps !== [])
                                                    <div class="muted">Performa lambat: {{ count($slowSteps) }} langkah melewati {{ $run->performance['threshold_ms'] ?? '' }} ms</div>
                                                @endif
                                            @endif
                                            @if (is_array($run->healed_steps) && count($run->healed_steps) > 0)
                                                <div class="muted">Selector dipulihkan: {{ count($run->healed_steps) }}</div>
                                                @php($hasUnapplied = collect($run->healed_steps)->contains(fn ($h) => empty($h['applied'])))
                                                @if ($hasUnapplied)
                                                    <form method="POST" action="{{ route('test-cases.automation.run.apply-healing', [$testCase, $run]) }}" style="margin-top:4px">
                                                        @csrf
                                                        <button type="submit" class="btn btn-secondary btn-sm">Terapkan Selector Hasil Pemulihan</button>
                                                    </form>
                                                @endif
                                            @endif
                                            @if ($run->video_path)
                                                <div class="muted">Video kegagalan tersimpan sebagai evidence</div>
                                            @endif
                                            @if ($run->creator)
                                                <div class="muted">oleh {{ $run->creator->name }}</div>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <div class="small muted" style="margin-top:10px">
                            Hasil uji otomatis otomatis memperbarui hasil test case, riwayat eksekusi, dan menambah
                            screenshot sebagai evidence.
                        </div>
                    @endif
                </div>
            </div>
        </aside>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            document.addEventListener('click', (event) => {
                const button = event.target && event.target.closest ? event.target.closest('.js-step-edit-toggle') : null;
                if (!button) {
                    return;
                }
                const row = document.getElementById(button.dataset.target);
                if (!row) {
                    return;
                }
                const willOpen = row.hasAttribute('hidden');
                if (willOpen) {
                    row.removeAttribute('hidden');
                } else {
                    row.setAttribute('hidden', 'hidden');
                }
                button.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                button.textContent = willOpen ? 'Tutup' : 'Edit';
            });
        })();
    </script>
    <script>
        (function () {
            document.addEventListener('click', async (event) => {
                const button = event.target && event.target.closest ? event.target.closest('.js-check-selector') : null;
                if (!button) {
                    return;
                }
                const form = button.closest('form');
                const input = form ? form.querySelector('input[name="selector"]') : null;
                const resultEl = form ? form.querySelector('.js-check-result') : null;
                const selector = input ? input.value.trim() : '';
                if (!selector) {
                    if (resultEl) {
                        resultEl.textContent = 'Isi selector dulu.';
                    }
                    return;
                }
                const csrf =
                    (document.querySelector('meta[name="csrf-token"]') || {}).content ||
                    (form.querySelector('input[name="_token"]') || {}).value || '';
                const original = button.textContent;
                button.disabled = true;
                button.textContent = 'Mengecek...';
                if (resultEl) {
                    resultEl.textContent = '';
                }
                try {
                    const response = await fetch(button.dataset.url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrf,
                        },
                        body: JSON.stringify({ selector, index: Number(button.dataset.index || 0) }),
                    });
                    const data = await response.json();
                    if (resultEl) {
                        if (data.error) {
                            resultEl.textContent = data.error;
                        } else if (!data.count) {
                            resultEl.textContent = 'Tidak cocok (0 elemen).';
                        } else {
                            resultEl.textContent = `Cocok: ${data.count} elemen, ${data.visible} tampil.`;
                        }
                    }
                } catch (error) {
                    if (resultEl) {
                        resultEl.textContent = 'Gagal mengecek selector.';
                    }
                } finally {
                    button.disabled = false;
                    button.textContent = original;
                }
            });
        })();
    </script>
    <script>
        (function () {
            const statusUrl = @json(route('test-cases.automation.status', $testCase));
            const active = @json(
                (bool) ($recording?->isRecording() || $runs->firstWhere('status', \App\Models\TestCaseAutomationRun::STATUS_RUNNING))
            );

            if (! active) {
                return;
            }

            const liveCount = document.getElementById('liveCount');
            let lastKey = null;

            async function poll() {
                try {
                    const response = await fetch(statusUrl, { headers: { Accept: 'application/json' } });
                    if (!response.ok) {
                        return;
                    }
                    const data = await response.json();
                    const rec = data.recording;
                    const run = data.latest_run;

                    if (liveCount && rec) {
                        liveCount.textContent = rec.step_count;
                    }

                    const key = JSON.stringify([
                        rec ? [rec.status, rec.step_count, rec.recorded_at] : null,
                        run ? [run.id, run.status] : null,
                    ]);

                    if (lastKey === null) {
                        lastKey = key;
                        if (! rec || rec.status !== 'recording') {
                            window.location.reload();
                        }
                        return;
                    }

                    if (key !== lastKey && (! rec || rec.status !== 'recording')) {
                        window.location.reload();
                        return;
                    }
                    lastKey = key;
                } catch (error) {
                    // abaikan gangguan jaringan sesaat
                }
            }

            poll();
            const timer = setInterval(poll, 1500);
            window.addEventListener('beforeunload', () => clearInterval(timer));
        })();
    </script>
@endpush
