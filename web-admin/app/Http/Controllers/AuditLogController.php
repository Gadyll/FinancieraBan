<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'q'            => ['nullable', 'string', 'max:120'],
            'module'       => ['nullable', 'string', 'max:60'],
            'audit_action' => ['nullable', 'string', 'max:30'],
            'action'       => ['nullable', 'string', 'max:30'],
            'username'     => ['nullable', 'string', 'max:80'],
            'from'         => ['nullable', 'date_format:Y-m-d'],
            'to'           => ['nullable', 'date_format:Y-m-d'],
        ]);

        $selectedAction = !empty($validated['audit_action'])
            ? $validated['audit_action']
            : ($validated['action'] ?? null);

        $query = AuditLog::query()->orderByDesc('created_at')->orderByDesc('id');

        if (!empty($validated['module'])) {
            $query->where('module', $validated['module']);
        }
        if (!empty($selectedAction)) {
            $query->where('action', $selectedAction);
        }
        if (!empty($validated['username'])) {
            $escaped = addcslashes(trim($validated['username']), '%_\\');
            $query->where('username', 'like', "%{$escaped}%");
        }
        if (!empty($validated['q'])) {
            $escapedQ = addcslashes(trim($validated['q']), '%_\\');
            $query->where(function ($sub) use ($escapedQ) {
                $sub->where('description', 'like', "%{$escapedQ}%")
                    ->orWhere('username', 'like', "%{$escapedQ}%")
                    ->orWhere('subject_id', 'like', "%{$escapedQ}%");
            });
        }
        if (!empty($validated['from'])) {
            $query->whereDate('created_at', '>=', $validated['from']);
        }
        if (!empty($validated['to'])) {
            $query->whereDate('created_at', '<=', $validated['to']);
        }

        $logs = $query->paginate(30)
            ->withPath(route('audit.index', [], false))
            ->withQueryString();

        $filters = \Illuminate\Support\Facades\Cache::remember('audit_filter_options_v2', 20, fn () => [
            'modules' => AuditLog::select('module')->distinct()->orderBy('module')->pluck('module'),
            'actions' => AuditLog::select('action')->distinct()->orderBy('action')->pluck('action'),
            'users'   => AuditLog::select('username')->whereNotNull('username')->distinct()->orderBy('username')->pluck('username'),
        ]);

        return view('auth.audit.index', [
            'logs'    => $logs,
            'modules' => $filters['modules'],
            'actions' => $filters['actions'],
            'users'   => $filters['users'],
        ]);
    }
}
