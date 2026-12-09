@extends('layouts.app')

@php
    $isEdit = $project->exists;
    $action = $isEdit ? route('projects.update', $project) : route('projects.store');
@endphp

@section('title', $isEdit ? 'Edit Proyek UAT' : 'Proyek UAT Baru')
@section('subtitle', 'Metadata dokumen pengujian')

@section('content')
    <div class="page-head">
        <div>
            <h2>{{ $isEdit ? 'Edit Proyek UAT' : 'Buat Proyek UAT' }}</h2>
            <p>Informasi ini dipakai pada test case, import, dan header laporan export.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('projects.index') }}" class="btn btn-secondary">Kembali</a>
        </div>
    </div>

    <form method="POST" action="{{ $action }}">
        @csrf
        @if ($isEdit)
            @method('PUT')
        @endif

        <div class="card">
            <div class="card-body">
                <div class="form-grid">
                    <div class="field col-12">
                        <label for="name">Nama Proyek / Dokumen <span class="required">*</span></label>
                        <input id="name" type="text" name="name" value="{{ old('name', $project->name) }}" class="input @error('name') is-invalid @enderror" placeholder="AI Regulation Search (Priventry LM v1.16.1)" required autofocus>
                        @error('name')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-6">
                        <label for="application_name">Nama Aplikasi / Sistem</label>
                        <input id="application_name" type="text" name="application_name" value="{{ old('application_name', $project->application_name) }}" class="input" placeholder="Nama aplikasi yang diuji">
                        @error('application_name')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-6">
                        <label for="work_order">Work Order</label>
                        <input id="work_order" type="text" name="work_order" value="{{ old('work_order', $project->work_order) }}" class="input" placeholder="ITWO-2026-12-011">
                        @error('work_order')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-6">
                        <label for="brd_reference">Referensi BRD / UAT</label>
                        <input id="brd_reference" type="text" name="brd_reference" value="{{ old('brd_reference', $project->brd_reference) }}" class="input" placeholder="PRV-KAI-ARS-BRD-01">
                        @error('brd_reference')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-6">
                        <label for="environment">Lokasi / Environment Uji</label>
                        <input id="environment" type="text" name="environment" value="{{ old('environment', $project->environment) }}" class="input" placeholder="Environment QA">
                        @error('environment')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-12">
                        <label for="description">Deskripsi</label>
                        <textarea id="description" name="description" class="textarea" rows="4" placeholder="Catatan ruang lingkup pengujian…">{{ old('description', $project->description) }}</textarea>
                        @error('description')<div class="error-text">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="form-actions">
                    <a href="{{ route('projects.index') }}" class="btn btn-secondary">Batal</a>
                    <button type="submit" class="btn btn-primary">{{ $isEdit ? 'Simpan Perubahan' : 'Simpan Proyek' }}</button>
                </div>
            </div>
        </div>
    </form>
@endsection
