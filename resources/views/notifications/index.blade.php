@extends('layouts.app')

@section('title', 'Notifikasi')
@section('subtitle', 'Aktivitas yang membutuhkan perhatian Anda')

@section('content')
    <div class="page-head">
        <div>
            <h2>Notifikasi</h2>
            <p>Notifikasi in-app untuk sebutan, perubahan status, approval, dan link publik.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('profile.notifications') }}" class="btn btn-secondary">Preferensi</a>
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <button type="submit" class="btn btn-primary">Tandai Semua Dibaca</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            @forelse ($notifications as $notification)
                <div class="flex-between" style="gap:12px;padding:12px 0;border-bottom:1px solid #f1f5f9;{{ $notification->isRead() ? 'opacity:.6' : '' }}">
                    <div style="flex:1">
                        <div class="cell-title">
                            @if ($notification->isRead())
                                {{ $notification->title }}
                            @else
                                <a href="{{ route('notifications.open', $notification) }}">{{ $notification->title }}</a>
                            @endif
                        </div>
                        @if ($notification->body)
                            <div class="cell-sub">{{ \Illuminate\Support\Str::limit($notification->body, 140) }}</div>
                        @endif
                        <div class="cell-sub">{{ $notification->created_at?->format('d/m/Y H:i') }} · {{ ucfirst(str_replace('_', ' ', $notification->type)) }}</div>
                    </div>
                    @if (! $notification->isRead())
                        <form method="POST" action="{{ route('notifications.read', $notification) }}">
                            @csrf
                            <button type="submit" class="btn btn-secondary btn-sm">Tandai Dibaca</button>
                        </form>
                    @endif
                </div>
            @empty
                <div class="empty">
                    <h3>Belum ada notifikasi</h3>
                    <p>Notifikasi akan muncul saat Anda disebut, status temuan berubah, atau panduan disetujui.</p>
                </div>
            @endforelse
        </div>

        {{ $notifications->links('partials.pagination') }}
    </div>
@endsection
