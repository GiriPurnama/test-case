@extends('layouts.app')

@section('title', 'Kelola Tag')
@section('subtitle', 'Ganti nama, gabung, atau hapus tag test case')

@section('content')
    <div class="page-head">
        <div>
            <h2>Kelola Tag</h2>
            <p>{{ $tags->count() }} tag. Tag dipakai untuk mengelompokkan test case, misalnya <span class="mono">regression</span>.</p>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            @if ($tags->isEmpty())
                <div class="small muted">Belum ada tag. Tambahkan tag dari halaman detail test case.</div>
            @else
                <div class="table-wrap">
                    <table class="data">
                        <thead>
                            <tr>
                                <th>Nama Tag</th>
                                <th>Jumlah Test Case</th>
                                <th>Warna</th>
                                <th style="width:460px">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tags as $tag)
                                <tr>
                                    <td>
                                        <form method="POST" action="{{ route('tags.update', $tag) }}" class="flex" style="gap:6px">
                                            @csrf
                                            @method('PUT')
                                            <input type="text" name="name" class="input" value="{{ $tag->name }}" maxlength="50" style="max-width:180px" required>
                                            <input type="color" name="color" value="{{ $tag->color ?: '#64748b' }}" title="Warna tag" style="width:40px;height:36px;padding:0;border:1px solid var(--border);border-radius:6px;background:#fff">
                                            <button type="submit" class="btn btn-secondary btn-sm">Simpan</button>
                                        </form>
                                    </td>
                                    <td class="cell-muted">{{ $tag->test_cases_count }}</td>
                                    <td class="cell-muted">
                                        <span class="badge badge-neutral" style="border-left:4px solid {{ $tag->color ?: '#64748b' }}">{{ $tag->name }}</span>
                                    </td>
                                    <td>
                                        <div class="actions">
                                            <form method="POST" action="{{ route('tags.merge', $tag) }}" class="flex" style="gap:6px">
                                                @csrf
                                                <select name="target_id" class="input" style="max-width:170px" required>
                                                    <option value="">Gabung ke…</option>
                                                    @foreach ($tags as $candidate)
                                                        @if ($candidate->id !== $tag->id)
                                                            <option value="{{ $candidate->id }}">{{ $candidate->name }}</option>
                                                        @endif
                                                    @endforeach
                                                </select>
                                                <button type="submit" class="btn btn-secondary btn-sm">Gabung</button>
                                            </form>
                                            <form method="POST" action="{{ route('tags.destroy', $tag) }}" data-confirm="Hapus tag {{ $tag->name }}? Tag akan dilepas dari semua test case.">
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
@endsection
