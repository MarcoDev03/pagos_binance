<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\QueryPayOrderRequest;
use App\Models\BinanceConnection;
use App\Models\SystemLog;
use App\Models\Transaction;
use App\Services\Admin\ExportService;
use App\Services\Admin\TransactionFilterService;
use App\Services\Binance\BinanceApiException;
use App\Services\Binance\BinancePayService;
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
    ) {}

    public function index(Request $request): View
    {
        $connection = BinanceConnection::query()->where('enabled', true)->first() ?? BinanceConnection::query()->first();

        $query = Transaction::query()
            ->with(['asset', 'payOrder', 'binanceConnection'])
            ->where('module', Transaction::MODULE_PAY);

        $this->filterService->apply($query, $request);

        $transactions = $query->paginate(20)->withQueryString();

        return view('admin.pay.index', [
            'transactions' => $transactions,
            'connection' => $connection,
            'filterOptions' => $this->filterService->filterOptions(),
        ]);
    }

    public function queryOrder(QueryPayOrderRequest $request): RedirectResponse
    {
        $connection = BinanceConnection::query()->where('enabled', true)->first();

        if (! $connection || ! $connection->hasPayMerchantCredentials()) {
            return redirect()
                ->route('admin.pay.index')
                ->with('error', 'Debes configurar credenciales de Binance Pay Merchant (Certificate-SN y Secret Key) en Configuración API para consultar órdenes específicas.');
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
                'Consulta puntual de orden Binance Pay: '.($request->validated('merchant_trade_no') ?: $request->validated('prepay_id')),
                $request
            );

            $msg = $result['synced']
                ? 'Orden consultada y almacenada correctamente en base de datos.'
                : 'La API respondió sin detalles de orden.';

            return redirect()->route('admin.pay.index')->with('success', $msg);
        } catch (BinanceApiException $e) {
            return redirect()->route('admin.pay.index')->with('error', $e->getMessage());
        }
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $query = Transaction::query()
            ->with(['asset', 'payOrder'])
            ->where('module', Transaction::MODULE_PAY);

        $this->filterService->apply($query, $request);

        $rows = $query->get()->map(fn (Transaction $t) => [
            $t->external_id,
            $t->payOrder?->merchant_trade_no ?? $t->order_number,
            $t->payOrder?->prepay_id,
            $t->payOrder?->product_name,
            $t->asset?->symbol ?? $t->payOrder?->currency,
            $t->amount,
            $t->payOrder?->order_status ?? $t->status,
            $t->transaction_date?->format('Y-m-d H:i:s'),
        ]);

        return $this->exportService->streamCsv(
            'binance_pay_'.now()->format('Ymd_His').'.csv',
            ['ID Externo', 'Merchant Trade No', 'Prepay ID', 'Producto / Nota', 'Moneda', 'Importe', 'Estado', 'Fecha'],
            $rows
        );
    }
}
