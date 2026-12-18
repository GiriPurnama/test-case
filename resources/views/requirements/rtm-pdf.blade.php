<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Requirement Traceability Matrix</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #0f172a; }
        h1 { font-size: 15px; margin: 0 0 4px; }
        .sub { color: #475569; font-size: 9px; margin-bottom: 10px; }
        .summary { margin-bottom: 12px; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; background: #f8fafc; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: 5px 6px; vertical-align: top; text-align: left; }
        th { background: #e2e8f0; font-size: 8.5px; text-transform: uppercase; }
        .mono { font-family: DejaVu Sans Mono, monospace; }
        .muted { color: #64748b; }
        .badge { display: inline-block; padding: 1px 5px; border-radius: 4px; font-size: 8px; font-weight: bold; }
        .covered { background: #dcfce7; color: #166534; }
        .partial { background: #fef3c7; color: #92400e; }
        .notcovered { background: #fee2e2; color: #991b1b; }
        .badge-line { margin: 1px 0; }
    </style>
</head>
<body>
    <h1>Requirement Traceability Matrix</h1>
    <div class="sub">
        @if ($project) Proyek: {{ $project->name }} · @endif
        @if ($cycle) Ronde: {{ $cycle->name }} · @endif
        Dicetak: {{ $generatedAt->format('d/m/Y H:i') }}
    </div>

    <div class="summary">
        <strong>Cakupan:</strong>
        {{ $coverage['linked'] }}/{{ $coverage['total'] }} requirement tertaut ({{ $coverage['percent_linked'] }}%) ·
        {{ $coverage['executed'] }}/{{ $coverage['total'] }} sudah diuji ({{ $coverage['percent_executed'] }}%) ·
        {{ $coverage['passed'] }}/{{ $coverage['total'] }} lulus ({{ $coverage['percent_passed'] }}%)
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:12%">Kode</th>
                <th style="width:24%">Requirement</th>
                <th style="width:20%">Kriteria Penerimaan</th>
                <th style="width:10%">Status</th>
                <th style="width:17%">Test Case</th>
                <th style="width:17%">Temuan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($requirements as $requirement)
                @php
                    $cases = $requirement->testCases;
                    $allPassed = $cases->isNotEmpty() && $cases->every(fn ($c) => $c->result === \App\Models\TestCase::RESULT_PASSED);
                    $openFindings = $requirement->findings->whereIn('status', \App\Models\UatFinding::OPEN_STATUSES);
                    $status = $cases->isEmpty() ? 'Not Covered' : (($allPassed && $openFindings->isEmpty()) ? 'Covered' : 'Partial');
                    $class = $cases->isEmpty() ? 'notcovered' : (($allPassed && $openFindings->isEmpty()) ? 'covered' : 'partial');
                @endphp
                <tr>
                    <td class="mono">{{ $requirement->code }}</td>
                    <td>
                        <strong>{{ $requirement->title }}</strong>
                        @if ($requirement->parent)
                            <div class="muted">Induk: {{ $requirement->parent->code }}</div>
                        @endif
                    </td>
                    <td>
                        @php($criteria = $requirement->acceptance_criteria ?? [])
                        @if (! empty($criteria))
                            <ol style="margin:0;padding-left:14px">
                                @foreach ($criteria as $criterion)
                                    <li>{{ $criterion }}</li>
                                @endforeach
                            </ol>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td><span class="badge {{ $class }}">{{ $status }}</span></td>
                    <td>
                        @forelse ($cases as $testCase)
                            <div class="badge-line">{{ $testCase->test_id ?: '#'.$testCase->id }} · {{ $testCase->result }}</div>
                        @empty
                            <span class="muted">Belum ada test case</span>
                        @endforelse
                    </td>
                    <td>
                        @forelse ($requirement->findings as $finding)
                            <div class="badge-line">{{ \Illuminate\Support\Str::limit($finding->title, 45) }} · {{ $finding->status }}</div>
                        @empty
                            <span class="muted">—</span>
                        @endforelse
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="muted">Belum ada requirement.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
