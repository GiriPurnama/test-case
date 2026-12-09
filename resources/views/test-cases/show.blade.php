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
            </div>
            <p>{{ $testCase->function_name ?: $testCase->module }} · {{ $testCase->module }}</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('test-cases.index') }}" class="btn btn-secondary">Kembali</a>
            <a href="{{ route('test-cases.copy', $testCase) }}" class="btn btn-secondary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                Copy
            </a>
            <a href="{{ route('test-cases.edit', $testCase) }}" class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                Edit
            </a>
            <form method="POST" action="{{ route('test-cases.destroy', $testCase) }}" data-confirm="Hapus test case {{ $testCase->test_id }}?">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger">Hapus</button>
            </form>
        </div>
    </div>

    <div class="detail-grid">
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
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2>Hasil Eksekusi</h2>
                <span class="small muted">Ubah status, tanggal uji & catatan langsung di sini.</span>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('test-cases.quick-update', $testCase) }}">
                    @csrf
                    @method('PATCH')

                    <div class="form-grid">
                        <div class="field col-6">
                            <label for="quick_result">Test Result</label>
                            <select id="quick_result" name="result" class="select @error('result') is-invalid @enderror" required>
                                @foreach (\App\Models\TestCase::RESULTS as $result)
                                    <option value="{{ $result }}" @selected(old('result', $testCase->result) === $result)>{{ $result }}</option>
                                @endforeach
                            </select>
                            @error('result')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field col-6">
                            <label for="quick_test_date">Tanggal Uji</label>
                            <input id="quick_test_date" type="date" name="test_date" value="{{ old('test_date', $testCase->test_date?->format('Y-m-d')) }}" class="input @error('test_date') is-invalid @enderror">
                            <div class="hint">Kosongkan jika belum diuji.</div>
                            @error('test_date')<div class="error-text">{{ $message }}</div>@enderror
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

                <div class="meta-grid" style="grid-template-columns:1fr">
                    <div class="meta-item">
                        <div class="label">Nama Tester</div>
                        <div class="value">{{ $testCase->tester_name ?: '—' }}</div>
                    </div>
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
                </div>

                <div class="divider"></div>

                <div class="meta-grid" style="grid-template-columns:1fr">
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
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>File Evidence</h2>
                <p>{{ $testCase->evidences->count() }} file terunggah. Maksimal 10 file per unggahan, 5 MB per file.</p>
            </div>
            @if ($testCase->evidences->isNotEmpty())
                <div class="flex" style="gap:8px">
                    <a href="{{ route('test-cases.evidence.zip', $testCase) }}" class="btn btn-secondary btn-sm">Unduh ZIP</a>
                    <a href="{{ route('test-cases.guide-steps.edit', $testCase) }}" class="btn btn-secondary btn-sm">Atur Langkah Guide</a>
                </div>
            @endif
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('test-cases.evidence.store', $testCase) }}" enctype="multipart/form-data" class="evidence-upload">
                @csrf

                <div class="field" style="flex:1">
                    <label for="files">Tambah file evidence</label>
                    <input id="files" type="file" name="files[]" class="input @error('files') is-invalid @enderror" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.doc,.docx,.xls,.xlsx" multiple required>
                    <div class="hint">Gambar, PDF, Word, atau Excel. Pilih beberapa file sekaligus bila perlu.</div>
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
                                    <div class="cell-title">{{ $evidence->original_name }}</div>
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
@endsection
