@extends('layouts.app')

@section('title', 'Edit Requirement')
@section('subtitle', $requirement->code)

@section('content')
    <div class="page-head">
        <div>
            <h2>Edit Requirement · {{ $requirement->code }}</h2>
            <p>Versi saat ini v{{ (int) $requirement->version }}. Menyimpan akan menaikkan versi.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('requirements.index') }}" class="btn btn-secondary">Kembali</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('requirements.update', $requirement) }}">
                @csrf
                @method('PUT')

                <div class="form-grid">
                    <div class="field col-6">
                        <label for="code">Kode Requirement <span class="required">*</span></label>
                        <input id="code" type="text" name="code" value="{{ old('code', $requirement->code) }}" class="input @error('code') is-invalid @enderror" required maxlength="50">
                        @error('code')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-6">
                        <label for="title">Judul <span class="required">*</span></label>
                        <input id="title" type="text" name="title" value="{{ old('title', $requirement->title) }}" class="input @error('title') is-invalid @enderror" required maxlength="200">
                        @error('title')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-4">
                        <label for="test_project_id">Dokumen / Proyek UAT</label>
                        <select id="test_project_id" name="test_project_id" class="select">
                            <option value="">Semua proyek</option>
                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}" @selected((int) old('test_project_id', $requirement->test_project_id) === $project->id)>{{ $project->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="field col-4">
                        <label for="parent_id">Requirement Induk</label>
                        <select id="parent_id" name="parent_id" class="select">
                            <option value="">Tanpa induk</option>
                            @foreach ($parents as $parent)
                                <option value="{{ $parent->id }}" @selected((int) old('parent_id', $requirement->parent_id) === $parent->id)>{{ $parent->code }} · {{ $parent->title }}</option>
                            @endforeach
                        </select>
                        @error('parent_id')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-4">
                        <label for="source">Sumber</label>
                        <input id="source" type="text" name="source" value="{{ old('source', $requirement->source) }}" class="input" maxlength="100">
                    </div>

                    <div class="field col-12">
                        <label for="description">Deskripsi</label>
                        <textarea id="description" name="description" rows="4" class="textarea">{{ old('description', $requirement->description) }}</textarea>
                    </div>

                    <div class="field col-12">
                        <label for="acceptance_criteria">Kriteria Penerimaan (satu baris satu kriteria)</label>
                        <textarea id="acceptance_criteria" name="acceptance_criteria" rows="4" class="textarea" placeholder="Sistem menampilkan daftar regulasi&#10;Pencarian mengembalikan hasil dalam 3 detik">{{ old('acceptance_criteria', implode("\n", $requirement->acceptance_criteria ?? [])) }}</textarea>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
@endsection
