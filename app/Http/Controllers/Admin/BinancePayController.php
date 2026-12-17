<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\QueryPayOrderRequest;
use App\Models\BinanceConnection;
use App\Models\PayOrder;
use App\Models\PaymentVerificationRequest;
use App\Models\SyncLog;
use App\Models\SystemLog;
use App\Models\Transaction;
use App\Services\Admin\ExportService;
use App\Services\Admin\TransactionFilterService;
use App\Services\Binance\BinanceApiException;
use App\Services\Binance\BinancePayService;
use App\Services\Binance\BinanceSyncService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BinancePayController extends Controller
{
    public function __construct(
        private readonly TransactionFilterService $filterService,
        private readonly ExportService $exportService,
        private readonly BinancePayService $payService,
        private readonly BinanceSyncService $syncService,
    ) {}

    public function index(Request $request): View
    {
        return view('admin.pay.index', $this->buildPayIndexData($request));
    }

    /**
     * @return array<string, mixed>
     */
    public function buildPayIndexData(Request $request): array
    {
        $user = $request->user();
        $connection = BinanceConnection::resolveForUser($user, true);
        $connectionIds = BinanceConnection::ownedIdsFor($user);

        $query = $this->buildPayQuery($request);

        $transactions = $query->paginate(20)->withQueryString();

        $summary = [
            'total_count' => Transaction::query()->where('module', Transaction::MODULE_PAY)->whereIn('binance_connection_id', $connectionIds)->count(),
            'in_count' => Transaction::query()->where('module', Transaction::MODULE_PAY)->whereIn('binance_connection_id', $connectionIds)->where('direction', 'IN')->count(),
            'out_count' => Transaction::query()->where('module', Transaction::MODULE_PAY)->whereIn('binance_connection_id', $connectionIds)->where('direction', 'OUT')->count(),
        ];

        $orderTypes = PayOrder::query()
            ->whereHas('transaction', fn (Builder $q) => $q->whereIn('binance_connection_id', $connectionIds))
            ->whereNotNull('order_type')
            ->distinct()
            ->orderBy('order_type')
            ->pluck('order_type');

        $lastPaySync = SyncLog::query()
            ->where('module', Transaction::MODULE_PAY)
            ->whereIn('binance_connection_id', $connectionIds)
            ->latest('id')
            ->first();

        return [
            'transactions' => $transactions,
            'connection' => $connection,
            'filterOptions' => $this->filterService->filterOptions(),
            'orderTypes' => $orderTypes,
            'summary' => $summary,
            'lastPaySync' => $lastPaySync,
        ];
    }

    public function syncNow(Request $request): RedirectResponse
    {
        $connection = BinanceConnection::resolveForUser($request->user(), true);

        if (! $connection) {
            return redirect()
                ->route('admin.pay.index')
                ->with('error', 'No existe una conexión Binance configurada en el sistema.');
        }

        if (! $connection->enabled) {
            return redirect()
                ->route('admin.pay.index')
                ->with('error', 'La conexión Binance está deshabilitada. Habilítala en Configuración API antes de sincronizar.');
        }

        if (! $connection->hasCredentials() && ! $connection->hasPayMerchantCredentials()) {
            return redirect()
                ->route('admin.pay.index')
                ->with('error', 'No hay credenciales API Key y API Secret configuradas para consultar Binance Pay.');
        }

        // Consultar hasta los últimos 90 días permitidos en una ventana de GET /sapi/v1/pay/transactions
        $syncLog = $this->syncService->syncModule($connection, Transaction::MODULE_PAY, now()->subDays(89), now());

        SystemLog::record(
            'sync_pay_history',
            'pay',
            $syncLog->status === SyncLog::STATUS_SUCCESS
                ? "Sincronización Binance Pay: {$syncLog->records_found} encontradas, {$syncLog->records_inserted} nuevas, {$syncLog->records_updated} actualizadas."
                : "Error al sincronizar Binance Pay: {$syncLog->error_message}",
            $request
        );

        if ($syncLog->status !== SyncLog::STATUS_SUCCESS) {
            $pendingCount = PaymentVerificationRequest::query()
                ->where('status', PaymentVerificationRequest::STATUS_PENDIENTE)
                ->count();
            $extra = $pendingCount > 0
                ? " Las {$pendingCount} solicitud(es) pendiente(s) permanecen en espera para reintentar."
                : '';

            return redirect()
                ->route('admin.pay.index')
                ->with('error', ($syncLog->error_message ?: 'Binance rechazó la consulta del historial de Binance Pay.').$extra);
        }

        $recentVerified = PaymentVerificationRequest::query()
            ->where('status', PaymentVerificationRequest::STATUS_APROBADA)
            ->where('verified_at', '>=', $syncLog->started_at)
            ->count();

        $stillPending = PaymentVerificationRequest::query()
            ->where('status', PaymentVerificationRequest::STATUS_PENDIENTE)
            ->count();

        $verificationSuffix = '';
        if ($recentVerified > 0 || $stillPending > 0) {
            $verificationSuffix = " Verificación de pedidos: {$recentVerified} confirmado(s) como PAGADO, {$stillPending} pendiente(s).";
        }

        if ($syncLog->records_found === 0) {
            return redirect()
                ->route('admin.pay.index')
                ->with('info', 'Consulta completada en Binance API (GET /sapi/v1/pay/transactions): no se encontraron movimientos de Binance Pay en los últimos 90 días.'.$verificationSuffix);
        }

        return redirect()
            ->route('admin.pay.index')
            ->with('success', "Historial de Binance Pay actualizado: {$syncLog->records_found} encontradas, {$syncLog->records_inserted} nuevas, {$syncLog->records_updated} actualizadas.{$verificationSuffix}");
    }

    public function queryOrder(QueryPayOrderRequest $request): RedirectResponse
    {
        $connection = BinanceConnection::resolveForUser($request->user(), true);

        if (! $connection || ! $connection->enabled || ! $connection->hasPayMerchantCredentials()) {
            return redirect()
                ->route('admin.pay.index')
                ->with('error', 'Debes configurar credenciales de Binance Pay Merchant (Certificate-SN y Secret Key) en Configuración API para consultar órdenes Merchant específicas.');
        }

        try {
            $result = $this->payService->queryAndSyncMerchantOrder(
                $connection,
                $request->validated('merchant_trade_no'),
                $request->validated('prepay_id')
            );

            SystemLog::record(
                'query_pay_order',
                'pay',
                'Consulta puntual de orden Binance Pay Merchant: '.($request->validated('merchant_trade_no') ?: $request->validated('prepay_id')),
                $request
            );

            $msg = $result['synced']
                ? 'Orden Merchant consultada y almacenada correctamente en base de datos.'
                : 'La API respondió sin detalles de orden.';

            return redirect()->route('admin.pay.index')->with('success', $msg);
        } catch (BinanceApiException $e) {
            return redirect()->route('admin.pay.index')->with('error', $e->getMessage());
        }
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $rows = $this->buildPayQuery($request)->get()->map(function (Transaction $t) {
            $pay = $t->payOrder;
            $signedAmount = ($t->direction === 'OUT' ? '-' : '+').$t->amount;

            return [
                $t->transaction_date?->format('Y-m-d H:i:s'),
                $pay?->order_type ?? $t->transaction_type,
                $pay?->payerDisplay() ?? '—',
                $pay?->receiverDisplay() ?? '—',
                $signedAmount,
                $pay?->currency ?? $t->asset?->symbol,
                $pay?->order_status ?? 'No informado',
                $pay?->merchant_trade_no ?? $t->order_number ?? '—',
                $pay?->transaction_id_external ?? $t->external_id,
                $pay?->wallet_type ?? '—',
                $pay?->note ?? $pay?->product_name ?? '—',
            ];
        });

        return $this->exportService->streamCsv(
            'binance_pay_'.now()->format('Ymd_His').'.csv',
            ['Fecha y hora', 'Tipo', 'Remitente', 'Destinatario', 'Importe', 'Moneda', 'Estado', 'Order ID', 'transactionId', 'Billetera', 'Info adicional'],
            $rows
        );
    }

    private function buildPayQuery(Request $request): Builder
    {
        $connectionIds = BinanceConnection::ownedIdsFor($request->user());

        $query = Transaction::query()
            ->with(['asset', 'payOrder', 'binanceConnection'])
            ->where('module', Transaction::MODULE_PAY)
            ->whereIn('binance_connection_id', $connectionIds);

        if ($orderType = $request->input('order_type')) {
            $query->whereHas('payOrder', fn (Builder $q) => $q->where('order_type', strtoupper($orderType)));
        }

        if ($direction = $request->input('direction')) {
            $query->where('direction', strtoupper($direction));
        }

        if ($search = trim((string) $request->input('search', ''))) {
            $term = '%'.$search.'%';
            $requestForFilter = $request->duplicate(array_merge($request->query(), ['search' => null]));
            $query->where(function (Builder $q) use ($term) {
                $q->where('external_id', 'like', $term)
                    ->orWhere('order_number', 'like', $term)
                    ->orWhere('transaction_type', 'like', $term)
                    ->orWhereHas('asset', fn (Builder $aq) => $aq->where('symbol', 'like', $term))
                    ->orWhereHas('payOrder', fn (Builder $pq) => $pq
                        ->where('payer_name', 'like', $term)
                        ->orWhere('payer_identifier', 'like', $term)
                        ->orWhere('receiver_name', 'like', $term)
                        ->orWhere('receiver_identifier', 'like', $term)
                        ->orWhere('merchant_trade_no', 'like', $term)
                        ->orWhere('transaction_id_external', 'like', $term)
                        ->orWhere('note', 'like', $term)
                        ->orWhere('product_name', 'like', $term)
                    );
            });

            return $this->filterService->apply($query, $requestForFilter);
        }

        return $this->filterService->apply($query, $request);
    }
}
