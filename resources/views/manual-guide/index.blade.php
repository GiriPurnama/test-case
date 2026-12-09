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
                                <th style="width:36px"></th>
                                <th style="width:92px">Screenshot</th>
                                <th>Test Case</th>
                                <th>Hasil</th>
                                <th>Screenshot</th>
                                <th>Tester</th>
                                <th>Tanggal Uji</th>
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
                            <input id="title" type="text" name="title" value="{{ old('title') }}" class="input" placeholder="Manual Guide - AI Regulation Search">
                            <div class="hint">Kosongkan untuk memakai judul otomatis dari proyek.</div>
                        </div>

                        <div class="field col-6">
                            <label for="subtitle">Subjudul</label>
                            <input id="subtitle" type="text" name="subtitle" value="{{ old('subtitle') }}" class="input" placeholder="Panduan langkah demi langkah berdasarkan hasil UAT">
                        </div>

                        <div class="field col-12">
                            <label>Format Unduhan</label>
                            <div class="period-pills">
                                <label class="period-pill active">
                                    <input type="radio" name="format" value="pdf" @checked(request('format', 'pdf') === 'pdf')>
                                    PDF (siap cetak)
                                </label>
                                <label class="period-pill">
                                    <input type="radio" name="format" value="pptx" @checked(request('format') === 'pptx')>
                                    PowerPoint (.pptx)
                                </label>
                            </div>
                        </div>

                        <div class="field col-12">
                            <label>Narasi Langkah</label>
                            <div class="period-pills">
                                <label class="period-pill active">
                                    <input type="radio" name="narration" value="standard" @checked(request('narration', 'standard') === 'standard')>
                                    Standar (dari test case)
                                </label>
                                <label class="period-pill">
                                    <input type="radio" name="narration" value="ai" @checked(request('narration') === 'ai') @disabled(! $aiReady)>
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
                    </div>

                    <div class="form-actions">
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
