@extends('layouts.app')

@section('title', 'Manual Guide')
@section('subtitle', 'Susun panduan penggunaan dari screenshot hasil UAT')

@section('content')
    <div class="page-head">
        <div>
            <h2>Manual Guide</h2>
            <p>Pilih test case yang sudah OK beserta screenshot-nya, lalu unduh sebagai PDF atau PowerPoint.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('manual-guide.history') }}" class="btn btn-secondary">Riwayat Export</a>
            <a href="{{ route('test-cases.index') }}" class="btn btn-secondary">Kembali ke Test Case</a>
        </div>
    </div>

    <div class="card filter-card">
        <div class="card-body">
            <form method="GET" action="{{ route('manual-guide.index') }}">
                <div class="filter-grid">
                    <div class="field col-2">
                        <label for="from">Dari Tanggal</label>
                        <input id="from" type="date" name="from" value="{{ $filters['from'] }}" class="input">
                    </div>
                    <div class="field col-2">
                        <label for="to">Sampai Tanggal</label>
                        <input id="to" type="date" name="to" value="{{ $filters['to'] }}" class="input">
                    </div>
                    <div class="field col-3">
                        <label for="project_id">Dokumen / Proyek UAT</label>
                        <select id="project_id" name="project_id" class="select">
                            <option value="">Semua proyek</option>
                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}" @selected((int) $filters['project_id'] === $project->id)>{{ $project->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-2">
                        <label for="result">Hasil UAT</label>
                        <select id="result" name="result" class="select">
                            <option value="all" @selected($result === 'all' || $result === '')>Semua hasil</option>
                            @foreach (\App\Models\TestCase::RESULTS as $option)
                                <option value="{{ $option }}" @selected($result === $option)>{{ $option }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label for="module">Modul</label>
                        <select id="module" name="module" class="select">
                            <option value="">Semua modul</option>
                            @foreach ($modules as $module)
                                <option value="{{ $module }}" @selected($filters['module'] === $module)>{{ $module }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-6">
                        <label for="q">Pencarian</label>
                        <input id="q" type="search" name="q" value="{{ $filters['q'] }}" class="input" placeholder="Test ID, skenario, fungsi…">
                    </div>
                    <div class="field col-3">
                        <label>&nbsp;</label>
                        <div class="flex">
                            <button type="submit" class="btn btn-primary" style="flex:1">Terapkan</button>
                            <a href="{{ route('manual-guide.index') }}" class="btn btn-secondary">Reset</a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    @php $openFindingTotal = $cases->sum(fn ($case) => $case->findings->filter->isOpen()->count()); @endphp

    @if ($openFindingTotal > 0)
        <div class="alert alert-warning">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4"/><path d="M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
            <div>
                Masih ada <strong>{{ $openFindingTotal }} temuan terbuka</strong> pada test case yang lolos filter.
                Panduan tetap bisa dibuat, tetapi pertimbangkan menyelesaikan temuan terlebih dahulu.
                <a href="{{ route('findings.index', ['status' => 'terbuka']) }}">Lihat temuan</a>.
            </div>
        </div>
    @endif

    <div class="alert alert-info">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
        <div>Hanya test case yang memiliki <strong>file gambar evidence</strong> yang dapat dijadikan manual guide. Unggah screenshot pada halaman detail test case terlebih dahulu.</div>
    </div>

    <form method="GET" action="{{ route('manual-guide.download') }}" id="guideForm">
        <input type="hidden" name="project_id" value="{{ $filters['project_id'] }}">

        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Pilih Test Case</h2>
                    <p>{{ $cases->count() }} test case dengan screenshot sesuai filter.</p>
                </div>
                @if ($cases->isNotEmpty())
                    <label class="checkbox">
                        <input type="checkbox" id="guideCheckAll" checked>
                        Pilih semua
                    </label>
                @endif
            </div>

            @if ($cases->isEmpty())
                <div class="card-body">
                    <div class="empty">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/></svg>
                        <h3>Belum ada screenshot</h3>
                        <p>Belum ada test case dengan file gambar evidence pada filter ini. Unggah screenshot dari halaman detail test case, atau ubah filter hasil UAT.</p>
                        <a href="{{ route('test-cases.index') }}" class="btn btn-primary">Buka Daftar Test Case</a>
                    </div>
                </div>
            @else
                <div class="table-wrap">
                    <table class="data">
                        <thead>
                            <tr>
                                <th scope="col" style="width:36px"></th>
                                <th scope="col" style="width:92px">Screenshot</th>
                                <th scope="col">Test Case</th>
                                <th scope="col">Hasil</th>
                                <th scope="col">Screenshot</th>
                                <th scope="col">Tester</th>
                                <th scope="col">Tanggal Uji</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($cases as $case)
                                @php
                                    $images = $case->evidences->filter(fn ($evidence) => $evidence->isImage())->values();
                                    $firstImage = $images->first();
                                @endphp
                                <tr>
                                    <td>
                                        <input type="checkbox" class="guide-checkbox" name="ids[]" value="{{ $case->id }}" checked>
                                    </td>
                                    <td>
                                        <a href="{{ route('test-cases.evidence.preview', [$case, $firstImage]) }}" target="_blank" rel="noopener">
                                            <img src="{{ route('test-cases.evidence.preview', [$case, $firstImage]) }}" alt="Screenshot {{ $case->test_id }}" class="guide-thumb">
                                        </a>
                                    </td>
                                    <td>
                                        <div class="cell-title">{{ $case->function_name ?: $case->script_test }}</div>
                                        <div class="cell-sub">{{ $case->module }} · {{ $case->test_id }}</div>
                                        @php $caseOpenFindings = $case->findings->filter->isOpen()->count(); @endphp
                                        @if ($caseOpenFindings > 0)
                                            <div style="margin-top:4px"><span class="badge badge-failed">{{ $caseOpenFindings }} temuan terbuka</span></div>
                                        @endif
                                        @if ($images->count() > 1)
                                            <details style="margin-top:6px">
                                                <summary class="small muted" style="cursor:pointer">Pilih gambar ({{ $images->count() }})</summary>
                                                <div style="margin-top:6px">
                                                    @foreach ($images as $image)
                                                        <label class="checkbox small" style="display:flex;gap:6px;align-items:flex-start;margin-bottom:4px">
                                                            <input type="checkbox" name="evidence[{{ $case->id }}][]" value="{{ $image->id }}" checked>
                                                            <span>{{ $image->guide_caption ?: $image->original_name }}</span>
                                                        </label>
                                                    @endforeach
                                                </div>
                                            </details>
                                        @else
                                            <div class="small muted" style="margin-top:4px">1 gambar akan dipakai.</div>
                                        @endif
                                    </td>
                                    <td><x-result-badge :result="$case->result" /></td>
                                    <td class="cell-muted">{{ $images->count() }} gambar</td>
                                    <td class="cell-muted">{{ $case->tester_name ?: '—' }}</td>
                                    <td class="cell-muted nowrap">{{ $case->test_date?->format('d/m/Y') ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($cases->isNotEmpty())
            <div class="card mt-3">
                <div class="card-header">
                    <div>
                        <h2>Pengaturan &amp; Format</h2>
                        <p>Judul dan subjudul akan muncul pada halaman sampul manual guide.</p>
                    </div>
                </div>
                <div class="card-body">
                    <div class="form-grid">
                        <div class="field col-6">
                            <label for="title">Judul Manual Guide</label>
                            <input id="title" type="text" name="title" value="{{ old('title', $guideDefaults['title']) }}" class="input" placeholder="Manual Guide - AI Regulation Search">
                            <div class="hint">Kosongkan untuk memakai judul otomatis dari proyek.</div>
                        </div>

                        <div class="field col-6">
                            <label for="subtitle">Subjudul</label>
                            <input id="subtitle" type="text" name="subtitle" value="{{ old('subtitle', $guideDefaults['subtitle']) }}" class="input" placeholder="Panduan langkah demi langkah berdasarkan hasil UAT">
                        </div>

                        <div class="field col-12">
                            <label>Format Unduhan</label>
                            <div class="period-pills">
                                <label class="period-pill active">
                                    <input type="radio" name="format" value="pdf" @checked(request('format', $guideDefaults['format']) === 'pdf')>
                                    PDF (siap cetak)
                                </label>
                                <label class="period-pill">
                                    <input type="radio" name="format" value="pptx" @checked(request('format', $guideDefaults['format']) === 'pptx')>
                                    PowerPoint (.pptx)
                                </label>
                            </div>
                        </div>

                        <div class="field col-12">
                            <label>Narasi Langkah</label>
                            <div class="period-pills">
                                <label class="period-pill active">
                                    <input type="radio" name="narration" value="standard" @checked(request('narration', $guideDefaults['narration']) === 'standard')>
                                    Standar (dari test case)
                                </label>
                                <label class="period-pill">
                                    <input type="radio" name="narration" value="ai" @checked(request('narration', $guideDefaults['narration']) === 'ai') @disabled(! $aiReady)>
                                    AI — MiniMax M3
                                </label>
                            </div>
                            <div class="hint">
                                @if ($aiReady)
                                    AI menulis ulang langkah pengujian menjadi panduan penggunaan yang lebih ramah, berdasarkan data test case dan jumlah screenshot.
                                @else
                                    Isi <span class="code-inline">MINIMAX_API_KEY</span> pada <span class="code-inline">.env</span> untuk mengaktifkan narasi AI.
                                @endif
                            </div>
                        </div>

                        <div class="field col-12">
                            <label>Bagian yang Disertakan</label>
                            <div class="flex" style="gap:16px;flex-wrap:wrap">
                                <input type="hidden" name="include_checklist" value="0">
                                <label class="checkbox"><input type="checkbox" name="include_checklist" value="1" @checked($guideDefaults['include_checklist'])> Checklist eksekusi</label>
                                <input type="hidden" name="include_notes" value="0">
                                <label class="checkbox"><input type="checkbox" name="include_notes" value="1" @checked($guideDefaults['include_notes'])> Catatan pengujian</label>
                                <input type="hidden" name="include_findings" value="0">
                                <label class="checkbox"><input type="checkbox" name="include_findings" value="1" @checked($guideDefaults['include_findings'])> Ringkasan temuan</label>
                            </div>
                        </div>

                        <div class="field col-12">
                            <label>Opsi Tambahan</label>
                            <div class="flex" style="gap:16px;flex-wrap:wrap">
                                <label class="checkbox"><input type="checkbox" name="split" value="1"> Pecah per modul (ZIP)</label>
                                <label class="checkbox"><input type="checkbox" name="with_qr" value="1"> Sertakan QR ke link digital</label>
                                <label class="checkbox"><input type="checkbox" name="background" value="1"> Proses di background</label>
                            </div>
                            <div class="hint">QR membuat share link publik berlaku 30 hari dan ditampilkan pada sampul PDF. Proses background cocok untuk dokumen besar; file muncul di riwayat setelah selesai.</div>
                        </div>

                        <div class="field col-12">
                            <label for="export_modules">Batasi Modul (opsional)</label>
                            <select id="export_modules" name="export_modules[]" class="select" multiple size="4">
                                @foreach ($modules as $module)
                                    <option value="{{ $module }}" @selected(in_array($module, (array) old('export_modules', []), true))>{{ $module }}</option>
                                @endforeach
                            </select>
                            <div class="hint">Kosongkan untuk mengekspor semua modul dari test case terpilih.</div>
                        </div>

                        <div class="field col-4">
                            <label for="version">Versi</label>
                            <input id="version" type="text" name="version" value="{{ old('version') }}" class="input" maxlength="30" placeholder="v1.0">
                            <div class="hint">Opsional, ditampilkan pada riwayat export.</div>
                        </div>

                        <div class="field col-4">
                            <label for="status">Status Dokumen</label>
                            <select id="status" name="status" class="select">
                                <option value="draft" @selected(old('status', 'draft') === 'draft')>Draf</option>
                                <option value="final" @selected(old('status') === 'final')>Final</option>
                            </select>
                        </div>

                        <div class="field col-4">
                            <label for="change_note">Catatan Perubahan</label>
                            <input id="change_note" type="text" name="change_note" value="{{ old('change_note') }}" class="input" maxlength="1000" placeholder="Contoh: Penambahan modul laporan">
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" formaction="{{ route('manual-guide.preview') }}" formtarget="_blank" class="btn btn-secondary">
                            Pratinjau
                        </button>
                        <button type="submit" class="btn btn-primary">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/></svg>
                            Buat Manual Guide
                        </button>
                    </div>
                </div>
            </div>
        @endif
    </form>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var checkAll = document.getElementById('guideCheckAll');
            var boxes = Array.prototype.slice.call(document.querySelectorAll('.guide-checkbox'));

            if (checkAll) {
                checkAll.addEventListener('change', function () {
                    boxes.forEach(function (box) { box.checked = checkAll.checked; });
                });

                boxes.forEach(function (box) {
                    box.addEventListener('change', function () {
                        checkAll.checked = boxes.length > 0 && boxes.every(function (item) { return item.checked; });
                    });
                });
            }
        });
    </script>
@endpush
