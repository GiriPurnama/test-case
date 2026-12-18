@extends('layouts.app')

@section('title', 'Review Test Case')
@section('subtitle', 'Antrian test case yang menunggu review dan yang perlu revisi')

@section('content')
    <div class="page-head">
        <div>
            <h2>Review Test Case</h2>
            <p>Setujui atau minta revisi test case. Hanya test case Approved yang dapat dipakai di ronde UAT dan release gate.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('test-cases.index') }}" class="btn btn-secondary">Daftar Test Case</a>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-error mt-3"><div>{{ $errors->first() }}</div></div>
    @endif

    <div class="card">
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col">Test Case</th>
                        <th scope="col">Proyek</th>
                        <th scope="col">Diajukan</th>
                        <th scope="col">Status</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($cases as $case)
                        @php
                            $canReviewCase = auth()->user()->isAdmin() || ($case->test_project_id && in_array(auth()->user()->projectRole($case->test_project_id), ['approver', 'admin'], true));
                            $isPending = $case->approval_status === \App\Models\TestCase::APPROVAL_REVIEW;
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('test-cases.show', $case) }}" class="cell-title">{{ $case->test_id ?: '#'.$case->id }}</a>
                                <div class="cell-sub">{{ $case->module ?: '—' }} · {{ $case->function_name ?: $case->script_test }}</div>
                            </td>
                            <td class="cell-muted">{{ $case->project?->name ?? '—' }}</td>
                            <td class="cell-muted">
                                {{ $case->submitter?->name ?? '—' }}
                                <div class="cell-sub">{{ $case->submitted_at?->format('d/m/Y H:i') ?? '—' }}</div>
                            </td>
                            <td>
                                <span class="badge {{ $case->approvalBadgeClass() }}">{{ $case->approvalLabel() }}</span>
                                @if ($case->review_notes)
                                    <div class="cell-sub">{{ \Illuminate\Support\Str::limit($case->review_notes, 60) }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="actions">
                                    <a href="{{ route('test-cases.show', $case) }}" class="btn btn-secondary btn-sm">Lihat</a>
                                    @if ($isPending && $canReviewCase)
                                        <form method="POST" action="{{ route('test-cases.approval.approve', $case) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-primary btn-sm">Setujui</button>
                                        </form>
                                        <form method="POST" action="{{ route('test-cases.approval.reject', $case) }}" class="flex" style="gap:4px">
                                            @csrf
                                            <input type="text" name="review_notes" class="input" placeholder="Catatan revisi" required maxlength="2000" style="max-width:160px">
                                            <button type="submit" class="btn btn-danger btn-sm">Revisi</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <div class="empty">
                                    <h3>Tidak ada test case yang menunggu review</h3>
                                    <p>Test case baru yang diajukan akan muncul di daftar ini.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($cases->hasPages())
            <div class="card-body">{{ $cases->links() }}</div>
        @endif
    </div>
@endsection
