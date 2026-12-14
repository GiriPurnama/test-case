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
            @if ($isEdit)
                <a href="{{ route('projects.gantt', $project) }}" class="btn btn-secondary">Gantt Chart</a>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ $action }}" enctype="multipart/form-data">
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

                <div class="form-section">
                    <div class="form-section-title"><span class="dot"></span> Pengaturan Laporan</div>
                    <div class="form-grid">
                        <div class="field col-4">
                            <label for="cover_color">Warna Sampul</label>
                            <input id="cover_color" type="color" name="cover_color" value="{{ old('cover_color', $project->cover_color ?: '#1E3A5F') }}" class="input" style="height:42px;padding:4px">
                            <div class="hint">Dipakai pada sampul PDF laporan dan manual guide.</div>
                            @error('cover_color')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-8">
                            <label for="logo_file">Logo Perusahaan / Aplikasi</label>
                            <input id="logo_file" type="file" name="logo_file" class="input @error('logo_file') is-invalid @enderror" accept=".png,.jpg,.jpeg,.webp">
                            <div class="hint">PNG/JPG/WebP, maksimal 2 MB. Tampil pada sampul manual guide.</div>
                            @if ($project->logo_path)
                                <div class="small muted mt-2">Logo saat ini: {{ basename($project->logo_path) }} — unggah file baru untuk mengganti.</div>
                            @endif
                            @error('logo_file')<div class="error-text">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="small muted mt-3">Nama dan jabatan ini menjadi nilai awal lembar pengesahan PDF laporan (masih dapat diubah saat export).</div>

                    <div class="form-section-title" style="margin-top:20px"><span class="dot"></span> Template Manual Guide</div>
                    <div class="small muted mt-2">Nilai ini menjadi default saat membuat manual guide untuk proyek ini.</div>

                    <div class="form-grid mt-2">
                        <div class="field col-6">
                            <label for="guide_title">Judul Default</label>
                            <input id="guide_title" type="text" name="guide_title" value="{{ old('guide_title', $project->guide_title) }}" class="input" placeholder="Manual Guide - Nama Aplikasi">
                        </div>
                        <div class="field col-6">
                            <label for="guide_subtitle">Subjudul Default</label>
                            <input id="guide_subtitle" type="text" name="guide_subtitle" value="{{ old('guide_subtitle', $project->guide_subtitle) }}" class="input" placeholder="Panduan langkah demi langkah berdasarkan hasil UAT">
                        </div>
                        <div class="field col-4">
                            <label for="guide_format">Format Default</label>
                            <select id="guide_format" name="guide_format" class="select">
                                <option value="pdf" @selected(old('guide_format', $project->guideOption('format', 'pdf')) === 'pdf')>PDF</option>
                                <option value="pptx" @selected(old('guide_format', $project->guideOption('format', 'pdf')) === 'pptx')>PowerPoint (.pptx)</option>
                            </select>
                        </div>
                        <div class="field col-4">
                            <label for="guide_narration">Narasi Default</label>
                            <select id="guide_narration" name="guide_narration" class="select">
                                <option value="standard" @selected(old('guide_narration', $project->guideOption('narration', 'standard')) === 'standard')>Standar</option>
                                <option value="ai" @selected(old('guide_narration', $project->guideOption('narration', 'standard')) === 'ai')>AI MiniMax</option>
                            </select>
                        </div>
                        <div class="field col-12">
                            <label>Bagian yang Disertakan</label>
                            <div class="flex" style="gap:16px;flex-wrap:wrap">
                                <label class="checkbox"><input type="checkbox" name="guide_include_checklist" value="1" @checked(old('guide_include_checklist', $project->guideOption('include_checklist', true)))> Checklist eksekusi</label>
                                <label class="checkbox"><input type="checkbox" name="guide_include_notes" value="1" @checked(old('guide_include_notes', $project->guideOption('include_notes', true)))> Catatan pengujian</label>
                                <label class="checkbox"><input type="checkbox" name="guide_include_findings" value="1" @checked(old('guide_include_findings', $project->guideOption('include_findings', true)))> Ringkasan temuan</label>
                            </div>
                        </div>
                    </div>

                    <div class="form-grid mt-2">
                        @foreach (['prepared' => 'Disusun oleh', 'tested' => 'Diuji oleh', 'approved' => 'Disetujui oleh'] as $role => $label)
                            <div class="field col-4">
                                <label for="signoff_{{ $role }}_name">{{ $label }} — Nama</label>
                                <input id="signoff_{{ $role }}_name" type="text" name="signoff_{{ $role }}_name" value="{{ old('signoff_'.$role.'_name', $project->signoffPerson($role, 'name')) }}" class="input" placeholder="Nama lengkap">
                                <input type="text" name="signoff_{{ $role }}_position" value="{{ old('signoff_'.$role.'_position', $project->signoffPerson($role, 'position')) }}" class="input" style="margin-top:6px" placeholder="Jabatan">
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="form-section">
                    <div class="form-section-title"><span class="dot"></span> Integrasi Issue Tracker</div>
                    <div class="small muted mt-2">Dipakai saat temuan proyek ini dikirim ke tracker eksternal.</div>

                    <div class="form-grid mt-2">
                        <div class="field col-4">
                            <label for="tracker_project_key">Project Key</label>
                            <input id="tracker_project_key" type="text" name="tracker_project_key" value="{{ old('tracker_project_key', $project->tracker_project_key) }}" class="input" placeholder="UAT">
                        </div>
                        <div class="field col-4">
                            <label for="tracker_issue_type">Tipe Issue</label>
                            <input id="tracker_issue_type" type="text" name="tracker_issue_type" value="{{ old('tracker_issue_type', $project->tracker_issue_type) }}" class="input" placeholder="Bug">
                        </div>
                        <div class="field col-4">
                            <label>Mapping Priority</label>
                            <div class="small muted">Isi prioritas tracker untuk tiap severity.</div>
                        </div>
                        @foreach (\App\Models\UatFinding::SEVERITIES as $value => $label)
                            <div class="field col-3">
                                <label for="tracker_priority_{{ $value }}">{{ $label }}</label>
                                <input id="tracker_priority_{{ $value }}" type="text" name="tracker_priority_{{ $value }}" value="{{ old('tracker_priority_'.$value, $project->trackerPriority($value)) }}" class="input" placeholder="High">
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="form-section">
                    <div class="form-section-title"><span class="dot"></span> Field Kustom Temuan</div>
                    <div class="small muted mt-2">Satu baris: <span class="code-inline">key|Label</span>. Contoh: <span class="code-inline">environment|Environment</span>, <span class="code-inline">browser|Browser/Device</span>, <span class="code-inline">build|Build Version</span>.</div>
                    <div class="field mt-2">
                        <textarea name="finding_fields_text" rows="4" class="textarea" placeholder="environment|Environment&#10;browser|Browser/Device&#10;build|Build Version">{{ old('finding_fields_text', collect($project->finding_fields ?? [])->map(fn ($field) => ($field['key'] ?? '').'|'.($field['label'] ?? ''))->implode("\n")) }}</textarea>
                    </div>
                </div>

                <div class="form-section">
                    <div class="form-section-title"><span class="dot"></span> Anggota Proyek</div>
                    <div class="small muted mt-2">Kosongkan untuk membuka proyek ke semua pengguna. Bila diisi, hanya anggota dan administrator yang dapat melihat temuan dan manual guide proyek ini.</div>
                    <div class="small muted mt-2">Developer yang menerima penugasan temuan otomatis ditambahkan ke daftar anggota proyek ini.</div>

                    <div class="form-grid mt-2">
                        @forelse ($users as $user)
                            @php
                                $isMember = in_array($user->id, old('members', $project->members->pluck('id')->all()));
                                $memberRole = old('member_roles.'.$user->id, $project->members->firstWhere('id', $user->id)?->pivot?->role ?? 'tester');
                            @endphp
                            <div class="field col-6">
                                <div class="flex" style="gap:8px;align-items:center">
                                    <label class="checkbox" style="flex:1">
                                        <input type="checkbox" name="members[]" value="{{ $user->id }}" @checked($isMember)>
                                        {{ $user->name }}@if ($user->isDeveloper()) (Developer)@endif
                                    </label>
                                    <select name="member_roles[{{ $user->id }}]" class="select" style="max-width:150px">
                                        @foreach (\App\Models\TestProject::PROJECT_ROLES as $roleValue => $roleLabel)
                                            <option value="{{ $roleValue }}" @selected($memberRole === $roleValue)>{{ $roleLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        @empty
                            <div class="field col-12"><div class="small muted">Belum ada pengguna aktif.</div></div>
                        @endforelse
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
