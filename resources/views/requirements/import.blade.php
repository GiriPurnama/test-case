@extends('layouts.app')

@section('title', 'Import Requirement')
@section('subtitle', 'Unggah requirement dari Excel atau CSV')

@section('content')
    <div class="page-head">
        <div>
            <h2>Import Requirement</h2>
            <p>Baris dengan kode yang sama akan diperbarui. Baris tanpa kode atau judul dilewati.</p>
        </div>
        <a href="{{ route('requirements.index') }}" class="btn btn-secondary">Kembali</a>
    </div>

    @if ($errors->any())
        <div class="alert alert-error">
            <div>{{ $errors->first() }}</div>
        </div>
    @endif

    <div class="card">
        <div class="card-header">
            <div>
                <h2>Unggah File</h2>
                <p>Kolom yang dibaca: <span class="mono">kode</span>, <span class="mono">judul</span>, <span class="mono">deskripsi</span>, <span class="mono">sumber</span>.</p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('requirements.import.store') }}" enctype="multipart/form-data">
                @csrf

                <div class="grid-2-even">
                    <div class="field">
                        <label for="file">File CSV / Excel <span class="required">*</span></label>
                        <input id="file" type="file" name="file" class="input" accept=".csv,.txt,.xlsx,.xls" required>
                        <div class="hint">Format .csv, .xlsx, atau .xls. Maksimal 10 MB.</div>
                    </div>

                    <div class="field">
                        <label for="test_project_id">Proyek (opsional)</label>
                        <select id="test_project_id" name="test_project_id" class="input">
                            <option value="">Tanpa proyek</option>
                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}">{{ $project->name }}</option>
                            @endforeach
                        </select>
                        <div class="hint">Proyek ini dipakai untuk semua baris.</div>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Import</button>
                </div>
            </form>

            <div class="divider"></div>

            <div class="small muted">
                Contoh header: <span class="mono">kode | judul | deskripsi | sumber</span>. Urutan kolom bebas. Nama header memakai huruf kecil.
            </div>
        </div>
    </div>
@endsection
