@extends('layouts.app')

@section('title', 'Uji API')
@section('subtitle', $testCase->test_id ?: 'Test Case #'.$testCase->id)

@section('content')
    <div class="page-head">
        <div>
            <div class="flex" style="gap:10px;flex-wrap:wrap">
                <h2>Uji API · {{ $testCase->test_id ?: 'Test Case #'.$testCase->id }}</h2>
                <x-result-badge :result="$testCase->result" />
            </div>
            <p>{{ $testCase->function_name ?: $testCase->module }} · {{ $testCase->module }}</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('test-cases.automation.show', $testCase) }}" class="btn btn-secondary">Uji Otomatis</a>
            <a href="{{ route('test-cases.show', $testCase) }}" class="btn btn-secondary">Kembali ke Detail</a>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2>Tambah Uji API</h2>
            <span class="small muted">HTTP request + pengecekan hasil</span>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('test-cases.api-tests.store', $testCase) }}" style="display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr))">
                @csrf
                <div class="field">
                    <label for="name">Nama uji</label>
                    <input type="text" id="name" name="name" required maxlength="150" class="input" placeholder="mis. Daftar user">
                </div>
                <div class="field">
                    <label for="method">Method</label>
                    <select id="method" name="method" class="select">
                        @foreach (\App\Models\ApiTestRequest::METHODS as $method)
                            <option value="{{ $method }}" @selected(old('method', 'GET') === $method)>{{ $method }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field" style="grid-column:1/-1">
                    <label for="url">URL</label>
                    <input type="url" id="url" name="url" required maxlength="2048" class="input" placeholder="https://api.example.com/users">
                </div>
                <div class="field">
                    <label for="expected_status">Status diharapkan (opsional)</label>
                    <input type="number" id="expected_status" name="expected_status" min="100" max="599" class="input" placeholder="mis. 200">
                </div>
                <div class="field">
                    <label for="max_duration_ms">Batas waktu (ms, opsional)</label>
                    <input type="number" id="max_duration_ms" name="max_duration_ms" min="1" max="120000" class="input" placeholder="mis. 2000">
                </div>
                <div class="field" style="grid-column:1/-1">
                    <label for="headers">Header (satu baris <span class="mono">Nama: nilai</span>)</label>
                    <textarea id="headers" name="headers" rows="3" class="textarea mono" placeholder="Accept: application/json&#10;Authorization: Bearer token"></textarea>
                </div>
                <div class="field" style="grid-column:1/-1">
                    <label for="body">Body (opsional)</label>
                    <textarea id="body" name="body" rows="3" class="textarea mono" placeholder='{"email":"tester@example.com"}'></textarea>
                </div>
                <div class="field" style="grid-column:1/-1">
                    <label for="expected_body_contains">Body harus memuat teks (opsional)</label>
                    <input type="text" id="expected_body_contains" name="expected_body_contains" maxlength="2000" class="input" placeholder="mis. &quot;status&quot;:&quot;ok&quot;">
                </div>
                <div class="field">
                    <button type="submit" class="btn btn-primary">Tambah Uji API</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2>Daftar Uji API</h2>
            <span class="small muted">{{ $requests->count() }} uji</span>
        </div>
        <div class="card-body">
            @if ($requests->isEmpty())
                <div class="small muted">Belum ada uji API untuk test case ini.</div>
            @else
                <div style="overflow-x:auto">
                    <table class="data">
                        <thead>
                            <tr>
                                <th>Nama</th>
                                <th>Request</th>
                                <th>Pengecekan</th>
                                <th>Hasil terakhir</th>
                                <th style="width:200px">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($requests as $apiTest)
                                @php($lastRun = $apiTest->runs->first())
                                <tr>
                                    <td class="small">
                                        {{ $apiTest->name }}
                                        <div class="muted">{{ $apiTest->runs_count }} kali dijalankan</div>
                                    </td>
                                    <td class="small">
                                        <span class="badge badge-blocked">{{ $apiTest->method }}</span>
                                        <div class="mono small">{{ $apiTest->url }}</div>
                                    </td>
                                    <td class="small">
                                        <div>Status: {{ $apiTest->expected_status ?: '2xx' }}</div>
                                        @if ($apiTest->expected_body_contains)
                                            <div>Body memuat: <span class="mono">{{ \Illuminate\Support\Str::limit($apiTest->expected_body_contains, 40) }}</span></div>
                                        @endif
                                        @if ($apiTest->max_duration_ms)
                                            <div>Maks: {{ $apiTest->max_duration_ms }} ms</div>
                                        @endif
                                    </td>
                                    <td class="small">
                                        @if ($lastRun)
                                            @if ($lastRun->status === \App\Models\ApiTestRun::STATUS_PASSED)
                                                <span class="badge badge-passed">Passed</span>
                                            @else
                                                <span class="badge badge-failed">Failed</span>
                                            @endif
                                            <div class="muted">
                                                {{ $lastRun->status_code ? 'HTTP '.$lastRun->status_code : 'Tanpa respons' }}
                                                · {{ $lastRun->duration_ms }} ms
                                                · {{ $lastRun->created_at?->format('d/m/Y H:i') }}
                                            </div>
                                            @if ($lastRun->error)
                                                <div class="muted">{{ $lastRun->error }}</div>
                                            @endif
                                            @if (is_array($lastRun->log))
                                                @foreach ($lastRun->log as $entry)
                                                    <div class="muted">
                                                        {{ $entry['ok'] ?? false ? '✓' : '✗' }}
                                                        {{ $entry['check'] ?? '' }}: diharapkan {{ $entry['expected'] ?? '-' }}, aktual {{ $entry['actual'] ?? '-' }}
                                                    </div>
                                                @endforeach
                                            @endif
                                            @if ($lastRun->response_body)
                                                <details style="margin-top:4px">
                                                    <summary>Lihat respons</summary>
                                                    <pre class="mono small" style="white-space:pre-wrap;max-height:160px;overflow:auto">{{ $lastRun->response_body }}</pre>
                                                </details>
                                            @endif
                                        @else
                                            <span class="small muted">Belum dijalankan</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="flex" style="gap:6px;flex-wrap:wrap">
                                            <form method="POST" action="{{ route('test-cases.api-tests.run', [$testCase, $apiTest]) }}" style="margin-top:0">
                                                @csrf
                                                <button type="submit" class="btn btn-primary btn-sm">Jalankan</button>
                                            </form>
                                            <form method="POST" action="{{ route('test-cases.api-tests.destroy', [$testCase, $apiTest]) }}" data-confirm="Hapus uji API {{ $apiTest->name }}?" style="margin-top:0">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection
