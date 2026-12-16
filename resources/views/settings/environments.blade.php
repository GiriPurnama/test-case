@extends('layouts.app')

@section('title', 'Environment')
@section('subtitle', 'Master environment per proyek UAT')

@section('content')
    <div class="page-head">
        <div>
            <h2>Environment</h2>
            <p>Simpan daftar environment (Development, Staging, Production) dan URL dasar per proyek.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('settings.integrations') }}" class="btn btn-secondary">Pengaturan Integrasi</a>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2>Tambah / Perbarui Environment</h2></div>
        <div class="card-body">
            <form method="POST" action="{{ route('settings.environments.store') }}" class="filter-grid">
                @csrf
                <div class="field col-3">
                    <label for="test_project_id">Proyek</label>
                    <select id="test_project_id" name="test_project_id" class="select" required>
                        @foreach ($projects as $project)
                            <option value="{{ $project->id }}">{{ $project->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field col-3">
                    <label for="name">Nama Environment</label>
                    <input id="name" type="text" name="name" class="input" required maxlength="100" placeholder="Staging">
                </div>
                <div class="field col-4">
                    <label for="base_url">URL Dasar</label>
                    <input id="base_url" type="url" name="base_url" class="input" maxlength="2048" placeholder="https://staging.example.com">
                </div>
                <div class="field col-2">
                    <label for="is_default">Default</label>
                    <label class="small" style="display:flex;align-items:center;gap:6px;height:38px"><input type="checkbox" id="is_default" name="is_default" value="1"> Jadikan default</label>
                </div>
                <div class="field col-12">
                    <button type="submit" class="btn btn-primary">Simpan Environment</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2>Daftar Environment</h2></div>
        <div class="card-body">
            <div style="overflow-x:auto"><table class="data">
                <thead><tr><th>Proyek</th><th>Nama</th><th>URL</th><th>Default</th><th>Aksi</th></tr></thead>
                <tbody>
                    @forelse ($environments as $environment)
                        <tr>
                            <td class="small">{{ $environment->project?->name ?? '—' }}</td>
                            <td class="small">{{ $environment->name }}</td>
                            <td class="small mono">{{ $environment->base_url ?: '—' }}</td>
                            <td>@if ($environment->is_default)<span class="badge badge-passed">Default</span>@endif</td>
                            <td>
                                <form method="POST" action="{{ route('settings.environments.destroy', $environment) }}" data-confirm="Hapus environment ini?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="small muted">Belum ada environment.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </div>
    </div>
@endsection
