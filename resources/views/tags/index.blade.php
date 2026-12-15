@extends('layouts.app')

@section('title', 'Kelola Tag')
@section('subtitle', 'Ganti nama, gabung, atau hapus tag test case')

@section('content')
    <div class="page-head">
        <div>
            <h2>Kelola Tag</h2>
            <p>{{ $tags->count() }} tag. Tag dipakai untuk mengelompokkan test case dan temuan, misalnya <span class="mono">regression</span>.</p>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">
            <h2>Tambah Tag</h2>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('tags.store') }}" class="flex" style="gap:8px;flex-wrap:wrap;align-items:flex-end">
                @csrf
                <div class="field" style="margin:0">
                    <label for="new_tag_name">Nama Tag</label>
                    <input id="new_tag_name" type="text" name="name" class="input @error('name') is-invalid @enderror" maxlength="50" required placeholder="regression">
                    @error('name')<div class="error-text">{{ $message }}</div>@enderror
                </div>
                <div class="field" style="margin:0">
                    <label for="new_tag_color">Warna</label>
                    <input id="new_tag_color" type="color" name="color" value="#64748b" style="width:56px;height:36px;padding:0;border:1px solid var(--border);border-radius:6px;background:#fff">
                </div>
                <button type="submit" class="btn btn-primary">Tambah Tag</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            @if ($tags->isEmpty())
                <div class="small muted">Belum ada tag. Buat tag baru di atas.</div>
            @else
                <div class="table-wrap">
                    <table class="data">
                        <thead>
                            <tr>
                                <th scope="col">Nama Tag</th>
                                <th scope="col">Test Case</th>
                                <th scope="col">Temuan</th>
                                <th scope="col">Warna</th>
                                <th scope="col" style="width:460px">Aksi</th>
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
                                    <td class="cell-muted">{{ $tag->findings_count }}</td>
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
                                            <form method="POST" action="{{ route('tags.destroy', $tag) }}" data-confirm="Hapus tag {{ $tag->name }}? Tag akan dilepas dari semua test case dan temuan.">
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
