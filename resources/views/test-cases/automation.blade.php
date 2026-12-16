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
                        terenkripsi dan disamarkan di halaman ini. Klik <strong>Tandai Pengecekan</strong> lalu pilih
                        elemen di halaman untuk menyimpan teks, URL, dan selector sebagai pengecekan hasil. Setelah selesai, klik
                        <strong>Selesai Rekam</strong> di pojok kanan bawah jendela perekam atau <strong>Berhenti Rekam</strong> di halaman ini.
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
                                                        <div style="margin-top:8px;min-width:240px">
                                                            <form method="POST" action="{{ route('test-cases.automation.steps.update', [$testCase, $i]) }}" style="display:grid;gap:4px;margin-bottom:6px;min-width:240px">
                                                                @csrf
                                                                @method('PUT')
                                                                <label class="small muted" style="display:block">Aksi</label>
                                                                <select name="action" style="width:100%;box-sizing:border-box;margin-bottom:6px">
                                                                    @foreach (['click', 'fill', 'select', 'check', 'uncheck', 'press', 'wait'] as $actionOption)
                                                                        <option value="{{ $actionOption }}" @selected($action === $actionOption)>{{ $actionOption }}</option>
                                                                    @endforeach
                                                                </select>
                                                                <label class="small muted" style="display:block">Selector / Kelas</label>
                                                                <input type="text" name="selector" value="{{ $step['selector'] ?? '' }}" style="width:100%;box-sizing:border-box;margin-bottom:4px">
                                                                <div class="flex" style="gap:4px;margin-bottom:6px;align-items:center">
                                                                    <button type="button" class="btn btn-secondary btn-sm js-check-selector"
                                                                            data-url="{{ route('test-cases.automation.selector-check', $testCase) }}"
                                                                            data-index="{{ $i }}">Cek Selector</button>
                                                                    <span class="small muted js-check-result" style="min-width:0"></span>
                                                                </div>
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
                                                            <div class="flex" style="gap:6px;margin-top:6px;flex-wrap:wrap">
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
