@extends('layouts.app')

@section('title', 'Ronde UAT')
@section('subtitle', 'Kelola ronde pengujian dan pantau progresnya')

@section('content')
    <div class="page-head">
        <div>
            <h2>Ronde UAT</h2>
            <p>Group test case per ronde pengujian untuk melihat progres tiap siklus UAT.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('cycles.create') }}" class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>
                Ronde Baru
            </a>
        </div>
    </div>

    <div class="grid-2-even">
        @forelse ($cycles as $cycle)
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2>{{ $cycle->name }}</h2>
                        <p>
                            {{ $cycle->statusLabel() }}
                            @if ($cycle->start_date)
                                · {{ $cycle->start_date->format('d/m/Y') }}
                                @if ($cycle->end_date) – {{ $cycle->end_date->format('d/m/Y') }} @endif
                            @endif
                        </p>
                    </div>
                    <span class="badge {{ $cycle->status === 'aktif' ? 'badge-passed' : ($cycle->status === 'ditutup' ? 'badge-neutral' : 'badge-blocked') }}">{{ $cycle->statusLabel() }}</span>
                </div>
                <div class="card-body">
                    @if ($cycle->description)
                        <div class="prose-block mb-3">{{ $cycle->description }}</div>
                    @endif

                    @if ($cycle->build_version || $cycle->environment || $cycle->scope || $cycle->exit_criteria)
                        <div class="meta-grid" style="margin-bottom:12px">
                            @if ($cycle->build_version)
                                <div class="meta-item"><div class="label">Build / Versi</div><div class="value">{{ $cycle->build_version }}</div></div>
                            @endif
                            @if ($cycle->environment)
                                <div class="meta-item"><div class="label">Environment</div><div class="value">{{ $cycle->environment }}</div></div>
                            @endif
                            @if ($cycle->scope)
                                <div class="meta-item"><div class="label">Scope</div><div class="value small">{{ $cycle->scope }}</div></div>
                            @endif
                            @if ($cycle->exit_criteria)
                                <div class="meta-item"><div class="label">Exit Criteria</div><div class="value small">{{ $cycle->exit_criteria }}</div></div>
                            @endif
                        </div>
                    @endif

                    <div class="meta-grid">
                        <div class="meta-item">
                            <div class="label">Total Test Case</div>
                            <div class="value" style="font-size:20px;font-weight:800">{{ number_format($cycle->progress['total'], 0, ',', '.') }}</div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Progres</div>
                            <div class="value" style="font-size:20px;font-weight:800">{{ number_format($cycle->progress['percent'], 1) }}%</div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Passed</div>
                            <div class="value" style="color:var(--green)">{{ number_format($cycle->progress['passed'], 0, ',', '.') }}</div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Failed</div>
                            <div class="value" style="color:var(--red)">{{ number_format($cycle->progress['failed'], 0, ',', '.') }}</div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Blocked</div>
                            <div class="value" style="color:var(--amber)">{{ number_format($cycle->progress['blocked'], 0, ',', '.') }}</div>
                        </div>
                        <div class="meta-item">
                            <div class="label">Belum Diuji</div>
                            <div class="value">{{ number_format($cycle->progress['not_run'], 0, ',', '.') }}</div>
                        </div>
                    </div>

                    @if ($cycle->status !== 'ditutup')
                        <div class="alert {{ $cycle->gate['can_close'] ? 'alert-success' : 'alert-error' }} mt-3">
                            <div>
                                @if ($cycle->gate['can_close'])
                                    Gate ronde terpenuhi: seluruh test case lulus dan tidak ada temuan terbuka.
                                @else
                                    Gate ronde belum terpenuhi: {{ implode(', ', $cycle->gate['blockers']) }}.
                                @endif
                            </div>
                        </div>
                    @else
                        <div class="small muted mt-3">Ditutup {{ $cycle->closed_at?->format('d/m/Y H:i') ?? '—' }}@if ($cycle->gate_notes) · {{ $cycle->gate_notes }}@endif</div>
                    @endif

                    <div class="mt-3" style="padding:10px;border:1px solid var(--border,#e5e7eb);border-radius:8px">
                        @if ($cycle->signoff_decision)
                            <div class="small">
                                <strong>Keputusan Sign-off:</strong>
                                @if ($cycle->signoff_decision === 'accepted')
                                    <span class="badge badge-passed">Disetujui</span>
                                @else
                                    <span class="badge badge-failed">Ditolak</span>
                                @endif
                                @if ($cycle->signed_off_at)
                                    · {{ $cycle->signed_off_at->format('d/m/Y H:i') }}
                                @endif
                                @if ($cycle->signoff_notes)
                                    <div class="muted">Catatan: {{ $cycle->signoff_notes }}</div>
                                @endif
                            </div>
                        @endif
                        @if (! $cycle->locked)
                            @if (auth()->user()->isAdmin() || auth()->user()->isStakeholder())
                            <form method="POST" action="{{ route('cycles.signoff', $cycle) }}" class="mt-2" style="display:grid;gap:6px">
                                @csrf
                                <div class="field">
                                    <label class="small muted">Catatan keputusan (opsional)</label>
                                    <input type="text" name="notes" maxlength="2000" class="input" placeholder="Catatan untuk keputusan UAT">
                                </div>
                                <div class="flex" style="gap:6px;flex-wrap:wrap">
                                    <button type="submit" name="decision" value="accepted" class="btn btn-primary btn-sm" @disabled(! $cycle->gate['can_close'])>Setujui Hasil UAT</button>
                                    <button type="submit" name="decision" value="rejected" class="btn btn-danger btn-sm">Tolak</button>
                                </div>
                            </form>
                            @else
                                <div class="small muted mt-2">Keputusan sign-off diberikan oleh Business Owner atau admin.</div>
                            @endif
                        @elseif (auth()->user()->isAdmin())
                            <form method="POST" action="{{ route('cycles.unlock', $cycle) }}" class="mt-2" data-confirm="Buka kunci ronde ini? Snapshot sign-off tetap tersimpan.">
                                @csrf
                                <button type="submit" class="btn btn-secondary btn-sm">Buka Kunci (Admin)</button>
                            </form>
                        @endif
                    </div>

                    @if (! $cycle->locked)
                    <form method="POST" action="{{ route('cycles.assign', $cycle) }}" class="mt-3">
                        @csrf
                        <div class="field">
                            <label for="assign_cases_{{ $cycle->id }}">Tambahkan test case ke ronde ini</label>
                            <select id="assign_cases_{{ $cycle->id }}" name="ids[]" class="select" multiple size="6">
                                @foreach ($availableCases as $case)
                                    <option value="{{ $case->id }}">{{ $case->module }} · {{ $case->test_id ?? '#'.$case->no }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-secondary btn-sm" @disabled(count($availableCases) === 0)>Tambahkan</button>
                        </div>
                    </form>
                    @endif

                    <div class="form-actions">
                        <a href="{{ route('test-cases.index', ['cycle_id' => $cycle->id]) }}" class="btn btn-secondary btn-sm">Lihat Test Case</a>
                        @if (! $cycle->locked)
                        <a href="{{ route('cycles.edit', $cycle) }}" class="btn btn-secondary btn-sm">Edit</a>
                        @if ($cycle->status !== 'ditutup')
                            <form method="POST" action="{{ route('cycles.close', $cycle) }}" data-confirm="Tutup ronde {{ $cycle->name }}?">
                                @csrf
                                <input type="hidden" name="force" value="0">
                                <button type="submit" class="btn btn-primary btn-sm">Tutup Ronde</button>
                            </form>
                            @if (! $cycle->gate['can_close'] && auth()->user()->isAdmin())
                                <form method="POST" action="{{ route('cycles.close', $cycle) }}" data-confirm="Tutup paksa ronde meski gate belum terpenuhi?">
                                    @csrf
                                    <input type="hidden" name="force" value="1">
                                    <button type="submit" class="btn btn-danger btn-sm">Tutup Paksa</button>
                                </form>
                            @endif
                        @endif
                        @if (auth()->user()->isAdmin() || $cycle->status !== 'ditutup')
                        <form method="POST" action="{{ route('cycles.destroy', $cycle) }}" data-confirm="Hapus ronde ini? Test case tidak ikut terhapus;">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                        </form>
                        @endif
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="card">
                <div class="card-body">
                    <div class="empty">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/></svg>
                        <h3>Belum ada ronde UAT</h3>
                        <p>Buat ronde untuk mengelompokkan test case per siklus pengujian.</p>
                        <a href="{{ route('cycles.create') }}" class="btn btn-primary">Buat Ronde</a>
                    </div>
                </div>
            </div>
        @endforelse
    </div>
@endsection
