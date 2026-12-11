<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BinanceConnection;
use App\Models\Transaction;
use App\Services\Admin\ExportService;
use App\Services\Admin\TransactionFilterService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class P2PController extends Controller
{
    public function __construct(
        private readonly TransactionFilterService $filterService,
        private readonly ExportService $exportService,
    ) {}

    public function index(Request $request): View
    {
        $connectionIds = BinanceConnection::ownedIdsFor($request->user());
        $connection = BinanceConnection::resolveForUser($request->user(), true);

        $query = Transaction::query()
            ->with(['asset', 'p2pOrder', 'binanceConnection'])
            ->where('module', Transaction::MODULE_P2P)
            ->whereIn('binance_connection_id', $connectionIds);

        if ($tradeType = $request->input('trade_type')) {
            $query->where('transaction_type', 'P2P_'.strtoupper($tradeType));
        }

        $this->filterService->apply($query, $request);

        $transactions = $query->paginate(20)->withQueryString();

        $totals = [
            'buys_count' => Transaction::query()->where('module', Transaction::MODULE_P2P)->whereIn('binance_connection_id', $connectionIds)->where('transaction_type', 'P2P_BUY')->count(),
            'buys_amount' => (float) Transaction::query()->where('module', Transaction::MODULE_P2P)->whereIn('binance_connection_id', $connectionIds)->where('transaction_type', 'P2P_BUY')->sum('amount'),
            'sells_count' => Transaction::query()->where('module', Transaction::MODULE_P2P)->whereIn('binance_connection_id', $connectionIds)->where('transaction_type', 'P2P_SELL')->count(),
            'sells_amount' => (float) Transaction::query()->where('module', Transaction::MODULE_P2P)->whereIn('binance_connection_id', $connectionIds)->where('transaction_type', 'P2P_SELL')->sum('amount'),
        ];

        return view('admin.p2p.index', [
            'transactions' => $transactions,
            'totals' => $totals,
            'connection' => $connection,
            'filterOptions' => $this->filterService->filterOptions(),
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $connectionIds = BinanceConnection::ownedIdsFor($request->user());
        $query = Transaction::query()
            ->with(['asset', 'p2pOrder'])
            ->where('module', Transaction::MODULE_P2P)
            ->whereIn('binance_connection_id', $connectionIds);

        if ($tradeType = $request->input('trade_type')) {
            $query->where('transaction_type', 'P2P_'.strtoupper($tradeType));
        }

        $this->filterService->apply($query, $request);

        $rows = $query->get()->map(fn (Transaction $t) => [
            $t->p2pOrder?->order_number ?? $t->order_number,
            $t->p2pOrder?->trade_type ?? $t->transaction_type,
            $t->p2pOrder?->asset ?? $t->asset?->symbol,
            $t->amount,
            $t->p2pOrder?->unit_price ?? $t->price,
            $t->p2pOrder?->total_price ?? $t->fiat_amount,
            $t->p2pOrder?->fiat ?? $t->fiat_currency,
            $t->p2pOrder?->payment_method,
            $t->p2pOrder?->order_status ?? $t->status,
            $t->transaction_date?->format('Y-m-d H:i:s'),
            $t->completed_at?->format('Y-m-d H:i:s'),
        ]);

        return $this->exportService->streamCsv(
            'binance_p2p_'.now()->format('Ymd_His').'.csv',
            ['Orden', 'Tipo', 'Cripto', 'Cantidad', 'Precio Unitario', 'Importe Total', 'Fiat', 'Medio Pago', 'Estado', 'Creada', 'Completada'],
            $rows
        );
    }
}
