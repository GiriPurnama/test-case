<?php

namespace App\Http\Controllers;

use App\Models\ChangeLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditTrailController extends Controller
{
    /**
     * Jejak audit universal: seluruh mutasi model yang tercatat oleh observer.
     */
    public function index(Request $request): View
    {
        $type = $request->filled('type') ? (string) $request->query('type') : null;
        $action = $request->filled('action') ? (string) $request->query('action') : null;
        $userId = $request->filled('user_id') ? (int) $request->query('user_id') : null;

        $logs = ChangeLog::query()
            ->with('user')
            ->when($type, fn ($query, $value) => $query->where('auditable_type', $value))
            ->when($action, fn ($query, $value) => $query->where('action', $value))
            ->when($userId, fn ($query, $value) => $query->where('user_id', $value))
            ->latest()
            ->paginate(50)
            ->withQueryString();

        return view('audit-trail.index', [
            'logs' => $logs,
            'types' => ChangeLog::query()
                ->select('auditable_type')
                ->distinct()
                ->orderBy('auditable_type')
                ->pluck('auditable_type')
                ->all(),
            'actions' => ChangeLog::ACTIONS,
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(),
            'type' => $type,
            'action' => $action,
            'userId' => $userId,
        ]);
    }
}
