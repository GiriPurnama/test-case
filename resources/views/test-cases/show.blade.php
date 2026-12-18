@extends('layouts.app')

@section('title', 'Detail Test Case')
@section('subtitle', $testCase->test_id ?: 'Detail skenario pengujian')

@section('content')
    <div class="page-head">
        <div>
            <div class="flex" style="gap:10px;flex-wrap:wrap">
                <h2>{{ $testCase->test_id ?: 'Test Case #'.$testCase->id }}</h2>
                <x-result-badge :result="$testCase->result" />
                <x-type-badge :type="$testCase->type" />
                <span class="badge {{ $testCase->approvalBadgeClass() }}">{{ $testCase->approvalLabel() }}</span>
                @if ($testCase->hasRegression())
                    <span class="badge badge-failed">Regresi</span>
                @endif
                @if ($testCase->isFlaky())
                    <span class="badge badge-blocked">Flaky</span>
                @endif
            </div>
            <p>{{ $testCase->function_name ?: $testCase->module }} · {{ $testCase->module }}</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('test-cases.index') }}" class="btn btn-secondary">Kembali</a>
            <a href="{{ route('test-cases.print', $testCase) }}" target="_blank" class="btn btn-secondary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v8H6z"/></svg>
                Kartu Cetak
            </a>
            <a href="{{ route('test-cases.automation.show', $testCase) }}" class="btn btn-secondary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                Uji Otomatis
            </a>
            @if (! auth()->user()->isDeveloper())
            <a href="{{ route('test-cases.copy', $testCase) }}" class="btn btn-secondary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                Copy
            </a>
            @endif
            @can('update', $testCase)
            <a href="{{ route('test-cases.edit', $testCase) }}" class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                Edit
            </a>
            @endcan
            @can('delete', $testCase)
            <form method="POST" action="{{ route('test-cases.destroy', $testCase) }}" data-confirm="Hapus test case {{ $testCase->test_id }}?">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger">Hapus</button>
            </form>
            @endcan
        </div>
    </div>

    <div class="detail-layout">
        <div class="detail-main">
            @php
                $canReviewCase = auth()->user()->isAdmin() || ($testCase->test_project_id && in_array(auth()->user()->projectRole($testCase->test_project_id), ['approver', 'admin'], true));
            @endphp
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2>Approval Test Case</h2>
                        <p>Test case harus berstatus Approved sebelum dipakai di ronde UAT dan release gate.</p>
                    </div>
                    <span class="badge {{ $testCase->approvalBadgeClass() }}">{{ $testCase->approvalLabel() }}</span>
                </div>
                <div class="card-body">
                    @error('approval')<div class="error-text" style="margin-bottom:8px">{{ $message }}</div>@enderror
                    @error('review_notes')<div class="error-text" style="margin-bottom:8px">{{ $message }}</div>@enderror

                    @if ($testCase->submitted_at)
                        <div class="small muted">Diajukan oleh {{ $testCase->submitter?->name ?? '—' }} · {{ $testCase->submitted_at->format('d/m/Y H:i') }}</div>
                    @endif
                    @if ($testCase->reviewed_at)
                        <div class="small muted">Direview oleh {{ $testCase->reviewer?->name ?? '—' }} · {{ $testCase->reviewed_at->format('d/m/Y H:i') }}</div>
                    @endif
                    @if ($testCase->review_notes)
                        <div class="alert alert-info mt-2"><div><strong>Catatan review:</strong> {{ $testCase->review_notes }}</div></div>
                    @endif

                    <div class="flex mt-3" style="gap:8px;flex-wrap:wrap">
                        @can('update', $testCase)
                            @if (in_array($testCase->approval_status, [\App\Models\TestCase::APPROVAL_DRAFT, \App\Models\TestCase::APPROVAL_REJECTED], true))
                                <form method="POST" action="{{ route('test-cases.approval.submit', $testCase) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-primary btn-sm">Ajukan untuk Review</button>
                                </form>
                            @endif
                        @endcan

                        @if ($testCase->approval_status === \App\Models\TestCase::APPROVAL_REVIEW && $canReviewCase)
                            <form method="POST" action="{{ route('test-cases.approval.approve', $testCase) }}" class="flex" style="gap:6px;flex-wrap:wrap">
                                @csrf
                                <input type="text" name="review_notes" class="input" placeholder="Catatan persetujuan (opsional)" maxlength="2000" style="max-width:260px">
                                <button type="submit" class="btn btn-primary btn-sm">Setujui</button>
                            </form>
                            <form method="POST" action="{{ route('test-cases.approval.reject', $testCase) }}" class="flex" style="gap:6px;flex-wrap:wrap">
                                @csrf
                                <input type="text" name="review_notes" class="input" placeholder="Catatan revisi (wajib)" maxlength="2000" required style="max-width:260px">
                                <button type="submit" class="btn btn-danger btn-sm">Minta Revisi</button>
                            </form>
                        @elseif ($testCase->approval_status === \App\Models\TestCase::APPROVAL_REVIEW)
                            <span class="small muted">Menunggu review oleh approver proyek atau admin.</span>
                        @endif
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Detail Skenario</h2>
                    <span class="small muted">{{ $testCase->project?->name ?? 'Tanpa proyek' }}</span>
                </div>
                <div class="card-body">
                    <div class="meta-grid">
                        <div class="meta-item">
                            <div class="label">Modul</div>
                            <div class="value">{{ $testCase->module ?: '—' }}</div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Kode Fitur</div>
                            <div class="value">{{ $testCase->feature_code ?: '—' }}</div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Fungsi / Sub-Modul</div>
                            <div class="value">{{ $testCase->function_name ?: '—' }}</div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Ref. BRD / UAT</div>
                            <div class="value">{{ $testCase->reference ?: '—' }}</div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Build Version</div>
                            <div class="value">{{ $testCase->build_version ?: '—' }}</div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Environment</div>
                            <div class="value">{{ $testCase->environment ?: '—' }}</div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Suite / Folder</div>
                            <div class="value">{{ $testCase->suite?->pathLabel() ?? '—' }}</div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Versi Test Case</div>
                            <div class="value">
                                v{{ (int) $testCase->version }}
                                <a href="{{ route('test-cases.versions.index', $testCase) }}" class="small">Riwayat versi</a>
                            </div>
                        </div>
                    </div>

                    <div class="detail-section">
                        <h3>Script Test (Skenario Uji)</h3>
                        <div class="prose-block">{{ $testCase->script_test ?: '—' }}</div>
                    </div>

                    <div class="detail-section">
                        <h3>Procedure Test (Langkah Pengujian)</h3>
                        <div class="prose-block">{{ $testCase->procedure_test ?: '—' }}</div>
                    </div>

                    <div class="detail-section">
                        <h3>Expected Result (Hasil yang Diharapkan)</h3>
                        <div class="prose-block">{{ $testCase->expected_result ?: '—' }}</div>
                    </div>

                    @if (! empty($testCase->datasets))
                        <div class="detail-section">
                            <h3>Data Uji Terparameter ({{ count($testCase->datasets) }} set)</h3>
                            <div class="table-wrap">
                                <table class="data">
                                    <thead>
                                        <tr>
                                            <th scope="col">Dataset</th>
                                            <th scope="col">Nilai</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($testCase->datasets as $dataset)
                                            <tr>
                                                <td class="cell-title">{{ $dataset['name'] ?? 'Data' }}</td>
                                                <td>
                                                    @foreach (($dataset['values'] ?? []) as $key => $value)
                                                        <span class="code-inline">{{ $key }}={{ $value }}</span>
                                                    @endforeach
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <div>
                        <h2>Hasil Eksekusi</h2>
                        <p>Ubah status, tanggal uji &amp; catatan langsung di sini.</p>
                    </div>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('test-cases.quick-update', $testCase) }}" id="quick_form">
                        @csrf
                        @method('PATCH')

                        <div class="form-grid">
                            <div class="field col-4">
                                <label for="quick_result">Test Result</label>
                                <select id="quick_result" name="result" class="select @error('result') is-invalid @enderror" required>
                                    @foreach (\App\Models\TestCase::RESULTS as $result)
                                        <option value="{{ $result }}" @selected(old('result', $testCase->result) === $result)>{{ $result }}</option>
                                    @endforeach
                                </select>
                                @error('result')<div class="error-text">{{ $message }}</div>@enderror
                            </div>

                            <div class="field col-4">
                                <label for="quick_test_date">Tanggal Uji</label>
                                <input id="quick_test_date" type="date" name="test_date" value="{{ old('test_date', $testCase->test_date?->format('Y-m-d')) }}" class="input @error('test_date') is-invalid @enderror">
                                <div class="hint">Kosongkan jika belum diuji.</div>
                                @error('test_date')<div class="error-text">{{ $message }}</div>@enderror
                            </div>

                            <div class="field col-4">
                                <label for="quick_tester">Nama Tester</label>
                                <input id="quick_tester" type="text" name="tester_name" value="{{ old('tester_name', $testCase->tester_name) }}" class="input" maxlength="100" placeholder="Nama penguji">
                                @error('tester_name')<div class="error-text">{{ $message }}</div>@enderror
                            </div>

                            <div class="field col-12">
                                <label for="quick_actual_result">Test Explain (Catatan / Aktual Hasil)</label>
                                <textarea id="quick_actual_result" name="actual_result" rows="3" class="textarea @error('actual_result') is-invalid @enderror" placeholder="Tuliskan catatan hasil pengujian…">{{ old('actual_result', $testCase->actual_result) }}</textarea>
                                @error('actual_result')<div class="error-text">{{ $message }}</div>@enderror
                            </div>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Simpan Hasil</button>
                        </div>
                    </form>

                    <div class="divider"></div>

                    <div class="meta-grid">
                        <div class="meta-item">
                            <div class="label">Evidence / Lampiran (Link)</div>
                            <div class="value">
                                @if ($testCase->evidence)
                                    @if (filter_var($testCase->evidence, FILTER_VALIDATE_URL))
                                        <a href="{{ $testCase->evidence }}" target="_blank" rel="noopener">Buka lampiran</a>
                                    @else
                                        {{ $testCase->evidence }}
                                    @endif
                                @else
                                    —
                                @endif
                                <div class="small muted mt-2">{{ $testCase->evidences->count() }} file evidence terunggah</div>
                            </div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Dibuat oleh</div>
                            <div class="value">{{ $testCase->creator?->name ?? '—' }}</div>
                            <div class="small muted">{{ $testCase->created_at?->format('d/m/Y H:i') }}</div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Terakhir diperbarui</div>
                            <div class="value">{{ $testCase->updated_at?->format('d/m/Y H:i') }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <div>
                        <h2>Langkah Eksekusi</h2>
                        <p>{{ $testCase->steps->count() }} langkah checklist.</p>
                    </div>
                    <a href="{{ route('test-case-steps.index', $testCase) }}" class="btn btn-secondary btn-sm">Kelola Langkah</a>
                </div>
                <div class="card-body">
                    @forelse ($testCase->steps as $step)
                        <div class="flex-between" style="padding:8px 0;border-bottom:1px solid #f1f5f9;gap:10px">
                            <div style="flex:1">
                                <div class="cell-title">{{ $step->position }}. {{ $step->step }}</div>
                                @if ($step->expected)
                                    <div class="cell-sub">Harapan: {{ $step->expected }}</div>
                                @endif
                            </div>
                            <span class="badge {{ $step->status === 'passed' ? 'badge-passed' : ($step->status === 'failed' ? 'badge-failed' : ($step->status === 'blocked' ? 'badge-blocked' : 'badge-neutral')) }}">{{ $step->statusLabel() }}</span>
                        </div>
                    @empty
                        <div class="small muted">Belum ada langkah eksekusi terstruktur. Tambahkan agar pengujian dapat dijalankan sebagai checklist.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <aside class="detail-side">
            <details class="card side-panel" open>
                <summary>
                    <span>Penugasan Tester</span>
                    <span class="side-panel-meta">{{ $testCase->tester_name ?: 'Belum ditugaskan' }}</span>
                </summary>
                <div class="card-body">
                    <form method="POST" action="{{ route('test-cases.assign', $testCase) }}">
                        @csrf
                        @method('PATCH')

                        <div class="field">
                            <label for="assignee">Tester</label>
                            <select id="assignee" name="tester_id" class="select @error('tester_id') is-invalid @enderror">
                                <option value="">Belum ditugaskan</option>
                                @foreach ($testers as $tester)
                                    <option value="{{ $tester->id }}" @selected((int) old('tester_id', $testCase->tester_id) === $tester->id)>{{ $tester->name }}</option>
                                @endforeach
                            </select>
                            @error('tester_id')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="small muted mt-2">
                            {{ $testCase->assigned_at ? 'Ditugaskan '.$testCase->assigned_at->format('d/m/Y H:i') : 'Belum pernah ditugaskan.' }}
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary btn-sm">Simpan Penugasan</button>
                        </div>
                    </form>
                </div>
            </details>

            <details class="card side-panel" open>
                <summary>
                    <span>Tag, Requirement &amp; Ronde</span>
                    <span class="side-panel-meta">{{ $testCase->tags->count() + $testCase->requirements->count() + $testCase->cycles->count() }} item</span>
                </summary>
                <div class="card-body">
                    <div class="meta-grid" style="grid-template-columns:1fr">
                        <div class="meta-item">
                            <div class="label">Tag</div>
                            <div class="value">
                                @forelse ($testCase->tags as $tag)
                                    <span class="badge badge-neutral" style="margin:2px 4px 2px 0">{{ $tag->name }}</span>
                                @empty
                                    <span class="cell-muted">—</span>
                                @endforelse
                            </div>
                            <form method="POST" action="{{ route('test-cases.tags.store', $testCase) }}" class="flex mt-2" style="gap:6px">
                                @csrf
                                <input type="text" name="name" class="input" placeholder="Tambah tag…" maxlength="50" style="flex:1">
                                <button type="submit" class="btn btn-secondary btn-sm">Tambah</button>
                            </form>
                            @if ($testCase->tags->isNotEmpty())
                                <div class="flex mt-2" style="gap:6px;flex-wrap:wrap">
                                    @foreach ($testCase->tags as $tag)
                                        <form method="POST" action="{{ route('test-cases.tags.destroy', [$testCase, $tag]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-secondary btn-sm">{{ $tag->name }} ×</button>
                                        </form>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <div class="meta-item">
                            <div class="label">Requirement</div>
                            <div class="value">
                                @forelse ($testCase->requirements as $requirement)
                                    <div class="flex-between" style="gap:8px">
                                        <span class="mono">{{ $requirement->code }} · {{ $requirement->title }}</span>
                                        <form method="POST" action="{{ route('test-cases.requirements.destroy', [$testCase, $requirement]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-secondary btn-sm">Lepas</button>
                                        </form>
                                    </div>
                                @empty
                                    <span class="cell-muted">Belum tertaut ke requirement.</span>
                                @endforelse
                            </div>
                            <form method="POST" action="{{ route('test-cases.requirements.store', $testCase) }}" class="flex mt-2" style="gap:6px">
                                @csrf
                                <select name="requirement_id" class="select" style="flex:1" required>
                                    <option value="">Pilih requirement…</option>
                                    @foreach ($availableRequirements as $requirement)
                                        <option value="{{ $requirement->id }}">{{ $requirement->code }} · {{ $requirement->title }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-secondary btn-sm">Tautkan</button>
                            </form>
                        </div>

                        <div class="meta-item">
                            <div class="label">Ronde UAT</div>
                            <div class="value">
                                @forelse ($testCase->cycles as $cycle)
                                    <div class="flex-between" style="gap:8px">
                                        <span>{{ $cycle->name }}</span>
                                        <span class="flex" style="gap:6px;align-items:center">
                                            <span class="badge {{ $cycle->status === 'aktif' ? 'badge-passed' : 'badge-neutral' }}">{{ $cycle->statusLabel() }}</span>
                                            <form method="POST" action="{{ route('cycles.test-cases.remove', [$cycle, $testCase]) }}" data-confirm="Keluarkan test case dari ronde {{ $cycle->name }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="icon-btn danger" title="Keluarkan dari ronde">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
                                                </button>
                                            </form>
                                        </span>
                                    </div>
                                @empty
                                    <span class="cell-muted">Belum masuk ronde UAT.</span>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
            </details>

            <details class="card side-panel">
                <summary>
                    <span>Riwayat Eksekusi</span>
                    <span class="side-panel-meta">{{ $testCase->runs->count() }} run</span>
                </summary>
                <div class="card-body">
                    <form method="POST" action="{{ route('test-cases.runs.store', $testCase) }}">
                        @csrf

                        <div class="field">
                            <label for="run_result">Hasil Uji Ulang</label>
                            <select id="run_result" name="result" class="select" required>
                                @foreach (\App\Models\TestCase::RESULTS as $result)
                                    <option value="{{ $result }}">{{ $result }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="field mt-3">
                            <label for="run_date">Tanggal Uji</label>
                            <input id="run_date" type="date" name="test_date" value="{{ now()->toDateString() }}" class="input">
                        </div>

                        <div class="field mt-3">
                            <label for="run_notes">Catatan</label>
                            <input id="run_notes" type="text" name="notes" class="input" maxlength="2000" placeholder="Catatan hasil uji ulang">
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-secondary btn-sm">Catat Uji Ulang</button>
                        </div>
                    </form>

                    <div class="divider"></div>

                    @forelse ($testCase->runs as $run)
                        <div class="flex-between" style="padding:8px 0;border-bottom:1px solid #f1f5f9;gap:10px">
                            <div style="flex:1">
                                <div class="cell-title">Attempt #{{ $run->attempt }} · {{ $run->resultLabel() }}</div>
                                <div class="cell-sub">
                                    {{ $run->test_date?->format('d/m/Y') ?? 'Tanpa tanggal' }}
                                    · {{ $run->tester_name ?: 'Tanpa tester' }}
                                    @if ($run->notes) · {{ $run->notes }} @endif
                                </div>
                            </div>
                            <span class="badge {{ $run->result === 'Passed' ? 'badge-passed' : ($run->result === 'Failed' ? 'badge-failed' : 'badge-neutral') }}">{{ $run->resultLabel() }}</span>
                        </div>
                    @empty
                        <div class="small muted">Belum ada riwayat uji ulang.</div>
                    @endforelse
                </div>
            </details>

            <details class="card side-panel">
                <summary>
                    <span>Temuan</span>
                    <span class="side-panel-meta">{{ $testCase->findings->count() }} temuan</span>
                </summary>
                <div class="card-body">
                    <details style="margin-bottom:12px">
                        <summary class="btn btn-secondary btn-sm" style="display:inline-block;cursor:pointer">+ Catat Temuan</summary>

                        <form method="POST" action="{{ route('findings.store') }}" style="margin-top:12px">
                            @csrf
                            <input type="hidden" name="test_case_id" value="{{ $testCase->id }}">
                            <input type="hidden" name="test_project_id" value="{{ $testCase->test_project_id }}">
                            <input type="hidden" name="return" value="case">

                            <div class="field">
                                <label for="finding_title">Judul Temuan <span class="required">*</span></label>
                                <input id="finding_title" type="text" name="title" class="input" required maxlength="200" placeholder="Contoh: Tombol simpan tidak merespons">
                            </div>

                            <div class="field mt-2">
                                <label for="finding_description">Deskripsi</label>
                                <textarea id="finding_description" name="description" rows="3" class="textarea" maxlength="5000" placeholder="Langkah reproduksi dan hasil aktual…"></textarea>
                            </div>

                            <div class="field mt-2">
                                <label for="finding_severity">Severity <span class="required">*</span></label>
                                <select id="finding_severity" name="severity" class="select" required>
                                    @foreach (\App\Models\UatFinding::SEVERITIES as $value => $label)
                                        <option value="{{ $value }}" @selected($value === 'sedang')>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="field mt-2">
                                <label for="finding_status">Status <span class="required">*</span></label>
                                <select id="finding_status" name="status" class="select" required>
                                    @foreach (\App\Models\UatFinding::STATUSES as $value => $label)
                                        <option value="{{ $value }}" @selected($value === 'terbuka')>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="field mt-2">
                                <label for="finding_assignee">PIC</label>
                                <select id="finding_assignee" name="assignee_id" class="select">
                                    <option value="">Belum ditentukan</option>
                                    @foreach ($testers as $tester)
                                        <option value="{{ $tester->id }}">{{ $tester->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="field mt-2">
                                <label for="finding_due_date">Target Selesai</label>
                                <input id="finding_due_date" type="date" name="due_date" class="input">
                            </div>

                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary btn-sm">Simpan Temuan</button>
                            </div>
                        </form>
                    </details>

                    @forelse ($testCase->findings as $finding)
                        <div style="padding:8px 0;border-bottom:1px solid #f1f5f9">
                            <div class="flex-between" style="gap:10px">
                                <div style="flex:1">
                                    <div class="cell-title">
                                        <a href="{{ route('findings.show', $finding) }}">{{ $finding->title }}</a>
                                    </div>
                                    <div class="cell-sub">
                                        {{ $finding->severityLabel() }}
                                        · {{ $finding->assignee?->name ?? 'Tanpa PIC' }}
                                        @if ($finding->due_date) · target {{ $finding->due_date->format('d/m/Y') }} @endif
                                    </div>
                                </div>
                                <span class="badge {{ $finding->status === 'ditutup' || $finding->status === 'selesai' ? 'badge-passed' : 'badge-neutral' }}">{{ $finding->statusLabel() }}</span>
                            </div>

                            <form method="POST" action="{{ route('findings.update', $finding) }}" class="flex mt-2" style="gap:6px">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="test_case_id" value="{{ $testCase->id }}">
                                <input type="hidden" name="test_project_id" value="{{ $testCase->test_project_id }}">
                                <input type="hidden" name="title" value="{{ $finding->title }}">
                                <input type="hidden" name="description" value="{{ $finding->description }}">
                                <input type="hidden" name="severity" value="{{ $finding->severity }}">
                                <input type="hidden" name="assignee_id" value="{{ $finding->assignee_id }}">
                                <input type="hidden" name="due_date" value="{{ $finding->due_date?->format('Y-m-d') }}">
                                <input type="hidden" name="return" value="case">
                                <select name="status" class="select" style="flex:1" aria-label="Ubah status temuan {{ $finding->title }}">
                                    @foreach (\App\Models\UatFinding::STATUSES as $value => $label)
                                        <option value="{{ $value }}" @selected($finding->status === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-secondary btn-sm">Simpan</button>
                            </form>
                        </div>
                    @empty
                        <div class="small muted">Belum ada temuan pada test case ini.</div>
                    @endforelse
                </div>
            </details>
        </aside>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>File Evidence</h2>
                <p>{{ $testCase->evidences->count() }} file terunggah. Maksimal 10 file per unggahan. Gambar 5 MB, rekaman layar 35 MB per file.</p>
            </div>
            <div class="flex" style="gap:8px;flex-wrap:wrap" data-evidence-capture
                 data-upload-url="{{ route('test-cases.evidence.store', $testCase) }}"
                 data-file-base="{{ \Illuminate\Support\Str::slug($testCase->test_id ?: 'test-case-'.$testCase->id, '-') }}">
                <button type="button" class="btn btn-primary btn-sm" id="captureScreenshotBtn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3Z"/><circle cx="12" cy="13" r="3"/></svg>
                    Screenshot Layar
                </button>
                <button type="button" class="btn btn-secondary btn-sm" id="captureRecordBtn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="4" fill="currentColor"/></svg>
                    <span id="captureRecordLabel">Rekam Layar</span>
                </button>
                <button type="button" class="btn btn-secondary btn-sm" id="capturePasteBtn">Tempel (Ctrl+V)</button>
                @if ($testCase->evidences->isNotEmpty())
                    <a href="{{ route('test-cases.evidence.zip', $testCase) }}" class="btn btn-secondary btn-sm">Unduh ZIP</a>
                    <a href="{{ route('test-cases.guide-steps.edit', $testCase) }}" class="btn btn-secondary btn-sm">Atur Langkah Guide</a>
                @endif
            </div>
        </div>
        <div class="card-body">
            <div class="field">
                <div class="hint">Bukti cepat: klik <strong>Screenshot Layar</strong>, lalu pilih layar/tab dan klik <strong>Ambil Screenshot</strong> di jendela melayang. Crop, coret, atau beri anotasi sebelum disimpan. <strong>Rekam Layar</strong> merekam aktivitas dan bisa dihentikan dari jendela melayang. <strong>Tempel</strong> memakai gambar dari clipboard. File otomatis diberi nama sesuai test case, misalnya <span class="mono">{{ \Illuminate\Support\Str::slug($testCase->test_id ?: 'test-case-'.$testCase->id, '-') }}-screenshot-20261214-153000.png</span>.</div>
            </div>
            <p class="small muted" id="captureStatus" role="status" aria-live="polite"></p>

            <form method="POST" action="{{ route('test-cases.evidence.store', $testCase) }}" enctype="multipart/form-data" class="evidence-upload">
                @csrf

                <div class="field" style="flex:1">
                    <label for="files">Tambah file evidence</label>
                    <input id="files" type="file" name="files[]" class="input @error('files') is-invalid @enderror" accept=".jpg,.jpeg,.png,.webp,.gif,.webm,.mp4,.pdf,.doc,.docx,.xls,.xlsx" multiple required>
                    <div class="hint">Gambar, rekaman layar, PDF, Word, atau Excel. Pilih beberapa file sekaligus bila perlu.</div>
                    @error('files')<div class="error-text">{{ $message }}</div>@enderror
                    @error('files.*')<div class="error-text">{{ $message }}</div>@enderror
                </div>

                <button type="submit" class="btn btn-primary">Unggah</button>
            </form>

            <div class="divider"></div>

            @if ($testCase->evidences->isEmpty())
                <div class="empty">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/></svg>
                    <p>Belum ada file evidence. Unggah screenshot atau dokumen pendukung pengujian.</p>
                </div>
            @else
                <div class="evidence-grid">
                    @foreach ($testCase->evidences as $evidence)
                        <div class="evidence-item">
                            <div class="evidence-item-head">
                                <div>
                                    <div class="cell-title">
                                        {{ $evidence->original_name }}
                                        @if (\Illuminate\Support\Str::contains($evidence->original_name, '-edited'))
                                            <span class="badge badge-neutral" title="Gambar hasil suntingan">Hasil edit</span>
                                        @endif
                                    </div>
                                    <div class="cell-sub">
                                        {{ $evidence->humanSize() }}
                                        · {{ $evidence->created_at?->format('d/m/Y H:i') }}
                                        @if ($evidence->uploader)
                                            · {{ $evidence->uploader->name }}
                                        @endif
                                    </div>
                                </div>
                                <span class="badge badge-neutral">{{ strtoupper($evidence->extension() ?: 'FILE') }}</span>
                            </div>

                            <div class="evidence-preview">
                                @if ($evidence->isImage())
                                    <a href="{{ route('test-cases.evidence.preview', [$testCase, $evidence]) }}" target="_blank" rel="noopener">
                                        <img src="{{ route('test-cases.evidence.preview', [$testCase, $evidence]) }}" alt="Evidence {{ $evidence->original_name }}">
                                    </a>
                                @elseif ($evidence->isVideo())
                                    <video src="{{ route('test-cases.evidence.preview', [$testCase, $evidence]) }}" controls preload="metadata"></video>
                                @elseif ($evidence->isPdf())
                                    <iframe src="{{ route('test-cases.evidence.preview', [$testCase, $evidence]) }}" title="Evidence {{ $evidence->original_name }}"></iframe>
                                @else
                                    <div class="evidence-file-placeholder">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/></svg>
                                        <span>Pratinjau tidak tersedia untuk tipe file ini.</span>
                                    </div>
                                @endif
                            </div>

                            <div class="evidence-item-actions">
                                @if ($evidence->isImage())
                                    <button type="button" class="btn btn-secondary btn-sm"
                                        data-edit-capture
                                        data-capture-url="{{ route('test-cases.evidence.preview', [$testCase, $evidence]) }}"
                                        data-capture-update="{{ route('test-cases.evidence.update', [$testCase, $evidence]) }}"
                                        data-capture-name="{{ \Illuminate\Support\Str::slug(pathinfo($evidence->original_name, PATHINFO_FILENAME)) }}-edited">Edit</button>
                                @endif
                                @if ($evidence->isPreviewable())
                                    <a href="{{ route('test-cases.evidence.preview', [$testCase, $evidence]) }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">Pratinjau</a>
                                @endif
                                <a href="{{ route('test-cases.evidence.download', [$testCase, $evidence]) }}" class="btn btn-secondary btn-sm">Unduh</a>
                                <form method="POST" action="{{ route('test-cases.evidence.destroy', [$testCase, $evidence]) }}" data-confirm="Hapus file evidence {{ $evidence->original_name }}?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Komentar</h2>
                <p>Diskusi dan catatan untuk test case ini.</p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('test-cases.comments.store', $testCase) }}" class="mb-3">
                @csrf
                <div class="field">
                    <textarea name="body" rows="2" class="textarea" placeholder="Tulis komentar…" required>{{ old('body') }}</textarea>
                    @error('body')<div class="error-text">{{ $message }}</div>@enderror
                </div>
                <div class="mt-2">
                    <button type="submit" class="btn btn-primary btn-sm">Kirim Komentar</button>
                </div>
            </form>

            @forelse ($testCase->comments as $comment)
                <div class="audit-item">
                    <div class="audit-head">
                        <div>
                            <strong>{{ $comment->user?->name ?? 'Pengguna' }}</strong>
                        </div>
                        <span class="small muted">{{ $comment->created_at?->format('d/m/Y H:i') }}</span>
                    </div>
                    <div style="white-space:pre-line">{{ $comment->body }}</div>
                    @if (auth()->user()->isAdmin() || $comment->user_id === auth()->id())
                        <form method="POST" action="{{ route('test-cases.comments.destroy', [$testCase, $comment]) }}" data-confirm="Hapus komentar ini?">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="link-danger small">Hapus</button>
                        </form>
                    @endif
                </div>
            @empty
                <div class="small muted">Belum ada komentar.</div>
            @endforelse
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Riwayat Perubahan</h2>
                <p>20 perubahan terakhir pada test case ini.</p>
            </div>
        </div>
        <div class="card-body">
            @forelse ($testCase->audits as $audit)
                <div class="audit-item">
                    <div class="audit-head">
                        <div>
                            <strong>{{ $audit->user?->name ?? 'Sistem' }}</strong>
                            <span class="badge badge-neutral">{{ $audit->actionLabel() }}</span>
                        </div>
                        <span class="small muted">{{ $audit->created_at?->format('d/m/Y H:i') }}</span>
                    </div>

                    @if ($audit->changes)
                        <ul class="audit-changes">
                            @foreach ($audit->changes as $field => $change)
                                <li>
                                    <span class="audit-field">{{ \App\Support\TestCaseAuditLogger::fieldLabel($field) }}</span>
                                    <span class="audit-old">{{ \Illuminate\Support\Str::limit((string) ($change['old'] ?? '—'), 90) }}</span>
                                    <span class="audit-arrow">→</span>
                                    <span class="audit-new">{{ \Illuminate\Support\Str::limit((string) ($change['new'] ?? '—'), 90) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <div class="small muted">Test case dibuat.</div>
                    @endif
                </div>
            @empty
                <div class="small muted">Belum ada riwayat perubahan. Riwayat akan tercatat saat test case diperbarui.</div>
            @endforelse
        </div>
    </div>

    @include('partials.screen-capture-editor')
@endsection

@push('scripts')
    <script src="{{ asset('js/screen-capture.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (! window.ScreenCapture) {
                return;
            }

            ScreenCapture.init({
                nameBase: @json(\Illuminate\Support\Str::slug($testCase->test_id ?: 'test-case-'.$testCase->id, '-')),
                uploadUrl: @json(route('test-cases.evidence.store', $testCase)),
                statusId: 'captureStatus',
                screenshotButtonId: 'captureScreenshotBtn',
                recordButtonId: 'captureRecordBtn',
                recordLabelId: 'captureRecordLabel',
                pasteButtonId: 'capturePasteBtn'
            });

            document.querySelectorAll('[data-edit-capture]').forEach(function (button) {
                button.addEventListener('click', function () {
                    ScreenCapture.openUrl(
                        button.getAttribute('data-capture-url'),
                        button.getAttribute('data-capture-name'),
                        button.getAttribute('data-capture-update')
                    );
                });
            });
        });
    </script>
@endpush
