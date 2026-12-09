@extends('layouts.app')

@section('title', 'Atur Langkah Manual Guide')
@section('subtitle', $testCase->test_id.' · '.($testCase->function_name ?: $testCase->module))

@section('content')
    <div class="page-head">
        <div>
            <h2>Urutan &amp; Caption Manual Guide</h2>
            <p>Atur urutan screenshot dan tulis judul langkah yang akan muncul pada manual guide PDF/PPTX.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('test-cases.show', $testCase) }}" class="btn btn-secondary">Kembali ke Detail</a>
        </div>
    </div>

    @if ($testCase->evidences->isEmpty())
        <div class="card">
            <div class="card-body">
                <div class="empty">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/></svg>
                    <h3>Belum ada file evidence</h3>
                    <p>Unggah screenshot terlebih dahulu pada halaman detail test case.</p>
                    <a href="{{ route('test-cases.show', $testCase) }}" class="btn btn-primary">Buka Detail Test Case</a>
                </div>
            </div>
        </div>
    @else
        <div class="alert alert-info">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
            <div>Nomor kecil ditampilkan lebih dulu. Caption kosong akan memakai judul fungsi test case. Hanya file gambar yang tampil di manual guide.</div>
        </div>

        <form method="POST" action="{{ route('test-cases.guide-steps.update', $testCase) }}">
            @csrf
            @method('PUT')

            <div class="card">
                <div class="card-header">
                    <div>
                        <h2>Langkah Manual Guide</h2>
                        <p>{{ $testCase->evidences->count() }} file evidence.</p>
                    </div>
                </div>
                <div class="card-body">
                    <div class="stack" style="gap:12px">
                        @foreach ($testCase->evidences as $evidence)
                            <div class="guide-step-row">
                                <div class="guide-step-thumb">
                                    @if ($evidence->isImage())
                                        <img src="{{ route('test-cases.evidence.preview', [$testCase, $evidence]) }}" alt="{{ $evidence->original_name }}">
                                    @else
                                        <span class="badge badge-neutral">{{ strtoupper($evidence->extension() ?: 'FILE') }}</span>
                                    @endif
                                </div>

                                <div class="field" style="width:110px">
                                    <label for="order_{{ $evidence->id }}">Urutan</label>
                                    <input id="order_{{ $evidence->id }}" type="number" name="steps[{{ $evidence->id }}][order]" value="{{ old('steps.'.$evidence->id.'.order', $evidence->guide_order) }}" min="1" max="999" class="input">
                                </div>

                                <div class="field" style="flex:1">
                                    <label for="caption_{{ $evidence->id }}">Caption / Judul Langkah</label>
                                    <input id="caption_{{ $evidence->id }}" type="text" name="steps[{{ $evidence->id }}][caption]" value="{{ old('steps.'.$evidence->id.'.caption', $evidence->guide_caption) }}" class="input" maxlength="200" placeholder="{{ $evidence->isImage() ? 'Contoh: Membuka dashboard utama' : 'Bukan gambar — tidak tampil di manual guide' }}">
                                    <div class="hint">{{ $evidence->original_name }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="form-actions">
                        <a href="{{ route('test-cases.show', $testCase) }}" class="btn btn-secondary">Batal</a>
                        <button type="submit" class="btn btn-primary">Simpan Urutan &amp; Caption</button>
                    </div>
                </div>
            </div>
        </form>
    @endif
@endsection
