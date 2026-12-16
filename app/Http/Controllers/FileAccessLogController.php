<?php

namespace App\Http\Controllers;

use App\Models\FileAccessLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FileAccessLogController extends Controller
{
    public function index(Request $request): View
    {
        $action = (string) $request->query('action', '');
        $q = trim((string) $request->query('q', ''));

        $logs = FileAccessLog::query()
            ->with(['user', 'fileable'])
            ->when($action !== '', fn ($query) => $query->where('action', $action))
            ->when($q !== '', function ($query) use ($q) {
                $term = '%'.$q.'%';
                $query->where(function ($inner) use ($term) {
                    $inner->where('file_name', 'ilike', $term)
                        ->orWhereHas('user', fn ($user) => $user->where('name', 'ilike', $term)->orWhere('email', 'ilike', $term));
                });
            })
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('settings.file-access', [
            'logs' => $logs,
            'action' => $action,
            'q' => $q,
            'actions' => FileAccessLog::ACTIONS,
        ]);
    }
}
