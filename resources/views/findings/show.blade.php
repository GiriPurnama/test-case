@extends('layouts.app')

@section('title', 'Detail Temuan')
@section('subtitle', $finding->title)

@section('content')
    <div class="page-head">
        <div>
            <div class="flex" style="gap:10px;flex-wrap:wrap">
                <h2>{{ $finding->title }}</h2>
                <span class="badge {{ $finding->severity === 'kritis' ? 'badge-failed' : ($finding->severity === 'tinggi' ? 'badge-blocked' : 'badge-neutral') }}">{{ $finding->severityLabel() }}</span>
                <span class="badge {{ $finding->status === 'ditutup' || $finding->status === 'selesai' ? 'badge-passed' : 'badge-neutral' }}">{{ $finding->statusLabel() }}</span>
            </div>
            <p>Dibuat {{ $finding->created_at?->format('d/m/Y H:i') }} · umur {{ $finding->ageInDays() }} hari</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('findings.index') }}" class="btn btn-secondary">Kembali</a>
            @if ($finding->isSyncedToTracker())
                @if ($finding->issue_url)
                    <a href="{{ $finding->issue_url }}" target="_blank" rel="noopener" class="btn btn-secondary">Buka Tiket {{ $finding->issue_key }}</a>
                @else
                    <span class="badge badge-passed">Tiket: {{ $finding->issue_key }}</span>
                @endif
            @elseif ($trackerReady)
                <form method="POST" action="{{ route('findings.tracker', $finding) }}">
                    @csrf
                    <button type="submit" class="btn btn-secondary">Kirim ke Issue Tracker</button>
                </form>
            @endif
            <a href="{{ route('findings.edit', $finding) }}" class="btn btn-primary">Edit</a>
            <form method="POST" action="{{ route('findings.destroy', $finding) }}" data-confirm="Hapus temuan ini?">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger">Hapus</button>
            </form>
        </div>
    </div>

    @error('tracker')
        <div class="alert alert-danger">{{ $message }}</div>
    @enderror

    <div class="detail-grid">
        <div class="card">
            <div class="card-header">
                <h2>Detail Temuan</h2>
            </div>
            <div class="card-body">
                <div class="prose-block">{{ $finding->description ?: 'Tidak ada deskripsi.' }}</div>

                @if ($finding->isSyncedToTracker())
                    <div class="divider"></div>
                    <div class="small muted">
                        Dikirim ke issue tracker {{ $finding->issue_pushed_at?->format('d/m/Y H:i') }}
                        @if ($finding->issue_key) · Key: <strong>{{ $finding->issue_key }}</strong> @endif
                    </div>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2>Informasi</h2>
            </div>
            <div class="card-body">
                <div class="meta-grid" style="grid-template-columns:1fr">
                    <div class="meta-item">
                        <div class="label">Test Case</div>
                        <div class="value">
                            @if ($finding->testCase)
                                <a href="{{ route('test-cases.show', $finding->testCase) }}">{{ $finding->testCase->test_id ?: 'TC-'.$finding->testCase->id }}</a>
                                <div class="small muted">{{ $finding->testCase->module }}</div>
                            @else
                                —
                            @endif
                        </div>
                    </div>
                    <div class="meta-item">
                        <div class="label">PIC</div>
                        <div class="value">{{ $finding->assignee?->name ?? '—' }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Target Penyelesaian</div>
                        <div class="value">{{ $finding->due_date?->format('d/m/Y') ?? '—' }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Proyek</div>
                        <div class="value">{{ $finding->project?->name ?? '—' }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Ditutup Pada</div>
                        <div class="value">{{ $finding->closed_at?->format('d/m/Y H:i') ?? '—' }}</div>
                    </div>
                    @foreach ($fieldDefinitions as $field)
                        @if (! empty($finding->custom_fields[$field['key']] ?? null))
                            <div class="meta-item">
                                <div class="label">{{ $field['label'] }}</div>
                                <div class="value">{{ $finding->custom_fields[$field['key']] }}</div>
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Lampiran Bukti</h2>
                <p>{{ $finding->attachments->count() }} file. Maksimal 10 file per unggahan. Gambar 5 MB, rekaman layar 35 MB per file.</p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('findings.attachments.store', $finding) }}" enctype="multipart/form-data" class="evidence-upload">
                @csrf
                <div class="field" style="flex:1">
                    <label for="files">Tambah lampiran</label>
                    <input id="files" type="file" name="files[]" class="input @error('files') is-invalid @enderror" multiple required accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.doc,.docx,.xls,.xlsx,.txt,.zip,.log">
                    <div class="hint">Screenshot, log, PDF, Word, Excel, atau ZIP.</div>
                    @error('files')<div class="error-text">{{ $message }}</div>@enderror
                    @error('files.*')<div class="error-text">{{ $message }}</div>@enderror
                </div>
                <button type="submit" class="btn btn-primary">Unggah</button>
            </form>

            <div class="divider"></div>

            @if ($finding->attachments->isEmpty())
                <div class="small muted">Belum ada lampiran bukti untuk temuan ini.</div>
            @else
                <div class="table-wrap">
                    <table class="data">
                        <thead>
                            <tr>
                                <th>Nama File</th>
                                <th>Ukuran</th>
                                <th>Diunggah</th>
                                <th style="width:220px"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($finding->attachments as $attachment)
                                <tr>
                                    <td>
                                        <div class="cell-title">{{ $attachment->original_name }}</div>
                                        <div class="cell-sub">{{ strtoupper($attachment->extension() ?: 'FILE') }}</div>
                                    </td>
                                    <td class="cell-muted">{{ $attachment->humanSize() }}</td>
                                    <td class="cell-muted nowrap">
                                        {{ $attachment->created_at?->format('d/m/Y H:i') }}
                                        <div class="cell-sub">{{ $attachment->uploader?->name }}</div>
                                    </td>
                                    <td>
                                        <div class="actions">
                                            @if ($attachment->isImage() || $attachment->isPdf() || $attachment->isVideo())
                                                <a href="{{ route('findings.attachments.preview', [$finding, $attachment]) }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">Pratinjau</a>
                                            @endif
                                            <a href="{{ route('findings.attachments.download', [$finding, $attachment]) }}" class="btn btn-secondary btn-sm">Unduh</a>
                                            <form method="POST" action="{{ route('findings.attachments.destroy', [$finding, $attachment]) }}" data-confirm="Hapus lampiran {{ $attachment->original_name }}?">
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

    @if ($duplicates->isNotEmpty())
        <div class="card mt-3">
            <div class="card-header">
                <div>
                    <h2>Kemungkinan Duplikat</h2>
                    <p>Temuan dengan test case sama atau judul mirip. Gabungkan agar riwayat dan lampiran tetap di satu tempat.</p>
                </div>
            </div>
            <div class="card-body">
                @foreach ($duplicates as $duplicate)
                    <div class="flex-between" style="gap:10px;padding:8px 0;border-bottom:1px solid #f1f5f9">
                        <div style="flex:1">
                            <div class="cell-title">{{ $duplicate->title }}</div>
                            <div class="cell-sub">{{ $duplicate->testCase?->test_id }} · {{ $duplicate->severityLabel() }} · {{ $duplicate->statusLabel() }}</div>
                        </div>
                        <form method="POST" action="{{ route('findings.merge', [$finding, $duplicate]) }}" data-confirm="Gabungkan &quot;{{ $duplicate->title }}&quot; ke temuan ini?">
                            @csrf
                            <button type="submit" class="btn btn-secondary btn-sm">Gabungkan</button>
                        </form>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Diskusi</h2>
                <p>Gunakan @nama-pengguna atau @email untuk menyebut rekan. Mereka akan menerima email.</p>
            </div>
        </div>
        <div class="card-body">
            @forelse ($finding->comments as $comment)
                <div class="comment-item">
                    <div class="flex-between" style="gap:10px">
                        <div>
                            <strong>{{ $comment->user?->name ?? 'Pengguna dihapus' }}</strong>
                            <span class="small muted">{{ $comment->created_at?->format('d/m/Y H:i') }}</span>
                        </div>
                        @if ($comment->user_id === auth()->id() || auth()->user()->isAdmin())
                            <form method="POST" action="{{ route('findings.comments.destroy', [$finding, $comment]) }}" data-confirm="Hapus komentar ini?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-secondary btn-sm">Hapus</button>
                            </form>
                        @endif
                    </div>
                    <div class="comment-body">{{ $comment->body }}</div>
                </div>
            @empty
                <div class="small muted">Belum ada komentar. Mulai diskusi untuk temuan ini.</div>
            @endforelse

            <div class="divider"></div>

            <form method="POST" action="{{ route('findings.comments.store', $finding) }}">
                @csrf
                <div class="field">
                    <label for="comment_body">Tambah Komentar</label>
                    <textarea id="comment_body" name="body" rows="3" class="textarea" maxlength="5000" required placeholder="Tulis tanggapan, langkah reproduksi, atau @nama rekan…"></textarea>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Kirim Komentar</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Riwayat Aktivitas</h2>
                <p>Perubahan status, PIC, severity, lampiran, dan pengiriman ke tracker.</p>
            </div>
        </div>
        <div class="card-body">
            @forelse ($finding->audits as $audit)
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
                                    <span class="audit-field">{{ \App\Models\UatFindingAudit::fieldLabel((string) $field) }}</span>
                                    <span class="audit-old">{{ \Illuminate\Support\Str::limit((string) ($change['old'] ?? '—'), 90) }}</span>
                                    <span class="audit-arrow">→</span>
                                    <span class="audit-new">{{ \Illuminate\Support\Str::limit((string) ($change['new'] ?? '—'), 90) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <div class="small muted">Temuan dicatat.</div>
                    @endif
                </div>
            @empty
                <div class="small muted">Belum ada riwayat aktivitas.</div>
            @endforelse
        </div>
    </div>
@endsection

@push('styles')
    <style>
        .comment-item { padding: 10px 0; border-bottom: 1px solid #f1f5f9; }
        .comment-body { margin-top: 6px; white-space: pre-line; color: #334155; font-size: 13px; }
    </style>
@endpush
