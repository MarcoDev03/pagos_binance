<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SystemLogController extends Controller
{
    public function index(Request $request): View
    {
        $query = SystemLog::query()->with('user');

        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%");
            });
        }

        if ($module = $request->input('module')) {
            $query->where('module', $module);
        }

        if ($from = $request->input('date_from')) {
            $query->where('created_at', '>=', $from.' 00:00:00');
        }

        if ($to = $request->input('date_to')) {
            $query->where('created_at', '<=', $to.' 23:59:59');
        }

        $logs = $query->latest('created_at')->paginate(30)->withQueryString();
        $modules = SystemLog::query()->distinct()->orderBy('module')->pluck('module');

        return view('admin.logs.index', [
            'logs' => $logs,
            'modules' => $modules,
        ]);
    }
}
