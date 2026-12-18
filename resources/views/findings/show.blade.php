@extends('layouts.app')

@section('title', 'Detail Temuan')
@section('subtitle', $finding->title)

@section('content')
    <div class="page-head">
        <div>
            <div class="flex" style="gap:10px;flex-wrap:wrap">
                <h2>{{ $finding->title }}</h2>
                <span class="badge {{ $finding->priority === 'blocker' ? 'badge-failed' : ($finding->priority === 'high' ? 'badge-blocked' : 'badge-neutral') }}">{{ $finding->priorityLabel() }}</span>
                <span class="badge {{ $finding->severity === 'kritis' ? 'badge-failed' : ($finding->severity === 'tinggi' ? 'badge-blocked' : 'badge-neutral') }}">{{ $finding->severityLabel() }}</span>
                <span class="badge {{ $finding->status === 'ditutup' || $finding->status === 'selesai' ? 'badge-passed' : ($finding->status === 'siap_uji' ? 'badge-type' : 'badge-neutral') }}">{{ $finding->statusLabel() }}</span>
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
            @if (! auth()->user()->isDeveloper())
            @can('update', $finding)
            <form method="POST" action="{{ route('findings.auto-assign', $finding) }}" data-confirm="Tugaskan temuan ini secara otomatis ke developer dengan beban paling ringan?">
                @csrf
                <button type="submit" class="btn btn-secondary">Tugaskan Otomatis</button>
            </form>
            @endcan
            @endif
            @can('update', $finding)
            <a href="{{ route('findings.edit', $finding) }}" class="btn btn-primary">Edit</a>
            @endcan
            @can('delete', $finding)
            <form method="POST" action="{{ route('findings.destroy', $finding) }}" data-confirm="Hapus temuan ini?">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger">Hapus</button>
            </form>
            @endcan
        </div>
    </div>

    @if (! empty($allowedStatuses))
    @if ($finding->isRejected() || $finding->rejection_reason)
        <div class="alert alert-error mt-3">
            <div>
                <strong>Perbaikan ditolak.</strong>
                {{ $finding->rejection_reason ?: 'Temuan dikembalikan ke developer untuk diperbaiki.' }}
                @if ($finding->rejected_at)
                    <div class="small muted">{{ $finding->rejected_at->format('d/m/Y H:i') }}</div>
                @endif
            </div>
        </div>
    @endif

    @if (! auth()->user()->isDeveloper())
        <div class="card mt-3">
            <div class="card-header">
                <div>
                    <h2>Triase Temuan</h2>
                    <p>Severity (dampak) dan prioritas (urgensi) ditetapkan saat triage meeting.</p>
                </div>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('findings.triage', $finding) }}" class="filter-grid">
                    @csrf
                    <div class="field col-4">
                        <label for="triage_severity">Severity</label>
                        <select id="triage_severity" name="severity" class="select" required>
                            @foreach (\App\Models\UatFinding::SEVERITIES as $value => $label)
                                <option value="{{ $value }}" @selected($finding->severity === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-4">
                        <label for="triage_priority">Prioritas</label>
                        <select id="triage_priority" name="priority" class="select" required>
                            @foreach (\App\Models\UatFinding::PRIORITIES as $value => $label)
                                <option value="{{ $value }}" @selected($finding->priority === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field col-4">
                        <label>&nbsp;</label>
                        <button type="submit" class="btn btn-secondary">Simpan Triase</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if (! auth()->user()->isDeveloper())
        <div class="card mt-3">
            <div class="card-header">
                <div>
                    <h2>Tag &amp; Pengamat</h2>
                    <p>Kelompokkan temuan dengan tag dan tambahkan pengamat untuk menerima notifikasi.</p>
                </div>
            </div>
            <div class="card-body">
                <div class="grid-2">
                    <form method="POST" action="{{ route('findings.tags.sync', $finding) }}">
                        @csrf
                        <div class="field">
                            <label for="finding_tag_ids">Tag</label>
                            <select id="finding_tag_ids" name="tag_ids[]" multiple size="5" class="select">
                                @foreach ($allTags as $tag)
                                    <option value="{{ $tag->id }}" @selected($finding->tags->contains($tag->id))>{{ $tag->name }}</option>
                                @endforeach
                            </select>
                            <div class="hint">Tahan Ctrl/Cmd untuk memilih beberapa tag.</div>
                        </div>
                        <button type="submit" class="btn btn-secondary btn-sm">Simpan Tag</button>
                    </form>

                    <form method="POST" action="{{ route('findings.watchers.sync', $finding) }}">
                        @csrf
                        <div class="field">
                            <label for="finding_watcher_ids">Pengamat (CC)</label>
                            <select id="finding_watcher_ids" name="watcher_ids[]" multiple size="5" class="select">
                                @foreach ($allUsers as $user)
                                    <option value="{{ $user->id }}" @selected($finding->watchers->contains($user->id))>{{ $user->name }}</option>
                                @endforeach
                            </select>
                            <div class="hint">Penerima notifikasi tambahan saat status berubah.</div>
                        </div>
                        <button type="submit" class="btn btn-secondary btn-sm">Simpan Pengamat</button>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Alur Pengerjaan</h2>
                    @if (auth()->user()->isDeveloper())
                        <p>Tandaikan temuan sebagai "Siap Diuji" setelah perbaikan selesai. Tester atau admin akan melakukan pengecekan ulang.</p>
                    @else
                        <p>Verifikasi ulang temuan yang berstatus "Siap Diuji", lalu tutup atau kembalikan ke developer.</p>
                    @endif
                </div>
            </div>
            <div class="card-body">
                @error('status')<div class="error-text" style="margin-bottom:8px">{{ $message }}</div>@enderror

                <div class="flex" style="gap:8px;flex-wrap:wrap">
                    @foreach ($allowedStatuses as $status)
                        <form method="POST" action="{{ route('findings.status', $finding) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ $status }}">
                            <button type="submit" class="btn {{ $status === 'siap_uji' ? 'btn-primary' : 'btn-secondary' }}">
                                {{ \App\Models\UatFinding::STATUSES[$status] }}
                            </button>
                        </form>
                    @endforeach
                </div>

                @if ($finding->isReadyForTest())
                    <div class="alert alert-success mt-3" style="margin-bottom:0">
                        <div>Menunggu pengecekan ulang tester/admin sejak {{ $finding->ready_at?->format('d/m/Y H:i') }}.</div>
                    </div>
                @endif
            </div>
        </div>
    @endif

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
    @if ($finding->testCase && ! auth()->user()->isDeveloper())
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
                        <div class="label">Prioritas</div>
                        <div class="value">
                            <span class="badge {{ $finding->priority === 'blocker' ? 'badge-failed' : ($finding->priority === 'high' ? 'badge-blocked' : 'badge-neutral') }}">{{ $finding->priorityLabel() }}</span>
                        </div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Estimasi Waktu Pengerjaan</div>
                        <div class="value">{{ $finding->estimated_mandays ? number_format($finding->estimated_mandays, 1, ',', '.').' man days' : '—' }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Mandays Aktual</div>
                        <div class="value">{{ $finding->actual_mandays ? number_format($finding->actual_mandays, 1, ',', '.').' man days' : '—' }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Batas Timeline (Target)</div>
                        <div class="value">
                            {{ $finding->due_date?->format('d/m/Y') ?? '—' }}
                            @if ($finding->isOpen() && $finding->remainingDays() !== null)
                                <div class="small muted">
                                    {{ $finding->remainingDays() >= 0 ? 'Sisa '.$finding->remainingDays().' hari' : 'Terlambat '.-$finding->remainingDays().' hari' }}
                                </div>
                            @endif
                            @if ($finding->sla_days)
                                <div class="small muted">SLA disepakati: {{ $finding->sla_days }} hari</div>
                            @endif
                        </div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Build / Environment</div>
                        <div class="value">
                            {{ $finding->build_version ?: '—' }}
                            <div class="small muted">{{ $finding->environment ?: '—' }}</div>
                        </div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Kode Penyelesaian</div>
                        <div class="value">{{ $finding->resolutionLabel() }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Jumlah Reopen</div>
                        <div class="value">{{ (int) $finding->reopen_count }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Triase</div>
                        <div class="value">
                            @if ($finding->isTriaged())
                                {{ $finding->triagedBy?->name ?? '—' }}
                                <div class="small muted">{{ $finding->triaged_at?->format('d/m/Y H:i') }}</div>
                            @else
                                <span class="muted">Belum ditriase</span>
                            @endif
                        </div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Jadwal Retest</div>
                        <div class="value">
                            {{ $finding->retest_date?->format('d/m/Y') ?? '—' }}
                            @if ($finding->retest_scheduled_at)
                                <div class="small muted">Dijadwalkan {{ $finding->retest_scheduled_at->format('d/m/Y H:i') }}</div>
                            @endif
                        </div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Ronde UAT</div>
                        <div class="value">{{ $finding->cycle?->name ?? '—' }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Requirement</div>
                        <div class="value">{{ $finding->requirement ? $finding->requirement->code.' · '.$finding->requirement->title : '—' }}</div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Tag</div>
                        <div class="value">
                            @forelse ($finding->tags as $tag)
                                <span class="badge badge-neutral">{{ $tag->name }}</span>
                            @empty
                                —
                            @endforelse
                        </div>
                    </div>
                    <div class="meta-item">
                        <div class="label">Pengamat (CC)</div>
                        <div class="value">
                            @forelse ($finding->watchers as $watcher)
                                <span class="badge badge-neutral">{{ $watcher->name }}</span>
                            @empty
                                —
                            @endforelse
                        </div>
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

    @if ($finding->testCase)
        <div class="card mt-3">
            <div class="card-header">
                <div>
                    <h2>Uji Ulang</h2>
                    <p>Catat hasil uji ulang pada test case {{ $finding->testCase->test_id ?: '#'.$finding->testCase->id }}. Hasil Passed menutup temuan ini otomatis.</p>
                </div>
            </div>
            <div class="card-body">
                @error('retest')<div class="error-text" style="margin-bottom:8px">{{ $message }}</div>@enderror

                @if ($finding->retests->isNotEmpty())
                    <div class="mb-3">
                        <div class="small" style="font-weight:700;margin-bottom:6px">Riwayat Uji Ulang</div>
                        <div class="table-wrap">
                            <table class="data">
                                <thead>
                                    <tr>
                                        <th scope="col">Tanggal</th>
                                        <th scope="col">Hasil</th>
                                        <th scope="col">Tester</th>
                                        <th scope="col">Build</th>
                                        <th scope="col">Catatan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($finding->retests as $retest)
                                        <tr>
                                            <td class="nowrap">{{ $retest->test_date?->format('d/m/Y') ?? $retest->created_at->format('d/m/Y') }}</td>
                                            <td><span class="badge {{ $retest->result === \App\Models\TestCase::RESULT_PASSED ? 'badge-passed' : ($retest->result === \App\Models\TestCase::RESULT_FAILED ? 'badge-failed' : 'badge-blocked') }}">{{ $retest->result }}</span></td>
                                            <td class="cell-muted">{{ $retest->tester?->name ?? '—' }}</td>
                                            <td class="cell-muted">{{ $retest->retest_build ?: '—' }}</td>
                                            <td class="small">{{ $retest->notes ?: '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                <form method="POST" action="{{ route('findings.retest', $finding) }}" class="evidence-upload" enctype="multipart/form-data">
                    @csrf

                    <div class="field">
                        <label for="retest_result">Hasil</label>
                        <select id="retest_result" name="result" class="input" required>
                            @foreach (\App\Models\TestCase::RESULTS as $result)
                                <option value="{{ $result }}">{{ $result }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="field">
                        <label for="retest_date">Tanggal Uji</label>
                        <input id="retest_date" type="date" name="test_date" class="input" value="{{ now()->toDateString() }}">
                    </div>

                    <div class="field" style="flex:1">
                        <label for="retest_notes">Catatan</label>
                        <input id="retest_notes" type="text" name="notes" class="input" maxlength="2000" placeholder="Catatan hasil uji ulang (opsional)">
                    </div>

                    <div class="field">
                        <label for="retest_build">Build</label>
                        <input id="retest_build" type="text" name="retest_build" class="input" maxlength="100" value="{{ $finding->retest_build }}" placeholder="Versi build (opsional)">
                    </div>

                    <div class="field">
                        <label for="retest_attachments">Bukti (opsional)</label>
                        <input id="retest_attachments" type="file" name="attachments[]" class="input" multiple>
                    </div>

                    <button type="submit" class="btn btn-primary">Catat Uji Ulang</button>
                </form>
            </div>
        </div>
    @endif

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Lampiran Bukti</h2>
                <p>{{ $finding->attachments->count() }} file. Maksimal 10 file per unggahan. Gambar 5 MB, rekaman layar 35 MB per file.</p>
            </div>
            <div class="flex" style="gap:8px;flex-wrap:wrap">
                <button type="button" class="btn btn-primary btn-sm" id="captureScreenshotBtn">Screenshot Layar</button>
                <button type="button" class="btn btn-secondary btn-sm" id="captureRecordBtn">
                    <span id="captureRecordLabel">Rekam Layar</span>
                </button>
                <button type="button" class="btn btn-secondary btn-sm" id="capturePasteBtn">Tempel (Ctrl+V)</button>
            </div>
        </div>
        <div class="card-body">
            <p class="small muted" id="captureStatus" role="status" aria-live="polite"></p>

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
                                <th scope="col">Nama File</th>
                                <th scope="col">Ukuran</th>
                                <th scope="col">Diunggah</th>
                                <th scope="col" style="width:220px"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($finding->attachments as $attachment)
                                <tr>
                                    <td>
                                        <div class="cell-title">
                                            {{ $attachment->original_name }}
                                            @if (\Illuminate\Support\Str::contains($attachment->original_name, '-edited'))
                                                <span class="badge badge-neutral" title="Gambar hasil suntingan">Hasil edit</span>
                                            @endif
                                        </div>
                                        <div class="cell-sub">{{ strtoupper($attachment->extension() ?: 'FILE') }}</div>
                                    </td>
                                    <td class="cell-muted">{{ $attachment->humanSize() }}</td>
                                    <td class="cell-muted nowrap">
                                        {{ $attachment->created_at?->format('d/m/Y H:i') }}
                                        <div class="cell-sub">{{ $attachment->uploader?->name }}</div>
                                    </td>
                                    <td>
                                        <div class="actions">
                                            @if ($attachment->isImage())
                                                <button type="button" class="btn btn-secondary btn-sm"
                                                    data-edit-capture
                                                    data-capture-url="{{ route('findings.attachments.preview', [$finding, $attachment]) }}"
                                                    data-capture-update="{{ route('findings.attachments.update', [$finding, $attachment]) }}"
                                                    data-capture-name="{{ \Illuminate\Support\Str::slug(pathinfo($attachment->original_name, PATHINFO_FILENAME)) }}-edited">Edit</button>
                                            @endif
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
                nameBase: @json(\Illuminate\Support\Str::slug($finding->title ?: 'finding-'.$finding->id, '-')),
                uploadUrl: @json(route('findings.attachments.store', $finding)),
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

@push('styles')
    <style>
        .comment-item { padding: 10px 0; border-bottom: 1px solid #f1f5f9; }
        .comment-body { margin-top: 6px; white-space: pre-line; color: #334155; font-size: 13px; }
    </style>
@endpush
