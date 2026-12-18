@extends('layouts.app')

@section('title', 'Rencana Uji Rilis')
@section('subtitle', 'Tentukan test case target untuk rilis ini')

@section('content')
    <div class="page-head">
        <div>
            <h2>Rencana Uji — {{ $release->name }}</h2>
            <p>
                Proyek: {{ $release->project?->name ?? '—' }} · Status rilis: {{ $release->statusLabel() }}
                @if ($release->version) · Build {{ $release->version }} @endif
            </p>
        </div>
        <div class="page-actions">
            <a href="{{ route('releases.index', ['project_id' => $release->test_project_id]) }}" class="btn btn-secondary">Kembali ke Rilis</a>
        </div>
    </div>

    @if ($plan)
        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Status Rencana</h2>
                    <p>Rencana aktif dipakai tim sebagai target uji rilis.</p>
                </div>
                <span class="badge {{ $plan->status === 'selesai' ? 'badge-passed' : ($plan->status === 'aktif' ? 'badge-type' : 'badge-neutral') }}">{{ $plan->statusLabel() }}</span>
            </div>
            <div class="card-body">
                <div class="meta-grid">
                    <div class="meta-item">
                        <div class="label">Total Target</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ $stats['total'] }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Passed</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ $stats['passed'] }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Failed</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ $stats['failed'] }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Blocked</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ $stats['blocked'] }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Belum Diuji</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ $stats['not_run'] }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Progres</div>
                        <div class="value" style="font-size:22px;font-weight:800">{{ number_format($stats['percent'], 1) }}%</div>
                    </div>
                </div>

                @if ($canManage)
                    <div class="flex mt-3" style="gap:8px;flex-wrap:wrap">
                        @foreach (\App\Models\ReleaseTestPlan::STATUSES as $value => $label)
                            <form method="POST" action="{{ route('releases.test-plan.status', $release) }}">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="status" value="{{ $value }}">
                                <button type="submit" class="btn btn-sm {{ $plan->status === $value ? 'btn-primary' : 'btn-secondary' }}" @disabled($plan->status === $value)>Tandai {{ $label }}</button>
                            </form>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    @else
        <div class="alert alert-info">
            <div>Belum ada rencana uji untuk rilis ini. Pilih test case di bawah lalu klik Simpan Rencana.</div>
        </div>
    @endif

    @if ($canManage)
        <div class="card mt-3">
            <div class="card-header">
                <div>
                    <h2>{{ $plan ? 'Tambah Test Case ke Rencana' : 'Buat Rencana Uji' }}</h2>
                    <p>Pilih test case manual, atau pilih satu modul untuk menambahkan semua test case modul tersebut.</p>
                </div>
            </div>
            <div class="card-body">
                @if ($errors->any())
                    <div class="alert alert-error"><div>{{ $errors->first() }}</div></div>
                @endif
                <form method="POST" action="{{ route('releases.test-plan.store', $release) }}">
                    @csrf
                    <div class="form-grid">
                        <div class="field col-4">
                            <label for="plan_module">Tambah semua test case di modul</label>
                            <select id="plan_module" name="module" class="select">
                                <option value="">— Pilih modul (opsional) —</option>
                                @foreach ($modules as $module)
                                    <option value="{{ $module }}" @selected(old('module') === $module)>{{ $module }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field col-8">
                            <label for="plan_notes">Catatan Rencana</label>
                            <input id="plan_notes" type="text" name="notes" value="{{ old('notes', $plan?->notes) }}" class="input" maxlength="2000" placeholder="Fokus regresi modul pembayaran">
                        </div>
                    </div>

                    <div class="flex-between mt-3" style="gap:8px;flex-wrap:wrap">
                        <strong>Pilih test case ({{ $cases->count() }} tersedia)</strong>
                        <label class="small muted" style="display:inline-flex;gap:6px;align-items:center">
                            <input type="checkbox" name="replace" value="1"> Ganti seluruh isi rencana dengan pilihan ini
                        </label>
                    </div>

                    <div class="table-wrap mt-2" style="max-height:420px;overflow:auto">
                        <table class="data">
                            <thead>
                                <tr>
                                    <th scope="col" style="width:40px">Pilih</th>
                                    <th scope="col">Test ID</th>
                                    <th scope="col">Modul</th>
                                    <th scope="col">Fungsi</th>
                                    <th scope="col">Hasil</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($cases as $case)
                                    <tr>
                                        <td><input type="checkbox" name="ids[]" value="{{ $case->id }}" @checked(in_array($case->id, $selectedIds, true))></td>
                                        <td class="mono">{{ $case->test_id ?: '#'.$case->id }}</td>
                                        <td>{{ $case->module ?: '—' }}</td>
                                        <td>{{ $case->function_name ?: '—' }}</td>
                                        <td>{{ $case->result }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="cell-muted">Belum ada test case di proyek rilis ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Simpan Rencana</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if ($plan && $plan->testCases->isNotEmpty())
        <div class="card mt-3">
            <div class="card-header">
                <div>
                    <h2>Test Case dalam Rencana ({{ $plan->testCases->count() }})</h2>
                    <p>Status diambil dari hasil eksekusi saat ini.</p>
                </div>
            </div>
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th scope="col">Test ID</th>
                            <th scope="col">Modul</th>
                            <th scope="col">Fungsi</th>
                            <th scope="col">Hasil</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($plan->testCases as $case)
                            <tr>
                                <td class="mono"><a href="{{ route('test-cases.show', $case) }}">{{ $case->test_id ?: '#'.$case->id }}</a></td>
                                <td>{{ $case->module ?: '—' }}</td>
                                <td>{{ $case->function_name ?: '—' }}</td>
                                <td>{{ $case->result }}</td>
                                <td>
                                    @if ($canManage)
                                        <form method="POST" action="{{ route('releases.test-plan.remove', [$release, $case]) }}" data-confirm="Keluarkan test case ini dari rencana?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger btn-sm">Keluarkan</button>
                                        </form>
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
