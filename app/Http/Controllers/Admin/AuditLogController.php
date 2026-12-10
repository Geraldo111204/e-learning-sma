<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $action = (string) $request->query('action', '');
        $action = array_key_exists($action, AuditLog::ACTIONS) ? $action : null;
        $q = trim((string) $request->query('q', ''));
        $from = $this->date($request->query('from'));
        $to = $this->date($request->query('to'));

        $logs = AuditLog::with('user:id,name,role')
            ->when($action, fn ($w) => $w->where('action', $action))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                ->where('description', 'like', '%' . $q . '%')
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%' . $q . '%'))))
            ->when($from, fn ($w) => $w->whereDate('created_at', '>=', $from))
            ->when($to, fn ($w) => $w->whereDate('created_at', '<=', $to))
            ->latest()
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.audit.index', [
            'logs' => $logs,
            'actions' => AuditLog::ACTIONS,
            'filters' => ['action' => $action, 'q' => $q, 'from' => $from, 'to' => $to],
        ]);
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
