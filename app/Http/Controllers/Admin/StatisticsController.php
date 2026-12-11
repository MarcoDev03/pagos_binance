<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BinanceConnection;
use App\Models\Transaction;
use App\Services\Admin\DashboardAnalyticsService;
use App\Services\Admin\DateRangeResolver;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StatisticsController extends Controller
{
    public function __construct(
        private readonly DateRangeResolver $dateRangeResolver,
        private readonly DashboardAnalyticsService $analytics,
    ) {}

    public function index(Request $request): View
    {
        $resolved = $this->dateRangeResolver->resolve($request, '30d');
        $connections = BinanceConnection::query()->visibleTo($request->user())->orderBy('id')->get();
        $connectionIds = $connections->pluck('id');
        $requestedId = $request->integer('connection_id') ?: null;
        $connectionId = ($requestedId && $connectionIds->contains($requestedId)) ? $requestedId : null;
        $effectiveId = $connectionId ?? $connections->first()?->id;

        $summary = $this->analytics->buildSummary($resolved['from'], $resolved['to'], $effectiveId);

        $byModule = Transaction::query()
            ->selectRaw('module, COUNT(*) as total_ops, COALESCE(SUM(amount), 0) as total_amount, COALESCE(SUM(fee), 0) as total_fee')
            ->whereBetween('transaction_date', [$resolved['from'], $resolved['to']])
            ->whereIn('binance_connection_id', $connectionIds)
            ->when($connectionId, fn ($q) => $q->where('binance_connection_id', $connectionId))
            ->groupBy('module')
            ->get();

        $byAsset = Transaction::query()
            ->join('assets', 'transactions.asset_id', '=', 'assets.id')
            ->selectRaw('assets.symbol, COUNT(*) as total_ops, COALESCE(SUM(transactions.amount), 0) as total_amount, COALESCE(SUM(transactions.fee), 0) as total_fee')
            ->whereBetween('transactions.transaction_date', [$resolved['from'], $resolved['to']])
            ->whereIn('transactions.binance_connection_id', $connectionIds)
            ->when($connectionId, fn ($q) => $q->where('transactions.binance_connection_id', $connectionId))
            ->groupBy('assets.symbol')
            ->orderByDesc('total_ops')
            ->get();

        return view('admin.statistics.index', [
            'kpis' => $summary['kpis'],
            'charts' => $summary['charts'],
            'byModule' => $byModule,
            'byAsset' => $byAsset,
            'connections' => $connections,
            'selectedConnectionId' => $connectionId,
            'range' => $resolved['range'],
            'dateFrom' => $resolved['from_input'],
            'dateTo' => $resolved['to_input'],
        ]);
    }
}
