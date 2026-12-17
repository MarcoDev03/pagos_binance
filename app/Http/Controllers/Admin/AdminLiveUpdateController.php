<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BinanceConnection;
use App\Models\Order;
use App\Models\SyncLog;
use App\Models\User;
use App\Services\LiveUpdates\AdminLiveStateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminLiveUpdateController extends Controller
{
    public function __construct(
        private readonly AdminLiveStateService $liveState,
        private readonly AdminOrderController $orderController,
        private readonly BinancePayController $payController,
        private readonly BinanceInternalTransferController $internalTransferController,
        private readonly SynchronizationController $syncController,
        private readonly DashboardController $dashboardController,
        private readonly AdminSalesController $salesController,
    ) {}

    public function snapshot(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $channel = trim((string) $request->query('channel', ''));
        $orderId = $request->filled('order_id') ? (int) $request->query('order_id') : null;
        $sinceVersion = trim((string) $request->query('since_version', ''));
        $force = $request->boolean('force');

        $this->authorizeChannel($user, $channel, $orderId);

        $currentVersion = $this->liveState->versionForChannel($user, $channel, $orderId);
        if (! $force && $sinceVersion !== '' && hash_equals($currentVersion, $sinceVersion)) {
            return response()->json([
                'changed' => false,
                'version' => $currentVersion,
            ]);
        }

        $payload = match ($channel) {
            AdminLiveStateService::CHANNEL_ORDERS_INDEX => $this->ordersIndexPayload($request),
            AdminLiveStateService::CHANNEL_ORDER_SHOW => $this->orderShowPayload($user, (int) $orderId),
            AdminLiveStateService::CHANNEL_PAY_INDEX => $this->payIndexPayload($request),
            AdminLiveStateService::CHANNEL_BINANCE_INTERNAL_INDEX => $this->internalIndexPayload($request),
            AdminLiveStateService::CHANNEL_SYNCHRONIZATION_INDEX => $this->syncIndexPayload($request),
            AdminLiveStateService::CHANNEL_DASHBOARD => $this->dashboardPayload($request),
            AdminLiveStateService::CHANNEL_SALES_INDEX => $this->salesIndexPayload($request),
            default => [],
        };

        return response()->json(array_merge([
            'changed' => true,
            'version' => $currentVersion,
            'channel' => $channel,
            'header' => $this->headerPayload($user),
        ], $payload));
    }

    private function authorizeChannel(User $user, string $channel, ?int $orderId): void
    {
        match ($channel) {
            AdminLiveStateService::CHANNEL_ORDERS_INDEX,
            AdminLiveStateService::CHANNEL_SALES_INDEX => $user->hasPermission('orders.manage')
                ? null
                : abort(403, 'No tienes permiso para consultar pedidos o ventas.'),
            AdminLiveStateService::CHANNEL_ORDER_SHOW => $user->hasPermission('orders.manage')
                ? null
                : abort(403, 'No tienes permiso para consultar detalles de pedidos.'),
            AdminLiveStateService::CHANNEL_PAY_INDEX => $user->hasPermission('pay.view')
                ? null
                : abort(403, 'No tienes permiso para consultar Binance Pay.'),
            AdminLiveStateService::CHANNEL_BINANCE_INTERNAL_INDEX => $user->hasPermission('binance.internal.view')
                ? null
                : abort(403, 'No tienes permiso para consultar transferencias internas de Binance.'),
            AdminLiveStateService::CHANNEL_SYNCHRONIZATION_INDEX => $user->hasPermission('sync.view')
                ? null
                : abort(403, 'No tienes permiso para consultar sincronizaciones.'),
            AdminLiveStateService::CHANNEL_DASHBOARD => $user->hasPermission('dashboard.view')
                ? null
                : abort(403, 'No tienes permiso para consultar el dashboard.'),
            default => abort(422, 'Canal de actualización en vivo inválido.'),
        };

        if ($channel === AdminLiveStateService::CHANNEL_ORDER_SHOW) {
            if (! $orderId) {
                abort(422, 'Se requiere order_id para el canal de detalle de pedido.');
            }
            $order = Order::query()->findOrFail($orderId);
            if (! $order->isVisibleToAdmin($user)) {
                abort(403, 'No tienes permiso para ver actualizaciones de un pedido perteneciente a otro vendedor.');
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function ordersIndexPayload(Request $request): array
    {
        $data = $this->orderController->buildOrdersIndexData($request);
        $data['orders']->withPath(route('admin.orders.index'));

        $counts = $data['counts'];

        return [
            'counts' => [
                'total' => number_format($counts['total']),
                'pending_verification' => number_format($counts['pending_verification']),
                'paid' => number_format($counts['paid']),
                'rejected_or_pending' => number_format($counts['rejected'] + $counts['pending_payment']),
            ],
            'rows_html' => view('admin.orders.partials.table-rows', [
                'orders' => $data['orders'],
            ])->render(),
            'pagination_html' => view('components.admin.pagination', [
                'paginator' => $data['orders'],
            ])->render(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function orderShowPayload(User $user, int $orderId): array
    {
        $order = Order::query()
            ->with(['user', 'seller', 'items.product', 'payTransaction.payOrder', 'verificationRequests.matchedTransaction', 'latestVerificationRequest'])
            ->findOrFail($orderId);

        if (! $order->isVisibleToAdmin($user)) {
            abort(403, 'No tienes permiso para ver un pedido perteneciente a otro vendedor.');
        }

        return [
            'order_status' => $order->status,
            'is_paid' => $order->isPaid(),
            'is_cancelled' => $order->isCancelled(),
            'attempts_used' => $order->verificationAttemptsUsed(),
            'actions_html' => view('admin.orders.partials.show-actions', ['order' => $order])->render(),
            'info_html' => view('admin.orders.partials.show-info', ['order' => $order])->render(),
            'official_tx_html' => view('admin.orders.partials.show-official-tx', ['order' => $order])->render(),
            'history_html' => view('admin.orders.partials.show-history', ['order' => $order])->render(),
            'modals_html' => view('admin.orders.partials.show-receipt-modals', ['order' => $order])->render(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payIndexPayload(Request $request): array
    {
        $data = $this->payController->buildPayIndexData($request);
        $data['transactions']->withPath(route('admin.pay.index'));

        /** @var SyncLog|null $lastSync */
        $lastSync = $data['lastPaySync'];
        $summary = $data['summary'];

        return [
            'summary' => [
                'total_count' => number_format($summary['total_count']),
                'in_count' => number_format($summary['in_count']),
                'out_count' => number_format($summary['out_count']),
                'last_sync_status' => $lastSync ? strtoupper($lastSync->status) : 'SIN CONSULTAS',
                'last_sync_sub' => $lastSync?->finished_at
                    ? $lastSync->finished_at->format('d/m/Y H:i:s').' ('.$lastSync->records_found.' reg.)'
                    : 'Pulsa Sincronizar desde Binance',
            ],
            'rows_html' => view('admin.pay.partials.table-rows', [
                'transactions' => $data['transactions'],
            ])->render(),
            'pagination_html' => view('components.admin.pagination', [
                'paginator' => $data['transactions'],
            ])->render(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function internalIndexPayload(Request $request): array
    {
        $data = $this->internalTransferController->buildInternalIndexData($request);
        $data['transfers']->withPath(route('admin.binance.internal.index'));

        /** @var BinanceConnection|null $conn */
        $conn = $data['connection'];
        /** @var SyncLog|null $lastSync */
        $lastSync = $data['lastInternalSync'];
        $summary = $data['summary'];

        $connLabel = match ($conn?->connection_status) {
            'connected' => 'CONECTADO',
            'error' => 'ERROR',
            'disabled' => 'DESHABILITADA',
            default => strtoupper($conn?->connection_status ?? 'SIN CONFIG.'),
        };

        $totalSub = $summary['totals_by_coin']->count() > 1
            ? $summary['totals_by_coin']->map(fn ($r) => rtrim(rtrim(number_format((float) $r->total_amount, 8, '.', ''), '0'), '.').' '.$r->coin)->implode(' · ')
            : 'Estado SUCCESS en tabla independiente';

        return [
            'summary' => [
                'conn_status' => $connLabel,
                'total_count' => number_format($summary['total_count']),
                'total_received_label' => $summary['total_received_label'],
                'total_sub' => $totalSub,
                'last_sync_status' => $lastSync ? strtoupper($lastSync->status) : 'SIN CONSULTAS',
                'last_sync_sub' => $lastSync?->finished_at
                    ? $lastSync->finished_at->format('d/m/Y H:i:s').' ('.$lastSync->records_found.' int.)'
                    : 'Pulsa Sincronizar desde Binance',
            ],
            'rows_html' => view('admin.binance.internal-transfers.partials.table-rows', [
                'transfers' => $data['transfers'],
            ])->render(),
            'pagination_html' => view('components.admin.pagination', [
                'paginator' => $data['transfers'],
            ])->render(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function syncIndexPayload(Request $request): array
    {
        $data = $this->syncController->buildSyncIndexData($request);
        $data['syncLogs']->withPath(route('admin.synchronization.index'));

        return [
            'pending_jobs_count' => (string) $data['pendingJobsCount'],
            'last_started_at' => $data['syncLogs']->first()?->started_at?->format('Y-m-d H:i') ?? 'Sin historial',
            'rows_html' => view('admin.synchronization.partials.table-rows', [
                'syncLogs' => $data['syncLogs'],
            ])->render(),
            'pagination_html' => view('components.admin.pagination', [
                'paginator' => $data['syncLogs'],
            ])->render(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function dashboardPayload(Request $request): array
    {
        $data = $this->dashboardController->buildDashboardData($request);
        $summary = $data['summary'];
        $kpis = $summary['kpis'];
        $pm = $summary['payment_methods'] ?? [];
        $lastSync = $data['lastSync'];

        return [
            'kpis' => [
                'sales_total' => number_format((float) $kpis['sales_total_usdt'], 2).' USDT',
                'sales_all_time' => 'Acumulado histórico: '.number_format((float) $kpis['sales_all_time_usdt'], 2).' USDT',
                'pending_orders' => number_format($kpis['pending_orders_count']),
                'pending_verification' => $kpis['pending_verification_count'].' por verificar pago',
                'paid_orders' => number_format($kpis['paid_orders_count']),
                'completed_orders' => $kpis['completed_orders_count'].' completado(s) en el período',
                'published_products' => number_format($kpis['published_products_count']),
                'available_products' => $kpis['available_products_count'].' disponibles de '.$kpis['total_products_count'].' totales',
                'pm_pay_count' => number_format($pm['binance_pay']['count'] ?? 0).' mov. IN',
                'pm_pay_total' => number_format((float) ($pm['binance_pay']['usdt_total'] ?? 0), 2).' USDT',
                'pm_internal_count' => number_format($pm['binance_internal']['count'] ?? 0).' mov.',
                'pm_internal_total' => number_format((float) ($pm['binance_internal']['usdt_total'] ?? 0), 2).' USDT',
                'last_sync' => $lastSync?->created_at?->format('Y-m-d H:i') ?? 'Nunca',
            ],
            'charts' => $summary['charts'],
            'latest_orders_html' => view('admin.dashboard.partials.latest-orders-rows', [
                'latestOrders' => $summary['latest_orders'],
            ])->render(),
            'latest_payments_html' => view('admin.dashboard.partials.latest-payments-rows', [
                'latestVerifiedPayments' => $summary['latest_verified_payments'],
            ])->render(),
            'recent_activity_html' => view('admin.dashboard.partials.recent-activity-list', [
                'recentActivity' => $summary['recent_activity'],
            ])->render(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function salesIndexPayload(Request $request): array
    {
        $data = $this->salesController->buildSalesIndexData($request);
        $data['sales']->withPath(route('admin.sales.index'));
        $kpis = $data['kpis'];

        return [
            'kpis' => [
                'total_revenue' => number_format((float) $kpis['total_revenue'], 2).' USDT',
                'total_count' => number_format($kpis['total_count']),
                'completed_count' => number_format($kpis['completed_count']),
                'verified_hint' => $kpis['verified_count'].' verificado(s) por entregar',
                'average_ticket' => number_format((float) $kpis['average_ticket'], 2).' USDT',
            ],
            'rows_html' => view('admin.sales.partials.table-rows', [
                'sales' => $data['sales'],
            ])->render(),
            'pagination_html' => view('components.admin.pagination', [
                'paginator' => $data['sales'],
            ])->render(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function headerPayload(User $user): ?array
    {
        if (! $user->hasPermission('sync.view')) {
            return null;
        }

        $connectionIds = BinanceConnection::ownedIdsFor($user);

        $lastSuccess = SyncLog::query()
            ->whereIn('binance_connection_id', $connectionIds)
            ->where('status', SyncLog::STATUS_SUCCESS)
            ->latest('id')
            ->first();

        $notifications = SyncLog::query()
            ->with('binanceConnection:id,name')
            ->whereIn('binance_connection_id', $connectionIds)
            ->latest('id')
            ->limit(5)
            ->get();

        return [
            'last_sync_text' => $lastSuccess?->finished_at ? $lastSuccess->finished_at->format('d/m H:i') : 'Sin ejecuciones',
            'has_failed' => $notifications->where('status', 'failed')->isNotEmpty(),
            'notifications_html' => view('components.admin.header-sync-items', [
                'notifications' => $notifications,
            ])->render(),
        ];
    }
}
