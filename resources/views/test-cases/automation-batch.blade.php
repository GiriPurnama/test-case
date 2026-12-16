@extends('layouts.app')

@section('title', 'Uji Otomatis Massal')
@section('subtitle', 'Jalankan semua test case yang sudah direkam')

@section('content')
    <div class="page-head">
        <div>
            <h2>Uji Otomatis Massal</h2>
            <p>Semua test case dengan rekaman langkah dijalankan berurutan, lalu hasilnya diringkas di halaman ini.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('test-cases.index') }}" class="btn btn-secondary">Daftar Test Case</a>
        </div>
    </div>

    <div class="detail-layout">
        <div class="detail-main">
            <div class="card">
                <div class="card-header">
                    <h2>Test Case dengan Rekaman</h2>
                    <span class="small muted">{{ $recordings->count() }} siap dijalankan</span>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('automation.batch.run') }}" class="flex" style="gap:12px;flex-wrap:wrap;align-items:center;margin-bottom:12px">
                        @csrf
                        <input type="hidden" name="headed" value="0">
                        <button type="submit" class="btn btn-primary" @disabled($recordings->isEmpty() || (bool) $activeBatch)>
                            {{ $activeBatch ? 'Uji Massal Sedang Berjalan...' : 'Jalankan Semua ('.$recordings->count().')' }}
                        </button>
                        <label class="checkbox" title="Tampilkan jendela Chromium saat rekaman dijalankan">
                            <input type="checkbox" name="headed" value="1" @checked($showBrowser ?? false)>
                            Tampilkan browser
                        </label>
                    </form>

                    @if ($activeBatch)
                        <form method="POST" action="{{ route('automation.batch.cancel') }}" style="margin-bottom:12px" data-confirm="Batalkan uji massal yang sedang berjalan?">
                            @csrf
                            <button type="submit" class="btn btn-danger btn-sm">Batalkan Uji Massal</button>
                        </form>
                    @endif

                    @if ($activeBatch)
                        <div class="alert alert-success" style="margin-bottom:12px">
                            <div>
                                Uji massal sedang berjalan ({{ $activeBatch->passed_count + $activeBatch->failed_count }} dari
                                {{ $activeBatch->total }} selesai). Halaman ini diperbarui otomatis setelah semua selesai.
                            </div>
                        </div>
                    @endif

                    @if ($recordings->isEmpty())
                        <div class="small muted">
                            Belum ada rekaman langkah. Buka detail test case, klik <strong>Uji Otomatis</strong>, lalu rekam
                            langkahnya terlebih dahulu.
                        </div>
                    @else
                        <div style="overflow-x:auto">
                            <table class="data">
                                <thead>
                                    <tr>
                                        <th>Test ID</th>
                                        <th>Fungsi / Modul</th>
                                        <th>Langkah</th>
                                        <th>Hasil</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($recordings as $recording)
                                        <tr>
                                            <td class="mono small">{{ $recording->testCase->test_id ?: '#'.$recording->testCase->id }}</td>
                                            <td class="small">
                                                {{ $recording->testCase->function_name ?: '—' }}
                                                <div class="muted">{{ $recording->testCase->module }}</div>
                                            </td>
                                            <td class="small">{{ count($recording->displaySteps()) }} langkah</td>
                                            <td><x-result-badge :result="$recording->testCase->result" /></td>
                                            <td>
                                                <a href="{{ route('test-cases.automation.show', $recording->testCase) }}" class="btn btn-secondary btn-sm">Buka</a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            <div class="card" id="scheduleCard">
                <div class="card-header">
                    <h2>Jadwal Uji Massal Otomatis</h2>
                    <span class="small muted">{{ $schedules->count() }} jadwal</span>
                </div>
                <div class="card-body">
                    <p class="small muted" style="margin-top:0">
                        Uji massal dijalankan otomatis oleh scheduler Laravel (<span class="mono">php artisan schedule:run</span> setiap menit).
                        Hasil dikirim sebagai notifikasi ke pembuat jadwal dan pembuat rekaman.
                    </p>
                    <form method="POST" action="{{ route('automation.schedules.store') }}" class="flex" style="gap:8px;flex-wrap:wrap;align-items:flex-end;margin-bottom:12px">
                        @csrf
                        <div class="field">
                            <label for="interval_minutes">Jalankan setiap (menit)</label>
                            <input type="number" id="interval_minutes" name="interval_minutes" min="5" max="10080" step="5" value="60" required class="input">
                        </div>
                        <div class="field">
                            <label for="test_project_id">Proyek</label>
                            <select id="test_project_id" name="test_project_id" class="select">
                                <option value="">Semua proyek terlihat</option>
                                @foreach ($projects as $project)
                                    <option value="{{ $project->id }}">{{ $project->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="btn btn-primary">Tambah Jadwal</button>
                    </form>

                    @if ($schedules->isNotEmpty())
                        <div style="overflow-x:auto">
                            <table class="data">
                                <thead>
                                    <tr>
                                        <th>Interval</th>
                                        <th>Status</th>
                                        <th>Terakhir jalan</th>
                                        <th>Berikutnya</th>
                                        <th style="width:170px">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($schedules as $schedule)
                                        <tr>
                                            <td class="small">{{ $schedule->interval_minutes }} menit</td>
                                            <td>
                                                @if ($schedule->enabled)
                                                    <span class="badge badge-passed">Aktif</span>
                                                @else
                                                    <span class="badge badge-failed">Nonaktif</span>
                                                @endif
                                            </td>
                                            <td class="small">{{ $schedule->last_run_at?->format('d/m/Y H:i') ?: '—' }}</td>
                                            <td class="small">{{ $schedule->next_run_at?->format('d/m/Y H:i') ?: '—' }}</td>
                                            <td>
                                                <div class="flex" style="gap:6px;flex-wrap:wrap">
                                                    <form method="POST" action="{{ route('automation.schedules.toggle', $schedule) }}">
                                                        @csrf
                                                        <button type="submit" class="btn btn-secondary btn-sm">{{ $schedule->enabled ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                                    </form>
                                                    <form method="POST" action="{{ route('automation.schedules.destroy', $schedule) }}" data-confirm="Hapus jadwal ini?">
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
                    @else
                        <div class="small muted">Belum ada jadwal otomatis.</div>
                    @endif
                </div>
            </div>

            @if ($latest)
                <div class="card">
                    <div class="card-header">
                        <h2>Hasil Uji Massal Terakhir</h2>
                        <span class="small muted">{{ $latest->created_at?->format('d/m/Y H:i') }}</span>
                    </div>
                    <div class="card-body">
                        <div style="overflow-x:auto">
                            <table class="data">
                                <thead>
                                    <tr>
                                        <th>Test ID</th>
                                        <th>Status</th>
                                        <th>Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($latest->runs as $run)
                                        <tr>
                                            <td class="mono small">
                                                @if ($run->testCase)
                                                    <a href="{{ route('test-cases.automation.show', $run->testCase) }}">
                                                        {{ $run->testCase->test_id ?: '#'.$run->testCase->id }}
                                                    </a>
                                                @else
                                                    —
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
                                                @if ($run->duration_ms)
                                                    <div class="muted">{{ number_format($run->duration_ms / 1000, 1) }} dtk</div>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <aside class="detail-side">
            <div class="card">
                <div class="card-header">
                    <h2>Riwayat Uji Massal</h2>
                    <span class="small muted">{{ $batches->count() }} batch</span>
                </div>
                <div class="card-body">
                    @if ($batches->isEmpty())
                        <div class="small muted">Belum ada uji massal yang dijalankan.</div>
                    @else
                        <table class="data">
                            <thead>
                                <tr>
                                    <th>Waktu</th>
                                    <th>Status</th>
                                    <th>Ringkasan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($batches as $batch)
                                    <tr>
                                        <td class="small">{{ $batch->created_at?->format('d/m/Y H:i') }}</td>
                                        <td>
                                            @if ($batch->status === \App\Models\TestCaseAutomationBatch::STATUS_RUNNING)
                                                <span class="badge badge-blocked">Berjalan</span>
                                            @else
                                                <span class="badge badge-passed">Selesai</span>
                                            @endif
                                        </td>
                                        <td class="small">
                                            {{ $batch->total }} test case
                                            <div class="muted">
                                                {{ $batch->passed_count }} passed · {{ $batch->failed_count }} failed
                                            </div>
                                            @if ($batch->creator)
                                                <div class="muted">oleh {{ $batch->creator->name }}</div>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            </div>
        </aside>
    </div>
@endsection

@push('scripts')
    @if ($activeBatch)
        <script>
            (function () {
                const statusUrl = @json(route('automation.batch.status'));
                let finished = false;

                async function poll() {
                    if (finished) {
                        return;
                    }
                    try {
                        const response = await fetch(statusUrl, { headers: { Accept: 'application/json' } });
                        if (!response.ok) {
                            return;
                        }
                        const data = await response.json();
                        if (!data.batch || data.batch.status !== 'running') {
                            finished = true;
                            window.location.reload();
                        }
                    } catch (error) {
                        // abaikan gangguan jaringan sesaat
                    }
                }

                const timer = setInterval(poll, 2000);
                window.addEventListener('beforeunload', () => clearInterval(timer));
            })();
        </script>
    @endif
@endpush
