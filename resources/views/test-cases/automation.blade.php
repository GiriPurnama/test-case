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
                        terenkripsi dan disamarkan di halaman ini. Setelah selesai, klik
                        <strong>Selesai Rekam</strong> di pojok kanan bawah jendela perekam.
                    </p>

                    <form method="POST" action="{{ route('test-cases.automation.record', $testCase) }}" class="bulk-fields" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end">
                        @csrf
                        <div class="field" style="flex:2;min-width:280px">
                            <label for="start_url">URL Awal Aplikasi</label>
                            <input type="url" id="start_url" name="start_url" required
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
                                <input type="text" id="expected_text" name="expected_text" maxlength="255"
                                       placeholder="mis. Dashboard"
                                       value="{{ old('expected_text', $recording->expected_text) }}">
                            </div>
                            <div class="field">
                                <label for="expected_url">URL halaman memuat</label>
                                <input type="text" id="expected_url" name="expected_url" maxlength="500"
                                       placeholder="mis. /dashboard"
                                       value="{{ old('expected_url', $recording->expected_url) }}">
                            </div>
                            <div class="field">
                                <label for="expected_selector">Elemen tampil (selector)</label>
                                <input type="text" id="expected_selector" name="expected_selector" maxlength="1000"
                                       placeholder="mis. #dashboard atau h1:has-text(&quot;Beranda&quot;)"
                                       value="{{ old('expected_selector', $recording->expected_selector) }}">
                            </div>
                            <div class="field">
                                <label for="expected_value_selector">Selector kolom input</label>
                                <input type="text" id="expected_value_selector" name="expected_value_selector" maxlength="1000"
                                       placeholder="mis. #email"
                                       value="{{ old('expected_value_selector', $recording->expected_value_selector) }}">
                            </div>
                            <div class="field">
                                <label for="expected_value">Nilai input yang diharapkan</label>
                                <input type="text" id="expected_value" name="expected_value" maxlength="255"
                                       placeholder="mis. tester@example.com"
                                       value="{{ old('expected_value', $recording->expected_value) }}">
                            </div>
                            <div class="field" style="align-self:end">
                                <button type="submit" class="btn btn-primary" @disabled($recording->isRecording())>Simpan Pengecekan</button>
                            </div>
                        </form>
                    </div>
                </div>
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
                                Jendela perekam sedang terbuka. Lakukan pengujian manual di jendela itu lalu klik
                                <strong>Selesai Rekam</strong>. Halaman ini memperbarui daftar langkah otomatis.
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
                                                    <details>
                                                        <summary class="btn btn-secondary btn-sm">Edit</summary>
                                                        <div style="margin-top:8px;min-width:220px">
                                                            <form method="POST" action="{{ route('test-cases.automation.steps.update', [$testCase, $i]) }}" style="display:grid;gap:4px;margin-bottom:6px;min-width:220px">
                                                                @csrf
                                                                @method('PUT')
                                                                @if ($action !== 'wait')
                                                                    <label class="small muted" style="display:block">Selector</label>
                                                                    <input type="text" name="selector" value="{{ $step['selector'] ?? '' }}" style="width:100%;box-sizing:border-box;margin-bottom:6px">
                                                                @endif
                                                                @if ($action === 'press' || ! empty($step['key']))
                                                                    <label class="small muted" style="display:block">Tombol</label>
                                                                    <input type="text" name="key" value="{{ $step['key'] ?? '' }}" style="width:100%;box-sizing:border-box;margin-bottom:6px">
                                                                @endif
                                                                @if (in_array($action, ['fill', 'select', 'wait', 'press'], true))
                                                                    <label class="small muted" style="display:block">{{ $action === 'wait' ? 'Lama tunggu (ms)' : 'Nilai' }}</label>
                                                                    <input type="text" name="value"
                                                                           value="{{ $action === 'wait' || empty($step['secret']) ? ($step['value'] ?? '') : '' }}"
                                                                           placeholder="{{ ! empty($step['secret']) ? 'Kosongkan untuk tidak mengubah' : '' }}"
                                                                           style="width:100%;box-sizing:border-box;margin-bottom:6px">
                                                                @endif
                                                                <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                                                            </form>
                                                            <form method="POST" action="{{ route('test-cases.automation.steps.destroy', [$testCase, $i]) }}" data-confirm="Hapus langkah {{ $i + 1 }}?" style="margin-top:6px">
                                                                @csrf
                                                                @method('DELETE')
                                                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                                            </form>
                                                        </div>
                                                    </details>
                                                @endif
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
                                <input type="number" id="duration" name="duration" min="100" max="60000" step="100" value="1000" required>
                            </div>
                            <button type="submit" class="btn btn-secondary">Tambah Tunggu</button>
                        </form>
                    @endif

                    @if ($recording)
                        <div class="flex" style="gap:8px;flex-wrap:wrap;margin-top:14px">
                            @if ($recording->isRecorded())
                                <form method="POST" action="{{ route('test-cases.automation.run', $testCase) }}">
                                    @csrf
                                    @php($isRunning = $runs->firstWhere('status', \App\Models\TestCaseAutomationRun::STATUS_RUNNING))
                                    <button type="submit" class="btn btn-primary" @disabled((bool) $isRunning)>
                                        {{ $isRunning ? 'Sedang Menjalankan...' : 'Jalankan Otomatis' }}
                                    </button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('test-cases.automation.reset', $testCase) }}" data-confirm="Hapus rekaman langkah test case ini?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger btn-sm">Hapus Rekaman</button>
                            </form>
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
