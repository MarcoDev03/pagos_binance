<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BinanceConnection;
use App\Models\SyncLog;
use App\Services\Admin\DashboardAnalyticsService;
use App\Services\Admin\DateRangeResolver;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DateRangeResolver $dateRangeResolver,
        private readonly DashboardAnalyticsService $analytics,
    ) {}

    public function index(Request $request): View
    {
        $resolved = $this->dateRangeResolver->resolve($request, '30d');
        $connectionId = $request->integer('connection_id') ?: null;

        $summary = $this->analytics->buildSummary($resolved['from'], $resolved['to'], $connectionId);
        $connections = BinanceConnection::query()->orderBy('id')->get();
        $activeConnection = $connectionId
            ? $connections->firstWhere('id', $connectionId)
            : ($connections->firstWhere('enabled', true) ?? $connections->first());

        $recentSyncLogs = SyncLog::query()
            ->with('binanceConnection')
            ->latest('started_at')
            ->limit(5)
            ->get();

        return view('admin.dashboard.index', [
            'kpis' => $summary['kpis'],
            'charts' => $summary['charts'],
            'latestTransactions' => $summary['latest_transactions'],
            'connections' => $connections,
            'activeConnection' => $activeConnection,
            'selectedConnectionId' => $connectionId,
            'range' => $resolved['range'],
            'dateFrom' => $resolved['from_input'],
            'dateTo' => $resolved['to_input'],
            'recentSyncLogs' => $recentSyncLogs,
        ]);
    }
}
