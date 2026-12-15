@extends('layouts.app')

@section('title', 'Langkah Eksekusi')
@section('subtitle', $testCase->test_id.' · '.($testCase->function_name ?: $testCase->module))

@section('content')
    <div class="page-head">
        <div>
            <h2>Langkah Eksekusi</h2>
            <p>Checklist per langkah untuk menjalankan pengujian dan menyimpan status tiap langkah.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('test-cases.show', $testCase) }}" class="btn btn-secondary">Kembali ke Detail</a>
        </div>
    </div>

    <div class="grid-2">
        <div class="stack">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2>Daftar Langkah</h2>
                        <p>{{ $testCase->steps->count() }} langkah terdaftar.</p>
                    </div>
                </div>
                <div class="card-body">
                    @forelse ($testCase->steps as $step)
                        <div class="card mb-3">
                            <div class="card-body">
                                <form method="POST" action="{{ route('test-case-steps.update', $step) }}">
                                    @csrf
                                    @method('PUT')

                                    <div class="form-grid">
                                        <div class="field col-2">
                                            <label for="position_{{ $step->id }}">Urutan</label>
                                            <input id="position_{{ $step->id }}" type="number" name="position" value="{{ old('position', $step->position) }}" min="1" max="999" class="input">
                                        </div>

                                        <div class="field col-10">
                                            <label for="status_{{ $step->id }}">Status Langkah</label>
                                            <select id="status_{{ $step->id }}" name="status" class="select">
                                                @foreach (\App\Models\TestCaseStep::STATUSES as $value => $label)
                                                    <option value="{{ $value }}" @selected(old('status', $step->status) === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div class="field col-12">
                                            <label for="step_{{ $step->id }}">Langkah</label>
                                            <textarea id="step_{{ $step->id }}" name="step" rows="2" class="textarea" required>{{ old('step', $step->step) }}</textarea>
                                        </div>

                                        <div class="field col-12">
                                            <label for="expected_{{ $step->id }}">Hasil yang Diharapkan</label>
                                            <textarea id="expected_{{ $step->id }}" name="expected" rows="2" class="textarea">{{ old('expected', $step->expected) }}</textarea>
                                        </div>

                                        <div class="field col-12">
                                            <label for="note_{{ $step->id }}">Catatan</label>
                                            <input id="note_{{ $step->id }}" type="text" name="note" value="{{ old('note', $step->note) }}" class="input" maxlength="2000" placeholder="Catatan hasil eksekusi langkah ini">
                                        </div>
                                    </div>

                                    <div class="form-actions">
                                        <button type="submit" class="btn btn-primary btn-sm">Simpan Langkah</button>
                                    </div>
                                </form>

                                <form method="POST" action="{{ route('test-case-steps.destroy', $step) }}" data-confirm="Hapus langkah ini?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger btn-sm">Hapus Langkah</button>
                                </form>

                                <form method="POST" action="{{ route('step-templates.store') }}">
                                    @csrf
                                    <input type="hidden" name="test_project_id" value="{{ $testCase->test_project_id }}">
                                    <input type="hidden" name="module" value="{{ $testCase->module }}">
                                    <input type="hidden" name="action" value="{{ $step->step }}">
                                    <input type="hidden" name="expected_result" value="{{ $step->expected }}">
                                    <button type="submit" class="btn btn-secondary btn-sm">Simpan ke Pustaka</button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <div class="empty">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/></svg>
                            <h3>Belum ada langkah eksekusi</h3>
                            <p>Tambahkan langkah-langkah pengujian agar dapat dijalankan sebagai checklist.</p>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="stack">
            <div class="card">
                <div class="card-header">
                    <h2>Tambah Langkah</h2>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('test-case-steps.store', $testCase) }}">
                        @csrf

                        <div class="field">
                            <label for="new_step">Langkah</label>
                            <textarea id="new_step" name="step" rows="3" class="textarea @error('step') is-invalid @enderror" required placeholder="Contoh: Login menggunakan akun UAT"></textarea>
                            @error('step')<div class="error-text">{{ $message }}</div>@enderror
                        </div>

                        <div class="field mt-3">
                            <label for="new_expected">Hasil yang Diharapkan</label>
                            <textarea id="new_expected" name="expected" rows="2" class="textarea" placeholder="Contoh: Dashboard tampil tanpa error"></textarea>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Tambah Langkah</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Pustaka Langkah</h2>
                </div>
                <div class="card-body">
                    @if ($stepTemplates->isEmpty())
                        <div class="small muted">Belum ada langkah tersimpan di pustaka.</div>
                    @else
                        <form method="POST" action="{{ route('test-case-steps.from-template', $testCase) }}">
                            @csrf
                            <div class="field">
                                <label for="step_template_id">Tambah dari Pustaka</label>
                                <select id="step_template_id" name="step_template_id" class="select" required>
                                    <option value="">Pilih langkah tersimpan…</option>
                                    @foreach ($stepTemplates as $template)
                                        <option value="{{ $template->id }}">{{ $template->module ? '['.$template->module.'] ' : '' }}{{ \Illuminate\Support\Str::limit($template->action, 80) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-actions">
                                <button type="submit" class="btn btn-secondary">Tambahkan</button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>

            @if ($testCase->procedure_test)
                <div class="card">
                    <div class="card-header">
                        <h2>Procedure Test (Teks Asli)</h2>
                    </div>
                    <div class="card-body">
                        <div class="prose-block">{{ $testCase->procedure_test }}</div>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
