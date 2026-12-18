@extends('layouts.app')

@section('title', 'Kesiapan Rilis')
@section('subtitle', 'Skor kesiapan rilis dari hasil uji, cakupan, temuan, dan rencana uji')

@section('content')
    <div class="page-head">
        <div>
            <h2>Kesiapan — {{ $release->name }}</h2>
            <p>Proyek: {{ $release->project?->name ?? '—' }} · Status rilis: {{ $release->statusLabel() }}</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('releases.index', ['project_id' => $release->test_project_id]) }}" class="btn btn-secondary">Kembali ke Rilis</a>
            <a href="{{ route('releases.test-plan.show', $release) }}" class="btn btn-secondary">Rencana Uji</a>
            <a href="{{ route('releases.compare', ['project_id' => $release->test_project_id]) }}" class="btn btn-secondary">Bandingkan Rilis</a>
        </div>
    </div>

    @php
        $score = $evaluation['score'];
        $level = $evaluation['level'];
        $badge = $level === 'Siap' ? 'badge-passed' : ($level === 'Hati-hati' ? 'badge-type' : 'badge-failed');
    @endphp

    <div class="grid-2">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Skor Kesiapan</h2>
                    <p>Skala 0–100. Skor ≥ 85 berarti Siap.</p>
                </div>
                <span class="badge {{ $badge }}">{{ $level }}</span>
            </div>
            <div class="card-body" style="text-align:center">
                <div style="font-size:52px;font-weight:800;line-height:1.1">{{ number_format($score, 1) }}</div>
                <div class="small muted">dari 100</div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Saran Tindakan</h2>
                    <p>Langkah prioritas sebelum rilis.</p>
                </div>
            </div>
            <div class="card-body">
                <ul style="margin:0;padding-left:18px;line-height:1.7">
                    @foreach ($evaluation['suggestions'] as $suggestion)
                        <li>{{ $suggestion }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Rincian Komponen</h2>
                <p>Bobot penilaian kesiapan rilis.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col">Komponen</th>
                        <th scope="col">Skor</th>
                        <th scope="col">Maksimal</th>
                        <th scope="col">Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($evaluation['components'] as $component)
                        <tr>
                            <td><strong>{{ $component['label'] }}</strong></td>
                            <td>{{ number_format($component['earned'], 1) }}</td>
                            <td>{{ $component['max'] }}</td>
                            <td class="cell-muted">{{ $component['detail'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Tren Kesiapan Antar-Rilis</h2>
                <p>Perbandingan skor kesiapan seluruh rilis di proyek ini.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col">Rilis</th>
                        <th scope="col">Versi</th>
                        <th scope="col">Status</th>
                        <th scope="col">Skor</th>
                        <th scope="col">Level</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($trend as $row)
                        <tr @if ($row['current']) style="background:rgba(37,99,235,.06)" @endif>
                            <td>
                                <a href="{{ route('releases.readiness.show', $row['release']) }}">{{ $row['release']->name }}</a>
                                @if ($row['current'])<span class="badge badge-type">Ini</span>@endif
                            </td>
                            <td class="cell-muted">{{ $row['release']->version ?: '—' }}</td>
                            <td><span class="badge badge-neutral">{{ $row['release']->statusLabel() }}</span></td>
                            <td><strong>{{ number_format($row['score'], 1) }}</strong></td>
                            <td>{{ $row['level'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="cell-muted">Belum ada rilis.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
