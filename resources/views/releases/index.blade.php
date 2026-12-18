@extends('layouts.app')

@section('title', 'Rilis')
@section('subtitle', 'Kelola build, environment, dan gate kesiapan rilis')

@section('content')
    <div class="page-head">
        <div>
            <h2>Manajemen Rilis</h2>
            <p>Rilis hanya dapat ditandai Dirilis jika tidak ada temuan tinggi/kritis terbuka dan tidak ada test case Failed (admin dapat override dengan snapshot gate).</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('releases.compare', array_filter(['project_id' => $projectId])) }}" class="btn btn-secondary">Bandingkan Rilis</a>
            <a href="{{ route('requirements.gaps', array_filter(['project_id' => $projectId])) }}" class="btn btn-secondary">Celah Cakupan</a>
            <a href="{{ route('projects.index') }}" class="btn btn-secondary">Daftar Proyek</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="GET" action="{{ route('releases.index') }}" class="flex" style="gap:8px;flex-wrap:wrap">
                <label for="project_id" class="small muted" style="align-self:center">Proyek</label>
                <select id="project_id" name="project_id" class="select" style="max-width:320px">
                    <option value="">Semua proyek</option>
                    @foreach ($projects as $project)
                        <option value="{{ $project->id }}" @selected((string) $projectId === (string) $project->id)>{{ $project->name }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-secondary">Filter</button>
            </form>
        </div>
    </div>

    @if (! auth()->user()->isDeveloper())
        <div class="card mt-3">
            <div class="card-header">
                <div>
                    <h2>Buat Rilis Baru</h2>
                    <p>Catat build dan environment yang akan diuji.</p>
                </div>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('releases.store') }}">
                    @csrf
                    <div class="form-grid">
                        <div class="field col-3">
                            <label for="rel_project_id">Proyek <span class="required">*</span></label>
                            <select id="rel_project_id" name="test_project_id" class="select" required>
                                @foreach ($projects as $project)
                                    <option value="{{ $project->id }}" @selected((string) old('test_project_id', $projectId) === (string) $project->id)>{{ $project->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field col-3">
                            <label for="rel_name">Nama Rilis <span class="required">*</span></label>
                            <input id="rel_name" type="text" name="name" value="{{ old('name') }}" class="input" placeholder="UAT Batch 1" required>
                        </div>
                        <div class="field col-3">
                            <label for="rel_version">Versi / Build</label>
                            <input id="rel_version" type="text" name="version" value="{{ old('version') }}" class="input" placeholder="v1.16.1">
                        </div>
                        <div class="field col-3">
                            <label for="rel_environment">Environment</label>
                            <input id="rel_environment" type="text" name="environment" value="{{ old('environment') }}" class="input" placeholder="Staging">
                        </div>
                        <div class="field col-3">
                            <label for="rel_start">Mulai</label>
                            <input id="rel_start" type="date" name="start_date" value="{{ old('start_date') }}" class="input">
                        </div>
                        <div class="field col-3">
                            <label for="rel_target">Target Rilis</label>
                            <input id="rel_target" type="date" name="target_date" value="{{ old('target_date') }}" class="input">
                        </div>
                        <div class="field col-6">
                            <label for="rel_notes">Catatan</label>
                            <input id="rel_notes" type="text" name="notes" value="{{ old('notes') }}" class="input">
                        </div>
                    </div>
                    @error('test_project_id')<div class="error-text">{{ $message }}</div>@enderror
                    @error('name')<div class="error-text">{{ $message }}</div>@enderror
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Simpan Rilis</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Daftar Rilis ({{ $releases->count() }})</h2>
                <p>Status gate dihitung dari data proyek saat ini.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col">Rilis</th>
                        <th scope="col">Proyek</th>
                        <th scope="col">Build / Env</th>
                        <th scope="col">Status</th>
                        <th scope="col">Gate</th>
                        <th scope="col">Target</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($releases as $release)
                        @php $gate = $gates[$release->id]; @endphp
                        <tr>
                            <td>
                                <div class="cell-title">{{ $release->name }}</div>
                                <div class="cell-sub">{{ $release->version ?: '—' }} · dibuat {{ $release->creator?->name ?? '—' }}</div>
                                @if ($release->hasBaseline())
                                    <div class="cell-sub">Baseline dibekukan {{ $release->baseline_frozen_at->format('d/m/Y H:i') }}</div>
                                @else
                                    <div class="cell-sub">Baseline belum dibekukan</div>
                                @endif
                            </td>
                            <td class="cell-muted">{{ $release->project?->name ?? '—' }}</td>
                            <td class="cell-muted">{{ $release->environment ?: '—' }}</td>
                            <td>
                                <span class="badge {{ $release->status === 'dirilis' ? 'badge-passed' : ($release->status === 'ditutup' ? 'badge-neutral' : 'badge-type') }}">{{ $release->statusLabel() }}</span>
                                @if ($release->released_at)<div class="cell-sub">{{ $release->released_at->format('d/m/Y H:i') }}</div>@endif
                            </td>
                            <td>
                                @if ($gate['ready'])
                                    <span class="badge badge-passed">Siap</span>
                                @else
                                    <span class="badge badge-failed">Terblokir</span>
                                    <div class="cell-sub">{{ implode(' ', $gate['blockers']) }}</div>
                                @endif
                            </td>
                            <td class="cell-muted nowrap">{{ $release->target_date?->format('d/m/Y') ?? '—' }}</td>
                            <td>
                                <div class="actions">
                                    <a href="{{ route('releases.test-plan.show', $release) }}" class="btn btn-secondary btn-sm">Rencana Uji</a>
                                    <a href="{{ route('releases.readiness.show', $release) }}" class="btn btn-secondary btn-sm">Kesiapan</a>
                                    @if (! auth()->user()->isDeveloper() && ! $release->hasBaseline() && auth()->user()->projectRole($release->test_project_id) !== 'viewer')
                                        <form method="POST" action="{{ route('releases.baseline.freeze', $release) }}" data-confirm="Bekukan baseline test case untuk rilis {{ $release->name }}?">
                                            @csrf
                                            <button type="submit" class="btn btn-secondary btn-sm">Bekukan Baseline</button>
                                        </form>
                                    @endif
                                    @if (! auth()->user()->isDeveloper() && $release->isReleased() && auth()->user()->projectRole($release->test_project_id) !== 'viewer')
                                        <a href="{{ route('releases.berita-acara', $release) }}" class="btn btn-secondary btn-sm">Berita Acara</a>
                                    @endif
                                    @if (! auth()->user()->isDeveloper() && ! $release->isReleased() && auth()->user()->projectRole($release->test_project_id) !== 'viewer')
                                        <form method="POST" action="{{ route('releases.release', $release) }}" data-confirm="Tandai rilis {{ $release->name }} sebagai Dirilis?">
                                            @csrf
                                            <button type="submit" class="btn btn-primary btn-sm">{{ $gate['ready'] ? 'Rilis' : 'Rilis (override admin)' }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('releases.destroy', $release) }}" data-confirm="Hapus rilis {{ $release->name }}?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                        </form>
                                    @elseif (! auth()->user()->isDeveloper() && $release->status === 'dirilis' && auth()->user()->projectRole($release->test_project_id) !== 'viewer')
                                        <form method="POST" action="{{ route('releases.close', $release) }}" data-confirm="Tutup rilis {{ $release->name }}?">
                                            @csrf
                                            <button type="submit" class="btn btn-secondary btn-sm">Tutup</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty">
                                    <h3>Belum ada rilis</h3>
                                    <p>Buat rilis untuk melacak build dan gate kesiapan.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
