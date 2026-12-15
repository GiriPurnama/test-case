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
                        merekam setiap klik, isian, pilihan, dan tombol Enter. Setelah selesai, klik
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
                        <div class="field" style="flex:1;min-width:220px">
                            <label for="expected_text">Teks yang Diharapkan (opsional)</label>
                            <input type="text" id="expected_text" name="expected_text" maxlength="255"
                                   placeholder="mis. Dashboard"
                                   value="{{ old('expected_text', $recording?->expected_text) }}">
                            <div class="hint">Uji dinyatakan lulus bila teks ini tampil di halaman akhir.</div>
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

            <div class="card" id="recordingCard">
                <div class="card-header">
                    <h2>Langkah Terekam</h2>
                    <span class="small muted" id="recordingState">
                        @if (! $recording)
                            Belum ada rekaman
                        @elseif ($recording->isRecording())
                            Merekam... <span id="liveCount">{{ count($recording->stepList()) }}</span> langkah
                        @elseif ($recording->status === \App\Models\TestCaseRecording::STATUS_FAILED)
                            Gagal
                        @else
                            {{ count($recording->stepList()) }} langkah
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

                    @if ($recording && $recording->stepList() !== [])
                        <div style="overflow-x:auto">
                            <table class="data" id="stepsTable">
                                <thead>
                                    <tr>
                                        <th style="width:44px">#</th>
                                        <th style="width:90px">Aksi</th>
                                        <th>Target</th>
                                        <th>Nilai</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($recording->stepList() as $i => $step)
                                        <tr>
                                            <td>{{ $i + 1 }}</td>
                                            <td><span class="badge badge-blocked">{{ $step['action'] ?? '-' }}</span></td>
                                            <td class="mono small">{{ $step['selector'] ?? '-' }}</td>
                                            <td class="small">
                                                @if (! empty($step['value']))
                                                    {{ $step['value'] }}
                                                @elseif (! empty($step['key']))
                                                    {{ $step['key'] }}
                                                @elseif (! empty($step['text']))
                                                    {{ $step['text'] }}
                                                @else
                                                    —
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @elseif ($recording?->isRecorded() === false && $recording?->isRecording())
                        <div class="small muted">Belum ada langkah. Lakukan aksi di jendela perekam.</div>
                    @else
                        <div class="small muted">Belum ada langkah terekam. Mulai rekam di panel atas.</div>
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
