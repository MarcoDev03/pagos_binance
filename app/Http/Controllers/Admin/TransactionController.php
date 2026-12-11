<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Services\Admin\ExportService;
use App\Services\Admin\TransactionFilterService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TransactionController extends Controller
{
    public function __construct(
        private readonly TransactionFilterService $filterService,
        private readonly ExportService $exportService,
    ) {}

    public function index(Request $request): View
    {
        $connectionIds = \App\Models\BinanceConnection::ownedIdsFor($request->user());
        $query = Transaction::query()
            ->with(['asset', 'binanceConnection'])
            ->whereIn('binance_connection_id', $connectionIds);
        $this->filterService->apply($query, $request);

        return view('admin.transactions.index', [
            'transactions' => $query->paginate(25)->withQueryString(),
            'filterOptions' => $this->filterService->filterOptions(),
        ]);
    }

    public function show(Request $request, Transaction $transaction): View
    {
        $transaction->load([
            'asset',
            'binanceConnection',
            'p2pOrder',
            'payOrder',
            'spotOrder',
            'walletMovement',
        ]);

        if (! $transaction->binanceConnection?->isOwnedBy($request->user())) {
            abort(403, 'No tienes autorización para consultar transacciones de otro administrador.');
        }

        return view('admin.transactions.show', [
            'transaction' => $transaction,
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        [$headers, $rows] = $this->buildExportPayload($request);

        return $this->exportService->streamCsv(
            'binance_transactions_'.now()->format('Ymd_His').'.csv',
            $headers,
            $rows
        );
    }

    public function exportExcel(Request $request): StreamedResponse
    {
        [$headers, $rows] = $this->buildExportPayload($request);

        return $this->exportService->streamExcelXml(
            'binance_transactions_'.now()->format('Ymd_His').'.xls',
            'Transacciones',
            $headers,
            $rows
        );
    }

    private function buildExportPayload(Request $request): array
    {
        $connectionIds = \App\Models\BinanceConnection::ownedIdsFor($request->user());
        $query = Transaction::query()
            ->with(['asset', 'binanceConnection'])
            ->whereIn('binance_connection_id', $connectionIds);
        $this->filterService->apply($query, $request);

        $headers = ['ID', 'Módulo', 'ID Externo', 'Nº Orden', 'Tipo', 'Dirección', 'Activo', 'Importe', 'Precio', 'Total', 'Fiat', 'Importe Fiat', 'Comisión', 'Estado', 'Fecha'];

        $rows = $query->get()->map(fn (Transaction $t) => [
            $t->id,
            strtoupper($t->module),
            $t->external_id,
            $t->order_number,
            $t->transaction_type,
            $t->direction,
            $t->asset?->symbol,
            (float) $t->amount,
            $t->price !== null ? (float) $t->price : null,
            $t->total !== null ? (float) $t->total : null,
            $t->fiat_currency,
            $t->fiat_amount !== null ? (float) $t->fiat_amount : null,
            (float) $t->fee,
            $t->status,
            $t->transaction_date?->format('Y-m-d H:i:s'),
        ]);

        return [$headers, $rows];
    }
}
