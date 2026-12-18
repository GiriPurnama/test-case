@extends('layouts.app')

@section('title', 'Requirement Traceability Matrix')
@section('subtitle', 'Requirement → Test Case → Temuan')

@section('content')
    <div class="page-head">
        <div>
            <h2>Requirement Traceability Matrix</h2>
            <p>Keterlacakan requirement terhadap test case dan temuan yang terkait.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('requirements.rtm.pdf', array_filter(['project_id' => $projectId, 'cycle_id' => $cycleId])) }}" class="btn btn-secondary">Ekspor PDF</a>
            <a href="{{ route('requirements.coverage.export', array_filter(['project_id' => $projectId, 'cycle_id' => $cycleId])) }}" class="btn btn-secondary">Ekspor CSV</a>
            <a href="{{ route('requirements.index') }}" class="btn btn-secondary">Kembali</a>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <form method="GET" action="{{ route('requirements.rtm') }}" class="filter-grid" style="width:100%">
                <div class="field col-3">
                    <label for="project_id">Proyek</label>
                    <select id="project_id" name="project_id" class="select">
                        <option value="">Semua proyek</option>
                        @foreach ($projects as $project)
                            <option value="{{ $project->id }}" @selected($projectId === $project->id)>{{ $project->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field col-3">
                    <label for="cycle_id">Ronde UAT</label>
                    <select id="cycle_id" name="cycle_id" class="select">
                        <option value="">Semua ronde</option>
                        @foreach ($cycles as $cycle)
                            <option value="{{ $cycle->id }}" @selected($cycleId === $cycle->id)>{{ $cycle->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field col-2">
                    <label>&nbsp;</label>
                    <button type="submit" class="btn btn-primary" style="width:100%">Terapkan</button>
                </div>
                <div class="field col-2">
                    <label>&nbsp;</label>
                    <a href="{{ route('requirements.coverage.export', array_filter(['project_id' => $projectId, 'cycle_id' => $cycleId])) }}" class="btn btn-secondary" style="width:100%">Ekspor CSV</a>
                </div>
            </form>
        </div>
        <div class="card-body" style="border-top:1px solid var(--border,#e5e7eb)">
            <div class="small">
                <strong>Cakupan:</strong>
                {{ $coverage['linked'] }}/{{ $coverage['total'] }} requirement tertaut ({{ $coverage['percent_linked'] }}%) ·
                {{ $coverage['executed'] }}/{{ $coverage['total'] }} sudah diuji ({{ $coverage['percent_executed'] }}%) ·
                {{ $coverage['passed'] }}/{{ $coverage['total'] }} lulus ({{ $coverage['percent_passed'] }}%)
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col" style="width:140px">Kode</th>
                        <th scope="col">Requirement</th>
                        <th scope="col">Kriteria Penerimaan</th>
                        <th scope="col">Cakupan</th>
                        <th scope="col">Test Case</th>
                        <th scope="col">Temuan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($requirements as $requirement)
                        <tr>
                            <td class="mono nowrap">
                                {{ $requirement->code }}
                                @if ($requirement->parent)
                                    <div class="cell-sub">Induk: {{ $requirement->parent->code }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="cell-title">{{ $requirement->title }}</div>
                                @if ($requirement->project)
                                    <div class="cell-sub">{{ $requirement->project->name }}</div>
                                @endif
                            </td>
                            <td class="small">
                                @php($criteria = $requirement->acceptance_criteria ?? [])
                                @if (! empty($criteria))
                                    <ol style="margin:0;padding-left:18px">
                                        @foreach ($criteria as $criterion)
                                            <li>{{ $criterion }}</li>
                                        @endforeach
                                    </ol>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td>
                                @php($cases = $requirement->testCases)
                                @php($executed = $cases->filter(fn ($c) => $c->result !== \App\Models\TestCase::RESULT_NOT_RUN))
                                @php($allPassed = $cases->isNotEmpty() && $cases->every(fn ($c) => $c->result === \App\Models\TestCase::RESULT_PASSED))
                                @php($openFindings = $requirement->findings->whereIn('status', \App\Models\UatFinding::OPEN_STATUSES))
                                @if ($cases->isEmpty())
                                    <span class="badge badge-failed">Not Covered</span>
                                    <div class="cell-sub">Belum ada test case tertaut</div>
                                @elseif ($allPassed && $openFindings->isEmpty())
                                    <span class="badge badge-passed">Covered</span>
                                    <div class="cell-sub">Semua {{ $cases->count() }} case lulus</div>
                                @else
                                    <span class="badge badge-blocked">Partial</span>
                                    <div class="cell-sub">Sudah diuji {{ $executed->count() }}/{{ $cases->count() }} · {{ $openFindings->count() }} temuan terbuka</div>
                                @endif
                            </td>
                            <td>
                                @forelse ($requirement->testCases as $testCase)
                                    <a href="{{ route('test-cases.show', $testCase) }}" class="badge badge-neutral" style="margin:2px 4px 2px 0" title="{{ $testCase->module }} · {{ $testCase->result }}">
                                        {{ $testCase->test_id ?: '#'.$testCase->id }} · {{ $testCase->result }}
                                    </a>
                                @empty
                                    <span class="badge badge-failed">Belum ada test case</span>
                                @endforelse
                            </td>
                            <td>
                                @forelse ($requirement->findings as $finding)
                                    <a href="{{ route('findings.show', $finding) }}" class="badge {{ in_array($finding->status, \App\Models\UatFinding::OPEN_STATUSES, true) ? 'badge-blocked' : 'badge-passed' }}" style="margin:2px 4px 2px 0" title="{{ $finding->title }} · {{ $finding->severity }} · {{ $finding->status }}">
                                        {{ \Illuminate\Support\Str::limit($finding->title, 30) }}
                                    </a>
                                @empty
                                    —
                                @endforelse
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty">Belum ada requirement.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
