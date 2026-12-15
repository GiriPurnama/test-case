@extends('layouts.app')

@section('title', 'Riwayat Export Manual Guide')
@section('subtitle', 'Unduh ulang, atur versi, setujui, dan bagikan manual guide')

@section('content')
    <div class="page-head">
        <div>
            <h2>Riwayat Export Manual Guide</h2>
            <p>{{ number_format($exports->total(), 0, ',', '.') }} export tersimpan. File dapat diunduh ulang tanpa membuat ulang panduan.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('manual-guide.index') }}" class="btn btn-primary">Buat Manual Guide</a>
            <a href="{{ route('test-cases.index') }}" class="btn btn-secondary">Kembali ke Test Case</a>
        </div>
    </div>

    <div class="card filter-card">
        <div class="card-body">
            <form method="GET" action="{{ route('manual-guide.history.compare') }}">
                <div class="filter-grid">
                    <div class="field col-5">
                        <label for="left">Versi Lama</label>
                        <select id="left" name="left" class="select" required>
                            <option value="">Pilih export…</option>
                            @foreach ($allExports as $item)
                                <option value="{{ $item->id }}" @selected((int) request('left') === $item->id)>
                                    #{{ $item->id }} · {{ $item->title }} {{ $item->version ? '('.$item->version.')' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-5">
                        <label for="right">Versi Baru</label>
                        <select id="right" name="right" class="select" required>
                            <option value="">Pilih export…</option>
                            @foreach ($allExports as $item)
                                <option value="{{ $item->id }}" @selected((int) request('right') === $item->id)>
                                    #{{ $item->id }} · {{ $item->title }} {{ $item->version ? '('.$item->version.')' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-2">
                        <label>&nbsp;</label>
                        <button type="submit" class="btn btn-secondary" style="width:100%">Bandingkan</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col">Judul</th>
                        <th scope="col">Versi</th>
                        <th scope="col">Format</th>
                        <th scope="col">Isi</th>
                        <th scope="col">Dibuat Oleh</th>
                        <th scope="col">Waktu</th>
                        <th scope="col" style="width:240px"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($exports as $export)
                        <tr>
                            <td>
                                <div class="cell-title">{{ $export->title }}</div>
                                <div class="cell-sub">{{ $export->file_name }}</div>
                                @if ($export->change_note)
                                    <div class="cell-sub">Catatan: {{ $export->change_note }}</div>
                                @endif
                                @if ($export->isApproved())
                                    <div class="small" style="margin-top:4px">
                                        <span class="badge badge-passed">Disetujui {{ $export->approved_name }}</span>
                                        <span class="muted">{{ $export->approved_at?->format('d/m/Y H:i') }}</span>
                                    </div>
                                @endif
                            </td>
                            <td>
                                <div class="cell-title">{{ $export->version ?: '—' }}</div>
                                <span class="badge {{ $export->status === 'final' ? 'badge-passed' : 'badge-neutral' }}">{{ $export->statusLabel() }}</span>
                            </td>
                            <td>
                                <span class="badge badge-neutral">{{ $export->formatLabel() }}</span>
                                <div class="cell-sub">{{ $export->narrationLabel() }}</div>
                            </td>
                            <td class="cell-muted">
                                {{ $export->case_count }} test case
                                <div class="cell-sub">{{ $export->step_count }} langkah</div>
                            </td>
                            <td class="cell-muted">{{ $export->user?->name ?? '—' }}</td>
                            <td class="cell-muted nowrap">
                                {{ $export->created_at?->format('d/m/Y H:i') }}
                                @if ($export->share_token)
                                    <div class="cell-sub">{{ $export->share_views }}x dibuka</div>
                                @endif
                            </td>
                            <td>
                                <div class="actions" style="flex-wrap:wrap">
                                    <a href="{{ route('manual-guide.history.download', $export) }}" class="btn btn-secondary btn-sm">Unduh</a>
                                    <form method="POST" action="{{ route('manual-guide.history.reexport', $export) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-secondary btn-sm">Buat Ulang</button>
                                    </form>
                                    @if (auth()->user()->isAdmin() && ! $export->isApproved())
                                        <form method="POST" action="{{ route('manual-guide.history.approve', $export) }}" data-confirm="Setujui dan tandai manual guide ini final?">
                                            @csrf
                                            <button type="submit" class="btn btn-primary btn-sm">Setujui</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('manual-guide.history.destroy', $export) }}" data-confirm="Hapus riwayat export &quot;{{ $export->title }}&quot;?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                    </form>
                                </div>

                                <details style="margin-top:8px">
                                    <summary class="small muted" style="cursor:pointer">Versi, link &amp; aktivitas</summary>

                                    <form method="POST" action="{{ route('manual-guide.history.update', $export) }}" style="margin-top:8px">
                                        @csrf
                                        @method('PUT')
                                        <div class="field">
                                            <label for="version_{{ $export->id }}">Versi</label>
                                            <input id="version_{{ $export->id }}" type="text" name="version" value="{{ $export->version }}" class="input" maxlength="30" placeholder="v1.0">
                                        </div>
                                        <div class="field mt-2">
                                            <label for="status_{{ $export->id }}">Status</label>
                                            <select id="status_{{ $export->id }}" name="status" class="select">
                                                <option value="draft" @selected($export->status === 'draft')>Draf</option>
                                                <option value="final" @selected($export->status === 'final')>Final</option>
                                            </select>
                                        </div>
                                        <div class="field mt-2">
                                            <label for="note_{{ $export->id }}">Catatan Perubahan</label>
                                            <input id="note_{{ $export->id }}" type="text" name="change_note" value="{{ $export->change_note }}" class="input" maxlength="1000">
                                        </div>
                                        <button type="submit" class="btn btn-secondary btn-sm mt-2">Simpan</button>
                                    </form>

                                    <div class="divider"></div>

                                    @if ($export->isShared())
                                        <div class="small muted">Link publik aktif sampai {{ $export->share_expires_at->format('d/m/Y H:i') }} · {{ $export->share_views }}x dibuka.</div>
                                        <input type="text" class="input mt-2" value="{{ $export->shareUrl() }}" readonly onclick="this.select()">
                                        <form method="POST" action="{{ route('manual-guide.history.unshare', $export) }}" style="margin-top:8px">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger btn-sm">Cabut Link</button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('manual-guide.history.share', $export) }}">
                                            @csrf
                                            <div class="field">
                                                <label for="days_{{ $export->id }}">Bagikan sebagai link publik</label>
                                                <select id="days_{{ $export->id }}" name="expires_days" class="select">
                                                    <option value="7">Berlaku 7 hari</option>
                                                    <option value="30" selected>Berlaku 30 hari</option>
                                                    <option value="90">Berlaku 90 hari</option>
                                                </select>
                                            </div>
                                            <button type="submit" class="btn btn-secondary btn-sm mt-2">Buat Link</button>
                                        </form>
                                    @endif

                                    <div class="divider"></div>

                                    <div class="small muted" style="margin-bottom:6px">Aktivitas terakhir:</div>
                                    @forelse ($export->logs->take(5) as $log)
                                        <div class="small" style="padding:3px 0;border-bottom:1px solid #f1f5f9">
                                            {{ $log->actionLabel() }} · {{ $log->user?->name ?? 'Publik' }} · {{ $log->created_at?->format('d/m/Y H:i') }}
                                        </div>
                                    @empty
                                        <div class="small muted">Belum ada aktivitas.</div>
                                    @endforelse
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty">
                                    <h3>Belum ada riwayat export</h3>
                                    <p>Setiap manual guide PDF/PPTX yang dibuat akan tersimpan di sini dan bisa diunduh ulang.</p>
                                    <a href="{{ route('manual-guide.index') }}" class="btn btn-primary">Buat Manual Guide</a>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $exports->links('partials.pagination') }}
    </div>
@endsection
