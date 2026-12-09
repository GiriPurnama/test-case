@extends('layouts.app')

@section('title', 'Import Test Case')
@section('subtitle', 'Unggah test case dari file Excel atau CSV')

@section('content')
    <div class="page-head">
        <div>
            <h2>Import Test Case</h2>
            <p>Impor banyak test case sekaligus dari file Excel (.xlsx/.xls) atau CSV.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('test-cases.template') }}" class="btn btn-secondary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/></svg>
                Download Template
            </a>
            <a href="{{ route('test-cases.index') }}" class="btn btn-secondary">Kembali</a>
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Unggah File</h2>
                    <p>Header kolom akan dideteksi otomatis (bahasa Indonesia atau Inggris).</p>
                </div>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('test-cases.import.store') }}" enctype="multipart/form-data">
                    @csrf

                    <div class="form-grid">
                        <div class="field col-12">
                            <label for="file">File Test Case <span class="required">*</span></label>
                            <input id="file" type="file" name="file" class="input @error('file') is-invalid @enderror" accept=".xlsx,.xls,.csv" required>
                            <div class="hint">Format .xlsx, .xls, atau .csv. Maksimal 5 MB.</div>
                            @error('file')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-7">
                            <label for="test_project_id">Dokumen / Proyek UAT <span class="required">*</span></label>
                            <select id="test_project_id" name="test_project_id" class="select @error('test_project_id') is-invalid @enderror" required>
                                <option value="">Pilih proyek…</option>
                                @foreach ($projects as $project)
                                    <option value="{{ $project->id }}" @selected((int) old('test_project_id') === $project->id)>{{ $project->name }}</option>
                                @endforeach
                            </select>
                            @error('test_project_id')<div class="error-text">{{ $message }}</div>@enderror
                            @if ($projects->isEmpty())
                                <div class="hint">Belum ada proyek. <a href="{{ route('projects.create') }}">Buat proyek UAT</a> terlebih dahulu.</div>
                            @endif
                        </div>

                        <div class="field col-5">
                            <label for="test_date">Tanggal Uji Default</label>
                            <input id="test_date" type="date" name="test_date" value="{{ old('test_date', $defaultDate) }}" class="input">
                            <div class="hint">Dipakai jika kolom Tanggal Uji kosong.</div>
                            @error('test_date')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-12">
                            <label for="mode">Mode Import</label>
                            <select id="mode" name="mode" class="select @error('mode') is-invalid @enderror">
                                <option value="create" @selected(old('mode', 'create') === 'create')>Buat test case baru (selalu menambah)</option>
                                <option value="update" @selected(old('mode') === 'update')>Perbarui berdasarkan Test ID (upsert)</option>
                            </select>
                            <div class="hint">Mode perbarui mencocokkan <strong>Test ID</strong> pada proyek yang sama: baris yang cocok akan diperbarui, baris baru tetap ditambahkan.</div>
                            @error('mode')<div class="error-text">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="alert alert-info mt-3">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                        <div>Baris tanpa <strong>Test ID</strong> dan <strong>Script Test</strong> akan dilewati. Nilai hasil seperti “Passed”, “Failed”, “Blocked”, atau “Belum Diuji” dikenali otomatis.</div>
                    </div>

                    <div class="form-actions">
                        <a href="{{ route('test-cases.index') }}" class="btn btn-secondary">Batal</a>
                        <button type="submit" formaction="{{ route('test-cases.import.preview') }}" class="btn btn-secondary">Pratinjau Dulu</button>
                        <button type="submit" class="btn btn-primary">Import Sekarang</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="stack">
            <div class="card">
                <div class="card-header">
                    <h2>Petunjuk Import</h2>
                </div>
                <div class="card-body">
                    <div class="steps">
                        <div class="step">Gunakan template yang disediakan, atau file UAT yang sudah ada (misalnya <span class="code-inline">Test_Case_UAT_AI_Regulation_Search_PT_KAI.xlsx</span>).</div>
                        <div class="step">Baris judul dan metadata di atas header akan dilewati otomatis; header dikenali dari kolom <strong>Test ID</strong>.</div>
                        <div class="step">Kolom yang didukung: No, Modul, Kode Fitur, Fungsi / Sub-Modul, Test ID, Ref. BRD / UAT, Type Test, Script Test, Procedure Test, Expected Result, Test Result, Test Explain, Nama Tester, Tanggal Uji, Evidence / Lampiran.</div>
                        <div class="step">Tanggal dapat berupa format Excel, <span class="code-inline">dd/mm/yyyy</span>, atau <span class="code-inline">yyyy-mm-dd</span>.</div>
                        <div class="step">Pilih mode <strong>Perbarui berdasarkan Test ID</strong> untuk re-import file UAT yang sama tanpa membuat duplikat.</div>
                        <div class="step">Centang hasil import pada halaman Test Case; hasilnya langsung muncul di dashboard.</div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Kolom Wajib</h2>
                </div>
                <div class="card-body">
                    <div class="flex" style="flex-wrap:wrap;gap:6px">
                        <span class="badge badge-type">Test ID</span>
                        <span class="badge badge-type">Modul</span>
                        <span class="badge badge-type">Script Test</span>
                    </div>
                    <p class="small muted mt-3 mb-0">Kolom lain bersifat opsional dan dapat dilengkapi setelah import.</p>
                </div>
            </div>
        </div>
    </div>
@endsection
