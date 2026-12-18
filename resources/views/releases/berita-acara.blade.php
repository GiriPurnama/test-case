@extends('layouts.app')

@section('title', 'Berita Acara UAT')
@section('subtitle', 'Susun dan unduh Berita Acara dari data release gate')

@section('content')
    <div class="page-head">
        <div>
            <h2>Berita Acara UAT — {{ $release->name }}</h2>
            <p>Data diambil dari proyek, hasil uji, temuan, dan snapshot gate rilis.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('releases.index', ['project_id' => $release->test_project_id]) }}" class="btn btn-secondary">Kembali</a>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h2>Ringkasan Rilis</h2>
                <p>
                    Proyek: {{ $release->project?->name ?? '—' }} ·
                    Versi: {{ $release->version ?: '—' }} ·
                    Environment: {{ $release->environment ?: '—' }} ·
                    Status: {{ $release->statusLabel() }}
                </p>
            </div>
            <span class="badge {{ ($gate['ready'] ?? false) ? 'badge-passed' : 'badge-failed' }}">
                {{ ($gate['ready'] ?? false) ? 'Gate terpenuhi' : 'Ada blocker' }}
            </span>
        </div>
        <div class="card-body">
            @if (! empty($gate['blockers']))
                <div class="alert alert-error">
                    <div>
                        <strong>Blocker saat evaluasi gate:</strong>
                        <ul>
                            @foreach ($gate['blockers'] as $blocker)
                                <li>{{ $blocker }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            <form method="POST" action="{{ route('releases.berita-acara.store', $release) }}">
                @csrf
                <div class="form-grid">
                    <div class="field col-6">
                        <label for="berita_acara_number">Nomor Berita Acara <span class="required">*</span></label>
                        <input id="berita_acara_number" type="text" name="berita_acara_number" value="{{ old('berita_acara_number', $release->berita_acara_number ?: 'BA-UAT-'.$release->id) }}" class="input @error('berita_acara_number') is-invalid @enderror" required>
                        @error('berita_acara_number')<div class="error-text">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="form-section-title" style="margin-top:18px"><span class="dot"></span> Penandatangan</div>
                @foreach (array_values($signatories) as $index => $signatory)
                    <div class="form-grid" style="margin-bottom:10px">
                        <div class="field col-5">
                            <label for="sig_name_{{ $index }}">Nama Penandatangan {{ $index + 1 }} <span class="required">*</span></label>
                            <input id="sig_name_{{ $index }}" type="text" name="signatories[{{ $index }}][name]" value="{{ old("signatories.$index.name", $signatory['name'] ?? '') }}" class="input" required>
                            @error("signatories.$index.name")<div class="error-text">{{ $message }}</div>@enderror
                        </div>
                        <div class="field col-4">
                            <label for="sig_role_{{ $index }}">Jabatan / Peran <span class="required">*</span></label>
                            <input id="sig_role_{{ $index }}" type="text" name="signatories[{{ $index }}][role]" value="{{ old("signatories.$index.role", $signatory['role'] ?? '') }}" class="input" required>
                            @error("signatories.$index.role")<div class="error-text">{{ $message }}</div>@enderror
                        </div>
                    </div>
                @endforeach
                @error('signatories')<div class="error-text">{{ $message }}</div>@enderror

                <div class="form-actions">
                    <a href="{{ route('releases.index', ['project_id' => $release->test_project_id]) }}" class="btn btn-secondary">Batal</a>
                    <button type="submit" class="btn btn-primary">Simpan & Unduh PDF</button>
                </div>
            </form>
        </div>
    </div>
@endsection
