@extends('layouts.app')

@section('title', 'Sesi Eksekusi Uji Cepat')
@section('subtitle', 'Jalankan banyak test case berurutan dalam satu sesi')

@section('content')
    <div class="page-head">
        <div>
            <h2>Sesi Eksekusi Uji Cepat</h2>
            <p>{{ $cases->count() }} test case dalam antrean. Isi hasil lalu klik Simpan &amp; Lanjut.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('test-cases.index') }}" class="btn btn-secondary">Kembali ke Test Case</a>
        </div>
    </div>

    <div class="card filter-card">
        <div class="card-body">
            <form method="GET" action="{{ route('test-cases.quick-run') }}">
                <div class="filter-grid">
                    <div class="field col-3">
                        <label for="qr_project">Proyek</label>
                        <select id="qr_project" name="project_id" class="select">
                            <option value="">Semua proyek</option>
                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}" @selected((string) $filters['project_id'] === (string) $project->id)>{{ $project->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label for="qr_module">Modul</label>
                        <select id="qr_module" name="module" class="select">
                            <option value="">Semua modul</option>
                            @foreach ($modules as $module)
                                <option value="{{ $module }}" @selected($filters['module'] === $module)>{{ $module }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label for="qr_result">Hasil</label>
                        <select id="qr_result" name="result" class="select">
                            <option value="">Semua hasil</option>
                            @foreach (\App\Models\TestCase::RESULTS as $result)
                                <option value="{{ $result }}" @selected($filters['result'] === $result)>{{ $result }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-3">
                        <label>&nbsp;</label>
                        <button type="submit" class="btn btn-primary" style="width:100%">Mulai Sesi</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    @if ($cases->isEmpty())
        <div class="alert alert-info mt-3"><div>Tidak ada test case untuk filter ini. Ubah filter lalu mulai lagi.</div></div>
    @else
        <div class="card mt-3" id="quickRunApp">
            <div class="card-header">
                <div>
                    <h2 id="qrTitle">Memuat…</h2>
                    <p id="qrCounter"></p>
                </div>
                <span class="badge badge-type" id="qrProgress">0 / {{ $cases->count() }}</span>
            </div>
            <div class="card-body" id="qrBody">
                <div class="meta-grid" style="grid-template-columns:repeat(2,minmax(0,1fr))">
                    <div class="meta-item">
                        <div class="label">Modul</div>
                        <div class="value" id="qrModule" style="font-size:14px;font-weight:600">—</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Proyek</div>
                        <div class="value" id="qrProject" style="font-size:14px;font-weight:600">—</div>
                    </div>
                </div>

                <div class="mt-3">
                    <div class="label small muted">Langkah / Skenario</div>
                    <div id="qrScript" style="white-space:pre-wrap;margin-top:4px"></div>
                </div>

                <div class="mt-3">
                    <div class="label small muted">Prosedur</div>
                    <div id="qrProcedure" style="white-space:pre-wrap;margin-top:4px"></div>
                </div>

                <div class="mt-3">
                    <div class="label small muted">Hasil yang Diharapkan</div>
                    <div id="qrExpected" style="white-space:pre-wrap;margin-top:4px"></div>
                </div>

                <div class="field mt-3">
                    <label for="qrActual">Catatan Hasil Aktual</label>
                    <textarea id="qrActual" class="input" rows="3" maxlength="2000" placeholder="Tulis hasil yang terlihat saat pengujian…"></textarea>
                </div>

                <div class="flex mt-3" style="gap:8px;flex-wrap:wrap">
                    <button type="button" class="btn btn-secondary" id="qrPrev">« Sebelumnya</button>
                    <button type="button" class="btn btn-primary" data-result="Passed">Passed &amp; Lanjut</button>
                    <button type="button" class="btn btn-secondary" data-result="Failed">Failed &amp; Lanjut</button>
                    <button type="button" class="btn btn-secondary" data-result="Blocked">Blocked &amp; Lanjut</button>
                    <button type="button" class="btn btn-secondary" data-result="Belum Diuji">Lewati</button>
                    <a id="qrOpen" href="#" class="btn btn-secondary" target="_blank" rel="noopener">Buka Detail</a>
                </div>
                <div class="small muted mt-2" id="qrStatus" role="status"></div>
            </div>
        </div>

        <div class="card mt-3" id="qrSummary" style="display:none">
            <div class="card-header">
                <div>
                    <h2>Sesi Selesai</h2>
                    <p>Ringkasan hasil sesi eksekusi cepat.</p>
                </div>
                <a href="{{ route('test-cases.quick-run', request()->query()) }}" class="btn btn-primary">Mulai Sesi Baru</a>
            </div>
            <div class="card-body">
                <div class="meta-grid" id="qrSummaryStats"></div>
                <div class="table-wrap mt-3">
                    <table class="data">
                        <thead>
                            <tr>
                                <th scope="col">Test ID</th>
                                <th scope="col">Modul</th>
                                <th scope="col">Hasil</th>
                            </tr>
                        </thead>
                        <tbody id="qrSummaryRows"></tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
@endsection

@if ($cases->isNotEmpty())
@push('scripts')
<script>
(function () {
    var items = @json($cases);
    var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var index = 0;
    var results = new Map();
    var total = items.length;
    var baseUrl = @json(url('/test-cases'));

    var titleEl = document.getElementById('qrTitle');
    var counterEl = document.getElementById('qrCounter');
    var progressEl = document.getElementById('qrProgress');
    var bodyEl = document.getElementById('qrBody');
    var summaryEl = document.getElementById('qrSummary');
    var statusEl = document.getElementById('qrStatus');

    function render() {
        if (index >= total) {
            renderSummary();
            return;
        }
        var item = items[index];
        titleEl.textContent = item.test_id + ' — ' + item.function_name;
        counterEl.textContent = 'Test case ' + (index + 1) + ' dari ' + total;
        progressEl.textContent = results.size + ' / ' + total;
        document.getElementById('qrModule').textContent = item.module || '—';
        document.getElementById('qrProject').textContent = item.project || '—';
        document.getElementById('qrScript').textContent = item.script_test || '—';
        document.getElementById('qrProcedure').textContent = item.procedure_test || '—';
        document.getElementById('qrExpected').textContent = item.expected_result || '—';
        document.getElementById('qrActual').value = item.actual_result || '';
        document.getElementById('qrOpen').href = item.url;
        document.getElementById('qrPrev').disabled = index === 0;
        statusEl.textContent = '';
    }

    function renderSummary() {
        bodyEl.style.display = 'none';
        summaryEl.style.display = '';
        titleEl.textContent = 'Ringkasan Sesi';
        counterEl.textContent = 'Semua test case dalam antrean sudah diproses.';
        progressEl.textContent = total + ' / ' + total;

        var counts = { 'Passed': 0, 'Failed': 0, 'Blocked': 0, 'Belum Diuji': 0 };
        var rows = '';
        results.forEach(function (entry) {
            counts[entry.result] = (counts[entry.result] || 0) + 1;
            rows += '<tr><td class="mono">' + escapeHtml(entry.test_id) + '</td><td>' + escapeHtml(entry.module) + '</td><td>' + escapeHtml(entry.result) + '</td></tr>';
        });

        document.getElementById('qrSummaryStats').innerHTML =
            '<div class="meta-item"><div class="label">Passed</div><div class="value" style="font-size:22px;font-weight:800">' + counts['Passed'] + '</div></div>' +
            '<div class="meta-item"><div class="label">Failed</div><div class="value" style="font-size:22px;font-weight:800">' + counts['Failed'] + '</div></div>' +
            '<div class="meta-item"><div class="label">Blocked</div><div class="value" style="font-size:22px;font-weight:800">' + counts['Blocked'] + '</div></div>' +
            '<div class="meta-item"><div class="label">Belum Diuji</div><div class="value" style="font-size:22px;font-weight:800">' + counts['Belum Diuji'] + '</div></div>';
        document.getElementById('qrSummaryRows').innerHTML = rows || '<tr><td colspan="3" class="cell-muted">Tidak ada test case yang diubah.</td></tr>';
    }

    function escapeHtml(value) {
        var div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML;
    }

    function today() {
        var d = new Date();
        var m = String(d.getMonth() + 1).padStart(2, '0');
        var day = String(d.getDate()).padStart(2, '0');
        return d.getFullYear() + '-' + m + '-' + day;
    }

    async function saveAndNext(result) {
        var item = items[index];
        var actual = document.getElementById('qrActual').value;
        statusEl.textContent = 'Menyimpan…';

        try {
            var response = await fetch(baseUrl + '/' + item.id + '/quick-update', {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf
                },
                body: JSON.stringify({ result: result, actual_result: actual, test_date: today() })
            });
            if (!response.ok) {
                statusEl.textContent = 'Gagal menyimpan (HTTP ' + response.status + ').';
                return;
            }
            results.set(item.id, { test_id: item.test_id, module: item.module, result: result });
            index++;
            render();
        } catch (error) {
            statusEl.textContent = 'Gagal menghubungi server.';
        }
    }

    document.querySelectorAll('[data-result]').forEach(function (button) {
        button.addEventListener('click', function () {
            saveAndNext(button.getAttribute('data-result'));
        });
    });

    document.getElementById('qrPrev').addEventListener('click', function () {
        if (index > 0) {
            index--;
            render();
        }
    });

    render();
})();
</script>
@endpush
@endif
