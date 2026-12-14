@extends('layouts.app')

@section('title', 'Import Temuan UAT')
@section('subtitle', 'Masukkan temuan dari file CSV atau Excel')

@section('content')
    <div class="page-head">
        <div>
            <h2>Import Temuan</h2>
            <p>Unggah CSV/Excel, tinjau pratinjau, lalu konfirmasi. Data baru dibuat setelah konfirmasi.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('findings.index') }}" class="btn btn-secondary">Kembali</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('findings.import.preview') }}" enctype="multipart/form-data">
                @csrf

                <div class="field">
                    <label for="file">File Temuan <span class="required">*</span></label>
                    <input id="file" type="file" name="file" class="input @error('file') is-invalid @enderror" accept=".csv,.txt,.xlsx,.xls" required>
                    <div class="hint">Maksimal 5 MB dan 500 baris. Baris pertama harus berisi nama kolom.</div>
                    @error('file')<div class="error-text">{{ $message }}</div>@enderror
                </div>

                <div class="alert alert-info mt-3">
                    <div>
                        Kolom yang dikenali:
                        <span class="code-inline">title</span> (wajib), <span class="code-inline">description</span>,
                        <span class="code-inline">severity</span>, <span class="code-inline">priority</span>,
                        <span class="code-inline">status</span>,
                        <span class="code-inline">test_id</span>, <span class="code-inline">project</span>,
                        <span class="code-inline">assignee_email</span>, <span class="code-inline">due_date</span>,
                        <span class="code-inline">estimated_mandays</span>.
                        Alias Indonesia seperti <span class="code-inline">judul</span>, <span class="code-inline">deskripsi</span>,
                        <span class="code-inline">target</span>, <span class="code-inline">prioritas</span>,
                        <span class="code-inline">mandays</span> juga diterima.
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Pratinjau Import</button>
                </div>
            </form>
        </div>
    </div>
@endsection
