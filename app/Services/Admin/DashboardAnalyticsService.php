<?php

namespace App\Services\Admin;

use App\Models\AccountBalance;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class DashboardAnalyticsService
{
    public function buildSummary(Carbon $from, Carbon $to, ?int $connectionId = null): array
    {
        $baseQuery = Transaction::query()
            ->whereBetween('transaction_date', [$from, $to])
            ->when($connectionId, fn (Builder $q) => $q->where('binance_connection_id', $connectionId));

        $totalOps = (clone $baseQuery)->count();
        $completedOps = (clone $baseQuery)->where('status', Transaction::STATUS_COMPLETED)->count();
        $pendingOps = (clone $baseQuery)->where('status', Transaction::STATUS_PENDING)->count();
        $cancelledOps = (clone $baseQuery)->whereIn('status', [Transaction::STATUS_CANCELLED, Transaction::STATUS_FAILED])->count();

        $p2pBuysQuery = (clone $baseQuery)->where('module', Transaction::MODULE_P2P)->where('transaction_type', 'P2P_BUY');
        $p2pSellsQuery = (clone $baseQuery)->where('module', Transaction::MODULE_P2P)->where('transaction_type', 'P2P_SELL');

        $depositsQuery = (clone $baseQuery)->where('module', Transaction::MODULE_WALLET)->where('transaction_type', 'DEPOSIT');
        $withdrawalsQuery = (clone $baseQuery)->where('module', Transaction::MODULE_WALLET)->where('transaction_type', 'WITHDRAWAL');

        $latestBalances = $this->latestBalancesQuery($connectionId)->get();
        $availableBalance = (float) $latestBalances->sum('free_balance');
        $totalBalance = (float) $latestBalances->sum('total_balance');

        return [
            'kpis' => [
                'available_balance' => $availableBalance,
                'total_balance' => $totalBalance,
                'assets_count' => $latestBalances->count(),
                'total_operations' => $totalOps,
                'completed_operations' => $completedOps,
                'pending_operations' => $pendingOps,
                'cancelled_operations' => $cancelledOps,
                'p2p_buys_count' => (clone $p2pBuysQuery)->count(),
                'p2p_buys_amount' => (float) (clone $p2pBuysQuery)->sum('amount'),
                'p2p_sells_count' => (clone $p2pSellsQuery)->count(),
                'p2p_sells_amount' => (float) (clone $p2pSellsQuery)->sum('amount'),
                'deposits_count' => (clone $depositsQuery)->count(),
                'deposits_amount' => (float) (clone $depositsQuery)->sum('amount'),
                'withdrawals_count' => (clone $withdrawalsQuery)->count(),
                'withdrawals_amount' => (float) (clone $withdrawalsQuery)->sum('amount'),
            ],
            'charts' => [
                'daily_evolution' => $this->dailyEvolution($from, $to, $connectionId),
                'p2p_comparison' => $this->p2pBuyVsSell($from, $to, $connectionId),
                'asset_distribution' => $this->assetDistribution($from, $to, $connectionId),
                'type_distribution' => $this->typeDistribution($from, $to, $connectionId),
                'status_breakdown' => [
                    'labels' => ['Completadas', 'Pendientes', 'Canceladas / Fallidas'],
                    'data' => [$completedOps, $pendingOps, $cancelledOps],
                ],
            ],
            'latest_transactions' => (clone $baseQuery)
                ->with(['asset', 'binanceConnection'])
                ->latest('transaction_date')
                ->limit(12)
                ->get(),
        ];
    }

    public function latestBalancesQuery(?int $connectionId = null): Builder
    {
        $latestIds = AccountBalance::query()
            ->select(DB::raw('MAX(id) as id'))
            ->when($connectionId, fn (Builder $q) => $q->where('binance_connection_id', $connectionId))
            ->groupBy('binance_connection_id', 'asset_id');

        return AccountBalance::query()
            ->with(['asset', 'binanceConnection'])
            ->whereIn('id', $latestIds)
            ->orderByDesc('total_balance');
    }

    private function dailyEvolution(Carbon $from, Carbon $to, ?int $connectionId): array
    {
        $rows = Transaction::query()
            ->selectRaw('DATE(transaction_date) as day, COUNT(*) as total_count, COALESCE(SUM(amount), 0) as total_amount')
            ->whereBetween('transaction_date', [$from, $to])
            ->when($connectionId, fn (Builder $q) => $q->where('binance_connection_id', $connectionId))
            ->groupByRaw('DATE(transaction_date)')
            ->orderBy('day')
            ->get()
            ->keyBy('day');

        $labels = [];
        $counts = [];
        $volumes = [];

        $cursor = $from->copy()->startOfDay();
        $endDay = $to->copy()->startOfDay();

        while ($cursor->lte($endDay)) {
            $key = $cursor->toDateString();
            $labels[] = $cursor->format('d/m');
            $counts[] = (int) ($rows[$key]->total_count ?? 0);
            $volumes[] = round((float) ($rows[$key]->total_amount ?? 0), 4);
            $cursor->addDay();
        }

        return [
            'labels' => $labels,
            'counts' => $counts,
            'volumes' => $volumes,
        ];
    }

    private function p2pBuyVsSell(Carbon $from, Carbon $to, ?int $connectionId): array
    {
        $rows = Transaction::query()
            ->selectRaw('DATE(transaction_date) as day, transaction_type, COALESCE(SUM(amount), 0) as total_amount')
            ->where('module', Transaction::MODULE_P2P)
            ->whereBetween('transaction_date', [$from, $to])
            ->when($connectionId, fn (Builder $q) => $q->where('binance_connection_id', $connectionId))
            ->groupByRaw('DATE(transaction_date), transaction_type')
            ->orderBy('day')
            ->get();

        $days = $rows->pluck('day')->unique()->sort()->values();
        $buys = [];
        $sells = [];

        foreach ($days as $day) {
            $buys[] = round((float) $rows->where('day', $day)->where('transaction_type', 'P2P_BUY')->sum('total_amount'), 4);
            $sells[] = round((float) $rows->where('day', $day)->where('transaction_type', 'P2P_SELL')->sum('total_amount'), 4);
        }

        return [
            'labels' => $days->map(fn ($d) => Carbon::parse($d)->format('d/m'))->values()->all(),
            'buys' => $buys,
            'sells' => $sells,
        ];
    }

    private function assetDistribution(Carbon $from, Carbon $to, ?int $connectionId): array
    {
        $rows = Transaction::query()
            ->join('assets', 'transactions.asset_id', '=', 'assets.id')
            ->selectRaw('assets.symbol as symbol, COUNT(*) as ops_count, COALESCE(SUM(transactions.amount), 0) as total_amount')
            ->whereBetween('transactions.transaction_date', [$from, $to])
            ->when($connectionId, fn (Builder $q) => $q->where('transactions.binance_connection_id', $connectionId))
            ->groupBy('assets.symbol')
            ->orderByDesc('ops_count')
            ->limit(8)
            ->get();

        return [
            'labels' => $rows->pluck('symbol')->all(),
            'counts' => $rows->pluck('ops_count')->map(fn ($v) => (int) $v)->all(),
            'volumes' => $rows->pluck('total_amount')->map(fn ($v) => round((float) $v, 4))->all(),
        ];
    }

    private function typeDistribution(Carbon $from, Carbon $to, ?int $connectionId): array
    {
        $rows = Transaction::query()
            ->selectRaw('transaction_type, COUNT(*) as ops_count')
            ->whereBetween('transaction_date', [$from, $to])
            ->when($connectionId, fn (Builder $q) => $q->where('binance_connection_id', $connectionId))
            ->groupBy('transaction_type')
            ->orderByDesc('ops_count')
            ->get();

        return [
            'labels' => $rows->pluck('transaction_type')->all(),
            'counts' => $rows->pluck('ops_count')->map(fn ($v) => (int) $v)->all(),
        ];
    }
}
