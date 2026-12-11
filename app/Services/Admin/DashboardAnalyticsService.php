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

    /**
     * Build commercial KPIs and charts strictly from store orders, products, and verified payments.
     */
    public function buildCommercialSummary(Carbon $from, Carbon $to, ?\Illuminate\Support\Collection $connectionIds = null): array
    {
        $paidStatuses = [
            \App\Models\Order::STATUS_VERIFICADO,
            \App\Models\Order::STATUS_COMPLETADO,
        ];

        $pendingStatuses = [
            \App\Models\Order::STATUS_PENDIENTE_PAGO,
            \App\Models\Order::STATUS_PENDIENTE_VERIFICACION,
            \App\Models\Order::STATUS_VERIFICANDO,
            \App\Models\Order::STATUS_PAGO_RECIBIDO,
        ];

        $salesPeriodRevenue = (string) (\App\Models\Order::query()
            ->whereIn('status', $paidStatuses)
            ->whereBetween('created_at', [$from, $to])
            ->sum('total_usdt') ?? '0');

        $salesAllTimeRevenue = (string) (\App\Models\Order::query()
            ->whereIn('status', $paidStatuses)
            ->sum('total_usdt') ?? '0');

        $paidOrdersCount = \App\Models\Order::query()
            ->whereIn('status', $paidStatuses)
            ->whereBetween('created_at', [$from, $to])
            ->count();

        $completedOrdersCount = \App\Models\Order::query()
            ->where('status', \App\Models\Order::STATUS_COMPLETADO)
            ->whereBetween('created_at', [$from, $to])
            ->count();

        $pendingOrdersCount = \App\Models\Order::query()
            ->whereIn('status', $pendingStatuses)
            ->count();

        $pendingVerificationCount = \App\Models\Order::query()
            ->whereIn('status', [
                \App\Models\Order::STATUS_PENDIENTE_VERIFICACION,
                \App\Models\Order::STATUS_VERIFICANDO,
            ])
            ->count();

        $publishedProductsCount = \App\Models\Product::query()->where('is_active', true)->count();
        $totalProductsCount = \App\Models\Product::query()->count();
        $availableProductsCount = \App\Models\Product::query()
            ->where('is_active', true)
            ->where('is_available', true)
            ->count();

        $dailyRows = \App\Models\Order::query()
            ->selectRaw('DATE(created_at) as day, COUNT(*) as orders_count, COALESCE(SUM(total_usdt), 0) as total_amount')
            ->whereIn('status', $paidStatuses)
            ->whereBetween('created_at', [$from, $to])
            ->groupByRaw('DATE(created_at)')
            ->orderBy('day')
            ->get();

        $statusRows = \App\Models\Order::query()
            ->selectRaw('status, COUNT(*) as total_count')
            ->groupBy('status')
            ->orderByDesc('total_count')
            ->get();

        $payInboundCount = \App\Models\Transaction::query()
            ->where('module', \App\Models\Transaction::MODULE_PAY)
            ->where('direction', 'IN')
            ->when($connectionIds !== null, fn (Builder $q) => $q->whereIn('binance_connection_id', $connectionIds))
            ->count();
        $payInboundUsdt = (string) (\App\Models\Transaction::query()
            ->where('module', \App\Models\Transaction::MODULE_PAY)
            ->where('direction', 'IN')
            ->when($connectionIds !== null, fn (Builder $q) => $q->whereIn('binance_connection_id', $connectionIds))
            ->whereHas('asset', fn (Builder $q) => $q->where('symbol', 'USDT'))
            ->sum('amount') ?? '0');

        $internalTransfersCount = \App\Models\BinanceInternalTransfer::query()
            ->when($connectionIds !== null, fn (Builder $q) => $q->whereIn('binance_connection_id', $connectionIds))
            ->count();
        $internalTransfersUsdt = (string) (\App\Models\BinanceInternalTransfer::query()
            ->when($connectionIds !== null, fn (Builder $q) => $q->whereIn('binance_connection_id', $connectionIds))
            ->where('coin', 'USDT')
            ->sum('amount') ?? '0');

        return [
            'kpis' => [
                'sales_total_usdt' => $salesPeriodRevenue,
                'sales_all_time_usdt' => $salesAllTimeRevenue,
                'paid_orders_count' => $paidOrdersCount,
                'completed_orders_count' => $completedOrdersCount,
                'pending_orders_count' => $pendingOrdersCount,
                'pending_verification_count' => $pendingVerificationCount,
                'published_products_count' => $publishedProductsCount,
                'total_products_count' => $totalProductsCount,
                'available_products_count' => $availableProductsCount,
            ],
            'payment_methods' => [
                'binance_pay' => [
                    'count' => $payInboundCount,
                    'usdt_total' => $payInboundUsdt,
                ],
                'binance_internal' => [
                    'count' => $internalTransfersCount,
                    'usdt_total' => $internalTransfersUsdt,
                ],
            ],
            'charts' => [
                'daily_sales' => [
                    'labels' => $dailyRows->map(fn ($r) => Carbon::parse($r->day)->format('d/m'))->values()->all(),
                    'revenues' => $dailyRows->map(fn ($r) => round((float) $r->total_amount, 4))->values()->all(),
                    'orders' => $dailyRows->map(fn ($r) => (int) $r->orders_count)->values()->all(),
                ],
                'order_statuses' => [
                    'labels' => $statusRows->pluck('status')->values()->all(),
                    'counts' => $statusRows->pluck('total_count')->map(fn ($v) => (int) $v)->values()->all(),
                ],
            ],
            'latest_orders' => \App\Models\Order::query()
                ->with(['user', 'items'])
                ->latest('id')
                ->limit(8)
                ->get(),
            'latest_verified_payments' => \App\Models\Order::query()
                ->whereIn('status', $paidStatuses)
                ->with(['user', 'payTransaction.payOrder'])
                ->latest('verified_at')
                ->latest('id')
                ->limit(8)
                ->get(),
            'recent_activity' => \App\Models\SystemLog::query()
                ->with('user')
                ->latest('created_at')
                ->limit(8)
                ->get(),
        ];
    }
}
