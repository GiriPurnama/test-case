@extends('layouts.app')

@php
    $isEdit = $testCase->exists;
    $isCopy = isset($source);
    $action = $isEdit ? route('test-cases.update', $testCase) : route('test-cases.store');
    $cancelUrl = $isEdit || $isCopy ? route('test-cases.show', $isCopy ? $source : $testCase) : route('test-cases.index');
@endphp

@section('title', $isEdit ? 'Edit Test Case' : ($isCopy ? 'Copy Test Case' : 'Test Case Baru'))
@section('subtitle', $isEdit ? 'Perbarui detail dan hasil eksekusi test case' : ($isCopy ? 'Salin test case yang ada lalu ubah sesuai kebutuhan' : 'Catat test case harian baru'))

@section('content')
    <div class="page-head">
        <div>
            <h2>{{ $isEdit ? 'Edit Test Case' : ($isCopy ? 'Copy Test Case' : 'Buat Test Case Baru') }}</h2>
            <p>{{ $isEdit ? 'Perubahan akan langsung terlihat pada dashboard dan laporan export.' : ($isCopy ? 'Data di bawah disalin dari test case sumber. Ubah sesuai kebutuhan, lalu simpan sebagai test case baru.' : 'Isi detail skenario pengujian, lalu catat hasil eksekusinya.') }}</p>
        </div>
        <div class="page-actions">
            <a href="{{ $cancelUrl }}" class="btn btn-secondary">Kembali</a>
        </div>
    </div>

    @if ($isCopy)
        <div class="alert alert-info">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
            <div>
                Menyalin dari <strong>{{ $source->test_id ?: 'Test Case #'.$source->id }}</strong> — {{ $source->function_name ?: $source->module }}.
                Test ID sudah ditambahi <span class="code-inline">-COPY</span>, hasil eksekusi direset ke <strong>Belum Diuji</strong>, dan perubahan baru tersimpan setelah Anda menekan tombol simpan.
            </div>
        </div>
    @endif

    <form method="POST" action="{{ $action }}" enctype="multipart/form-data">
        @csrf
        @if ($isEdit)
            @method('PUT')
        @endif

        <div class="card">
            <div class="card-body">
                <div class="form-section">
                    <div class="form-section-title"><span class="dot"></span> Identitas Test Case</div>
                    <div class="form-grid">
                        <div class="field col-6">
                            <label for="test_project_id">Dokumen / Proyek UAT</label>
                            <select id="test_project_id" name="test_project_id" class="select @error('test_project_id') is-invalid @enderror">
                                <option value="">— Tanpa proyek —</option>
                                @foreach ($projects as $project)
                                    <option value="{{ $project->id }}" @selected((int) old('test_project_id', $testCase->test_project_id) === $project->id)>{{ $project->name }}</option>
                                @endforeach
                            </select>
                            @error('test_project_id')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-2">
                            <label for="no">No</label>
                            <input id="no" type="number" name="no" min="1" value="{{ old('no', $testCase->no) }}" class="input @error('no') is-invalid @enderror">
                            @error('no')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-2">
                            <label for="type">Jenis Test <span class="required">*</span></label>
                            <select id="type" name="type" class="select @error('type') is-invalid @enderror" required>
                                @foreach (\App\Models\TestCase::TYPES as $type)
                                    <option value="{{ $type }}" @selected(old('type', $testCase->type) === $type)>{{ $type }}</option>
                                @endforeach
                            </select>
                            @error('type')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-2">
                            <label for="risk_level">Level Risiko</label>
                            <select id="risk_level" name="risk_level" class="select">
                                @foreach (\App\Models\TestCase::RISK_LEVELS as $value => $label)
                                    <option value="{{ $value }}" @selected(old('risk_level', $testCase->risk_level ?: 'medium') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="field col-2">
                            <label for="regression_flag">Regresi</label>
                            <label class="small" style="display:flex;align-items:center;gap:6px;height:38px">
                                <input type="checkbox" id="regression_flag" name="regression_flag" value="1" @checked(old('regression_flag', $testCase->regression_flag))>
                                Termasuk paket regresi
                            </label>
                        </div>

                        <div class="field col-2">
                            <label for="feature_code">Kode Fitur</label>
                            <input id="feature_code" type="text" name="feature_code" value="{{ old('feature_code', $testCase->feature_code) }}" class="input" placeholder="F-07">
                            @error('feature_code')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-6">
                            <label for="module">Modul <span class="required">*</span></label>
                            <input id="module" type="text" name="module" value="{{ old('module', $testCase->module) }}" class="input @error('module') is-invalid @enderror" placeholder="Modul 1: Tanya-Jawab Regulasi" required>
                            @error('module')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-3">
                            <label for="test_id">Test ID <span class="required">*</span></label>
                            <input id="test_id" type="text" name="test_id" value="{{ old('test_id', $testCase->test_id) }}" class="input @error('test_id') is-invalid @enderror" placeholder="F07-01" required>
                            @error('test_id')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-3">
                            <label for="reference">Ref. BRD / UAT</label>
                            <input id="reference" type="text" name="reference" value="{{ old('reference', $testCase->reference) }}" class="input" placeholder="U-01">
                            @error('reference')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-3">
                            <label for="build_version">Build Version</label>
                            <input id="build_version" type="text" name="build_version" value="{{ old('build_version', $testCase->build_version) }}" class="input" placeholder="v1.16.1">
                            @error('build_version')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-3">
                            <label for="environment">Environment</label>
                            <input id="environment" type="text" name="environment" value="{{ old('environment', $testCase->environment) }}" class="input" placeholder="QA / Staging">
                            @error('environment')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-12">
                            <label for="function_name">Fungsi / Sub-Modul</label>
                            <input id="function_name" type="text" name="function_name" value="{{ old('function_name', $testCase->function_name) }}" class="input" placeholder="Retrieval Hibrida">
                            @error('function_name')<div class="error-text">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <div class="form-section-title"><span class="dot"></span> Skenario &amp; Langkah Pengujian</div>
                    <div class="form-grid">
                        <div class="field col-12">
                            <label for="script_test">Script Test (Skenario Uji) <span class="required">*</span></label>
                            <textarea id="script_test" name="script_test" class="textarea @error('script_test') is-invalid @enderror" rows="3" placeholder="Tuliskan skenario pengujian…" required>{{ old('script_test', $testCase->script_test) }}</textarea>
                            @error('script_test')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-6">
                            <label for="test_suite_id">Suite / Folder</label>
                            <select id="test_suite_id" name="test_suite_id" class="select">
                                <option value="">Tanpa suite</option>
                                @foreach (($suites ?? collect()) as $suite)
                                    <option value="{{ $suite->id }}" @selected((string) old('test_suite_id', $testCase->test_suite_id) === (string) $suite->id)>{{ $suite->project?->name }} — {{ $suite->pathLabel() }}</option>
                                @endforeach
                            </select>
                            <div class="hint">Kelola suite di halaman detail proyek.</div>
                            @error('test_suite_id')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-6">
                            <label for="procedure_test">Procedure Test (Langkah Pengujian)</label>
                            <textarea id="procedure_test" name="procedure_test" class="textarea" rows="6" placeholder="1. Login&#10;2. Buka halaman…&#10;3. Periksa hasil…">{{ old('procedure_test', $testCase->procedure_test) }}</textarea>
                            @error('procedure_test')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-6">
                            <label for="datasets_text">Data Uji Terparameter (satu baris satu dataset)</label>
                            <textarea id="datasets_text" name="datasets_text" class="textarea" rows="3" placeholder="Login valid: email=admin@testcase.test, password=rahasia&#10;Login kosong: email=, password=">{{ old('datasets_text', \App\Models\TestCase::datasetsToText($testCase->datasets)) }}</textarea>
                            <div class="hint">Format: <code>Nama: kunci=nilai, kunci2=nilai</code>. Tiap baris menjadi satu set data uji.</div>
                            @error('datasets_text')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-6">
                            <label for="expected_result">Expected Result (Hasil yang Diharapkan)</label>
                            <textarea id="expected_result" name="expected_result" class="textarea" rows="6" placeholder="Tuliskan hasil yang diharapkan…">{{ old('expected_result', $testCase->expected_result) }}</textarea>
                            @error('expected_result')<div class="error-text">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <div class="form-section-title"><span class="dot"></span> Hasil Eksekusi</div>
                    <div class="form-grid">
                        <div class="field col-3">
                            <label for="result">Test Result <span class="required">*</span></label>
                            <select id="result" name="result" class="select @error('result') is-invalid @enderror" required>
                                @foreach (\App\Models\TestCase::RESULTS as $result)
                                    <option value="{{ $result }}" @selected(old('result', $testCase->result) === $result)>{{ $result }}</option>
                                @endforeach
                            </select>
                            @error('result')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-3">
                            <label for="test_date">Tanggal Uji</label>
                            <input id="test_date" type="date" name="test_date" value="{{ old('test_date', $testCase->test_date?->format('Y-m-d')) }}" class="input @error('test_date') is-invalid @enderror">
                            <div class="hint">Kosongkan jika belum diuji.</div>
                            @error('test_date')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-3">
                            <label for="tester_name">Nama Tester</label>
                            <input id="tester_name" type="text" name="tester_name" value="{{ old('tester_name', $testCase->tester_name) }}" class="input" placeholder="Nama penguji">
                            @error('tester_name')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-12">
                            <label for="evidence">Evidence / Lampiran (Link)</label>
                            <input id="evidence" type="text" name="evidence" value="{{ old('evidence', $testCase->evidence) }}" class="input" placeholder="Link screenshot / dokumen">
                            <div class="hint">Untuk mengunggah gambar, PDF, Word, atau Excel, simpan test case lalu gunakan panel <strong>File Evidence</strong> di halaman detail.</div>
                            @error('evidence')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-12">
                            <label for="actual_result">Test Explain (Catatan / Aktual Hasil)</label>
                            <textarea id="actual_result" name="actual_result" class="textarea" rows="3" placeholder="Jelaskan hasil aktual pengujian…">{{ old('actual_result', $testCase->actual_result) }}</textarea>
                            @error('actual_result')<div class="error-text">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="{{ $cancelUrl }}" class="btn btn-secondary">Batal</a>
                    <button type="submit" class="btn btn-primary">{{ $isEdit ? 'Simpan Perubahan' : 'Simpan Test Case' }}</button>
                </div>
            </div>
        </div>
    </form>
@endsection
