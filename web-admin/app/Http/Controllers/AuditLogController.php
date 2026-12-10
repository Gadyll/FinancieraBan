<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'module'   => ['nullable', 'string', 'max:60'],
            'action'   => ['nullable', 'string', 'max:30'],
            'username' => ['nullable', 'string', 'max:80'],
            'from'     => ['nullable', 'date_format:Y-m-d'],
            'to'       => ['nullable', 'date_format:Y-m-d'],
        ]);

        $query = AuditLog::query()->orderByDesc('created_at');

        if (!empty($validated['module'])) {
            $query->where('module', $validated['module']);
        }
        if (!empty($validated['action'])) {
            $query->where('action', $validated['action']);
        }
        if (!empty($validated['username'])) {
            $escaped = addcslashes(trim($validated['username']), '%_\\');
            $query->where('username', 'like', "%{$escaped}%");
        }
        if (!empty($validated['from'])) {
            $query->whereDate('created_at', '>=', $validated['from']);
        }
        if (!empty($validated['to'])) {
            $query->whereDate('created_at', '<=', $validated['to']);
        }

        $logs = $query->paginate(50)->withQueryString();

        $filters = \Illuminate\Support\Facades\Cache::remember('audit_filter_options', 60, fn () => [
            'modules' => AuditLog::select('module')->distinct()->orderBy('module')->pluck('module'),
            'actions' => AuditLog::select('action')->distinct()->orderBy('action')->pluck('action'),
        ]);

        return view('auth.audit.index', [
            'logs'    => $logs,
            'modules' => $filters['modules'],
            'actions' => $filters['actions'],
        ]);
    }
}
