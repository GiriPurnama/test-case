@extends('layouts.app')

@section('title', $cycle->exists ? 'Edit Ronde UAT' : 'Ronde UAT Baru')
@section('subtitle', 'Kelola siklus pengujian UAT')

@section('content')
    <div class="page-head">
        <div>
            <h2>{{ $cycle->exists ? 'Edit Ronde UAT' : 'Ronde UAT Baru' }}</h2>
            <p>Tentukan nama, rentang tanggal, dan status ronde.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('cycles.index') }}" class="btn btn-secondary">Kembali</a>
        </div>
    </div>

    <form method="POST" action="{{ $cycle->exists ? route('cycles.update', $cycle) : route('cycles.store') }}">
        @csrf
        @if ($cycle->exists)
            @method('PUT')
        @endif

        <div class="card">
            <div class="card-body">
                <div class="form-grid">
                    <div class="field col-8">
                        <label for="name">Nama Ronde <span class="required">*</span></label>
                        <input id="name" type="text" name="name" value="{{ old('name', $cycle->name) }}" class="input @error('name') is-invalid @enderror" required maxlength="150" placeholder="Contoh: UAT Round 2 - AI Regulation Search">
                        @error('name')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-4">
                        <label for="status">Status <span class="required">*</span></label>
                        <select id="status" name="status" class="select @error('status') is-invalid @enderror" required>
                            @foreach (\App\Models\UatCycle::STATUSES as $value => $label)
                                <option value="{{ $value }}" @selected(old('status', $cycle->status) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('status')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-6">
                        <label for="start_date">Tanggal Mulai</label>
                        <input id="start_date" type="date" name="start_date" value="{{ old('start_date', $cycle->start_date?->format('Y-m-d')) }}" class="input @error('start_date') is-invalid @enderror">
                        @error('start_date')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-6">
                        <label for="end_date">Tanggal Selesai</label>
                        <input id="end_date" type="date" name="end_date" value="{{ old('end_date', $cycle->end_date?->format('Y-m-d')) }}" class="input @error('end_date') is-invalid @enderror">
                        @error('end_date')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-6">
                        <label for="build_version">Build / Versi yang Diuji</label>
                        <input id="build_version" type="text" name="build_version" value="{{ old('build_version', $cycle->build_version) }}" class="input" maxlength="100" placeholder="mis. v1.4.0">
                    </div>

                    <div class="field col-6">
                        <label for="environment">Environment</label>
                        <input id="environment" type="text" name="environment" value="{{ old('environment', $cycle->environment) }}" class="input" maxlength="100" placeholder="mis. Staging">
                    </div>

                    <div class="field col-12">
                        <label for="description">Deskripsi</label>
                        <textarea id="description" name="description" rows="3" class="textarea">{{ old('description', $cycle->description) }}</textarea>
                    </div>

                    <div class="field col-6">
                        <label for="scope">Ruang Lingkup (Scope)</label>
                        <textarea id="scope" name="scope" rows="3" class="textarea" placeholder="Fitur dan alur yang diuji pada rilis ini">{{ old('scope', $cycle->scope) }}</textarea>
                    </div>

                    <div class="field col-6">
                        <label for="exit_criteria">Kriteria Kelulusan (Exit Criteria)</label>
                        <textarea id="exit_criteria" name="exit_criteria" rows="3" class="textarea" placeholder="mis. 0 defect kritis terbuka, coverage requirement 90%">{{ old('exit_criteria', $cycle->exit_criteria) }}</textarea>
                    </div>
                </div>
            </div>

            <div class="form-actions">
                <a href="{{ route('cycles.index') }}" class="btn btn-secondary">Batal</a>
                <button type="submit" class="btn btn-primary">{{ $cycle->exists ? 'Simpan Perubahan' : 'Simpan Ronde' }}</button>
            </div>
        </div>
    </form>
@endsection
