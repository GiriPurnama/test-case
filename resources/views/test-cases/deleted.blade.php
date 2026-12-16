@extends('layouts.app')

@section('title', 'Test Case Terhapus')
@section('subtitle', 'Kembalikan test case yang terhapus')

@section('content')
    <div class="page-head">
        <div>
            <h2>Test Case Terhapus</h2>
            <p>Test case yang dihapus dapat dikembalikan selama belum dibersihkan permanen.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('test-cases.index') }}" class="btn btn-secondary">Kembali ke Daftar</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div style="overflow-x:auto"><table class="data">
                <thead><tr><th>Test ID</th><th>Modul</th><th>Dihapus</th><th>Aksi</th></tr></thead>
                <tbody>
                    @forelse ($cases as $case)
                        <tr>
                            <td class="mono small">{{ $case->test_id ?: '#'.$case->id }}</td>
                            <td class="small">{{ $case->module }}<div class="muted">{{ $case->function_name }}</div></td>
                            <td class="small">{{ $case->deleted_at?->format('d/m/Y H:i') }}</td>
                            <td>
                                <form method="POST" action="{{ route('test-cases.restore', $case->id) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-primary btn-sm">Kembalikan</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="small muted">Tidak ada test case terhapus.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
            <div class="mt-3">{{ $cases->links() }}</div>
        </div>
    </div>
@endsection
