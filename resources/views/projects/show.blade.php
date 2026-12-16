@extends('layouts.app')

@section('title', $project->name)
@section('subtitle', 'Ringkasan eksekutif proyek UAT')

@section('content')
    <div class="page-head">
        <div>
            <div class="flex" style="gap:10px;flex-wrap:wrap">
                <h2>{{ $project->name }}</h2>
                <span class="badge badge-{{ $health['tone'] }}">Kesehatan {{ $health['score'] }} · {{ $health['label'] }}</span>
            </div>
            <p>
                {{ $project->application_name ?: '—' }} ·
                Work Order {{ $project->work_order ?: '—' }} ·
                Ref. BRD {{ $project->brd_reference ?: '—' }} ·
                Environment {{ $project->environment ?: '—' }}
            </p>
        </div>
        <div class="page-actions">
            <a href="{{ route('projects.index') }}" class="btn btn-secondary">Daftar Proyek</a>
            <a href="{{ route('projects.gantt', $project) }}" class="btn btn-secondary">Gantt Chart</a>
            <a href="{{ route('projects.activity', $project) }}" class="btn btn-secondary">Aktivitas</a>
            <a href="{{ route('findings.index', ['project_id' => $project->id]) }}" class="btn btn-secondary">Temuan</a>
            @if (! auth()->user()->isDeveloper())
                <a href="{{ route('projects.edit', $project) }}" class="btn btn-primary">Edit Proyek</a>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h2>Skor Kesehatan Proyek</h2>
                <p>Gabungan tingkat lulus, kepatuhan SLA, coverage requirement, dan progres fase.</p>
            </div>
            <div style="font-size:28px;font-weight:800;color:var(--{{ $health['tone'] === 'passed' ? 'green' : ($health['tone'] === 'blocked' ? 'amber' : 'red') }})">{{ $health['score'] }}</div>
        </div>
        <div class="card-body">
            <div class="filter-grid">
                @foreach ($health['components'] as $key => $component)
                    <div class="field col-3">
                        <div class="label">{{ $component['label'] }}</div>
                        <div class="value" style="font-size:20px;font-weight:800">{{ number_format($component['score'], 1, ',', '.') }}</div>
                        <div class="bar-track mt-2">
                            <div class="bar-fill" style="width: {{ $component['score'] }}%"></div>
                        </div>
                        <div class="small muted mt-2">Bobot {{ (int) ($component['weight'] * 100) }}%</div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="grid-2 mt-3" style="align-items:stretch">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Status Pengujian</h2>
                    <p>Sebaran hasil eksekusi test case proyek ini.</p>
                </div>
            </div>
            <div class="card-body">
                <div class="meta-grid">
                    <div class="meta-item">
                        <div class="label">Total Test Case</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ number_format($stats['test_cases'], 0, ',', '.') }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Tingkat Lulus</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ $stats['pass_rate'] }}%</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Requirement</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ number_format($stats['requirements'], 0, ',', '.') }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Coverage</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ $stats['coverage'] }}%</div>
                    </div>
                </div>

                <div class="divider"></div>

                <div class="flex-between">
                    <strong>Progres Fase</strong>
                    <span>{{ $stats['completed_phases'] }}/{{ $stats['phases'] }} fase selesai · {{ number_format($stats['mandays'], 1, ',', '.') }} mandays</span>
                </div>
                <div class="bar-track mt-2">
                    <div class="bar-fill" style="width: {{ $stats['phases'] > 0 ? ($stats['completed_phases'] / $stats['phases']) * 100 : 0 }}%"></div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Status Temuan</h2>
                    <p>Temuan yang masih menuntut tindak lanjut.</p>
                </div>
                <a href="{{ route('findings.index', ['project_id' => $project->id]) }}" class="btn btn-secondary btn-sm">Kelola Temuan</a>
            </div>
            <div class="card-body">
                <div class="meta-grid">
                    <div class="meta-item">
                        <div class="label">Total Temuan</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ number_format($stats['findings'], 0, ',', '.') }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Terbuka</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ number_format($stats['open_findings'], 0, ',', '.') }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Siap Diuji</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ number_format($stats['ready'], 0, ',', '.') }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Bloker / Terlambat</div>
                        <div class="value" style="font-size:22px;font-weight:800;color:var(--red)">{{ $stats['blockers'] }} / {{ $stats['overdue'] }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Suite Pengujian</h2>
                <p>Kelompokkan test case dalam folder/suite berjenjang per proyek.</p>
            </div>
        </div>
        <div class="card-body">
            @if (! auth()->user()->isDeveloper() && auth()->user()->projectRole($project->id) !== 'viewer')
                <form method="POST" action="{{ route('projects.suites.store', $project) }}" class="flex" style="gap:8px;flex-wrap:wrap;margin-bottom:12px">
                    @csrf
                    <input type="text" name="name" class="input" placeholder="Nama suite / folder" required style="flex:1 1 200px">
                    <select name="parent_id" class="select" style="flex:0 1 220px">
                        <option value="">Tanpa induk (root)</option>
                        @foreach ($project->suites as $suite)
                            <option value="{{ $suite->id }}">{{ $suite->pathLabel() }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-primary">Tambah Suite</button>
                </form>
                @error('name')<div class="error-text">{{ $message }}</div>@enderror
                @error('parent_id')<div class="error-text">{{ $message }}</div>@enderror
            @endif

            @forelse ($project->suites as $suite)
                <div class="flex" style="justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--border)">
                    <div>
                        <strong>{{ $suite->pathLabel() }}</strong>
                        <span class="small muted">· {{ $suite->testCases()->count() }} test case</span>
                    </div>
                    @if (! auth()->user()->isDeveloper() && auth()->user()->projectRole($project->id) !== 'viewer')
                        <form method="POST" action="{{ route('projects.suites.destroy', [$project, $suite]) }}" data-confirm="Hapus suite {{ $suite->name }}?">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                        </form>
                    @endif
                </div>
            @empty
                <div class="small muted">Belum ada suite.</div>
            @endforelse
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Anggota Proyek</h2>
                <p>{{ $project->members->count() }} anggota terdaftar.</p>
            </div>
        </div>
        <div class="card-body">
            @if ($project->members->isEmpty())
                <div class="small muted">Proyek ini terbuka untuk semua pengguna.</div>
            @else
                <div class="flex" style="gap:8px;flex-wrap:wrap">
                    @foreach ($project->members as $member)
                        <span class="badge badge-neutral" style="display:inline-flex;gap:6px;align-items:center">
                            {{ $member->name }}
                            <span class="small muted">{{ \App\Models\TestProject::PROJECT_ROLES[$member->pivot->role] ?? $member->pivot->role }}</span>
                        </span>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
@endsection
