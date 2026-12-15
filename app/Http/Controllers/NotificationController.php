<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $filter = in_array($request->query('filter'), ['unread', 'read'], true) ? $request->query('filter') : 'all';
        $type = $request->filled('type') ? (string) $request->query('type') : null;

        $query = AppNotification::query()->where('user_id', $request->user()->id);

        if ($filter === 'unread') {
            $query->whereNull('read_at');
        } elseif ($filter === 'read') {
            $query->whereNotNull('read_at');
        }

        if ($type) {
            $query->where('type', $type);
        }

        return view('notifications.index', [
            'notifications' => $query->latest()->paginate(20)->withQueryString(),
            'filter' => $filter,
            'type' => $type,
            'types' => AppNotification::query()
                ->where('user_id', $request->user()->id)
                ->distinct()
                ->orderBy('type')
                ->pluck('type'),
        ]);
    }

    public function open(Request $request, AppNotification $notification): RedirectResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 403);

        $notification->markRead();

        return $notification->url
            ? redirect()->to($notification->url)
            : redirect()->route('notifications.index');
    }

    public function read(Request $request, AppNotification $notification): RedirectResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 403);

        $notification->markRead();

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        AppNotification::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back()->with('status', 'Semua notifikasi ditandai sudah dibaca.');
    }

    public function destroy(Request $request, AppNotification $notification): RedirectResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 403);

        $notification->delete();

        return back()->with('status', 'Notifikasi dihapus.');
    }

    public function destroyRead(Request $request): RedirectResponse
    {
        $deleted = AppNotification::query()
            ->where('user_id', $request->user()->id)
            ->whereNotNull('read_at')
            ->delete();

        return back()->with('status', $deleted.' notifikasi yang sudah dibaca dihapus.');
    }
}
