<?php

namespace App\Http\Controllers;

use App\Models\LoginHistory;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LoginHistoryController extends Controller
{
    public function index(Request $request): View
    {
        $logs = LoginHistory::query()
            ->with('user')
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.strtolower(trim((string) $request->query('q'))).'%';
                $query->where(fn ($inner) => $inner
                    ->whereRaw('LOWER(email) LIKE ?', [$term])
                    ->orWhere('ip_address', 'like', $term));
            })
            ->when($request->filled('status'), function ($query) use ($request) {
                $query->where('successful', $request->query('status') === 'success');
            })
            ->orderByDesc('created_at')
            ->paginate(30)
            ->withQueryString();

        return view('users.login-history', [
            'logs' => $logs,
            'q' => $request->query('q'),
            'status' => $request->query('status'),
        ]);
    }
}
