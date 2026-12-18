@extends('layouts.app')

@section('title', 'Deteksi Test Case Duplikat')
@section('subtitle', 'Temukan dan gabungkan test case yang mirip')

@section('content')
    <div class="page-head">
        <div>
            <h2>Deteksi Test Case Duplikat</h2>
            <p>{{ $pairs->count() }} pasangan test case mirip terdeteksi.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('test-cases.index') }}" class="btn btn-secondary">Kembali ke Test Case</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="GET" action="{{ route('test-cases.duplicates') }}" class="flex" style="gap:8px;flex-wrap:wrap">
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

    @if ($errors->any())
        <div class="alert alert-error mt-3"><div>{{ $errors->first() }}</div></div>
    @endif

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Pasangan Mirip ({{ $pairs->count() }})</h2>
                <p>Gabungkan salah satu test case ke test case utama, atau abaikan pasangan ini.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col">Skor</th>
                        <th scope="col">Test Case A</th>
                        <th scope="col">Test Case B</th>
                        <th scope="col">Alasan</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pairs as $pair)
                        @php $a = $pair['a']; $b = $pair['b']; $labelA = $a->test_id ?: '#'.$a->id; $labelB = $b->test_id ?: '#'.$b->id; @endphp
                        <tr>
                            <td><strong>{{ $pair['score'] }}</strong></td>
                            <td>
                                <a href="{{ route('test-cases.show', $a) }}" class="mono">{{ $labelA }}</a>
                                <div class="cell-sub">{{ $a->module ?: '—' }} · {{ $a->function_name ?: '—' }}</div>
                                <div class="cell-sub">{{ \Illuminate\Support\Str::limit($a->script_test, 120) }}</div>
                            </td>
                            <td>
                                <a href="{{ route('test-cases.show', $b) }}" class="mono">{{ $labelB }}</a>
                                <div class="cell-sub">{{ $b->module ?: '—' }} · {{ $b->function_name ?: '—' }}</div>
                                <div class="cell-sub">{{ \Illuminate\Support\Str::limit($b->script_test, 120) }}</div>
                            </td>
                            <td class="cell-muted small">{{ implode('; ', $pair['reasons']) }}</td>
                            <td>
                                <div class="actions" style="flex-wrap:wrap;gap:6px">
                                    <form method="POST" action="{{ route('test-cases.duplicates.merge') }}" data-confirm="Gabung {{ $labelB }} ke {{ $labelA }}? Test case {{ $labelB }} akan diarsipkan.">
                                        @csrf
                                        <input type="hidden" name="keep_id" value="{{ $a->id }}">
                                        <input type="hidden" name="duplicate_id" value="{{ $b->id }}">
                                        <button type="submit" class="btn btn-primary btn-sm">Gabung ke {{ $labelA }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('test-cases.duplicates.merge') }}" data-confirm="Gabung {{ $labelA }} ke {{ $labelB }}? Test case {{ $labelA }} akan diarsipkan.">
                                        @csrf
                                        <input type="hidden" name="keep_id" value="{{ $b->id }}">
                                        <input type="hidden" name="duplicate_id" value="{{ $a->id }}">
                                        <button type="submit" class="btn btn-secondary btn-sm">Gabung ke {{ $labelB }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('test-cases.duplicates.ignore') }}" data-confirm="Tandai pasangan ini bukan duplikat?">
                                        @csrf
                                        <input type="hidden" name="a_id" value="{{ $a->id }}">
                                        <input type="hidden" name="b_id" value="{{ $b->id }}">
                                        <button type="submit" class="btn btn-secondary btn-sm">Abaikan</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="cell-muted">Tidak ada pasangan test case mirip yang terdeteksi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
