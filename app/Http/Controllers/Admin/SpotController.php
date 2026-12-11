<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BinanceConnection;
use App\Models\SpotOrder;
use App\Models\Transaction;
use App\Services\Admin\ExportService;
use App\Services\Admin\TransactionFilterService;
use App\Services\Binance\BinanceSpotService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SpotController extends Controller
{
    public function __construct(
        private readonly TransactionFilterService $filterService,
        private readonly ExportService $exportService,
        private readonly BinanceSpotService $spotService,
    ) {}

    public function index(Request $request): View
    {
        $connectionIds = BinanceConnection::ownedIdsFor($request->user());
        $connection = BinanceConnection::resolveForUser($request->user(), true);

        $query = Transaction::query()
            ->with(['asset', 'spotOrder', 'binanceConnection'])
            ->where('module', Transaction::MODULE_SPOT)
            ->whereIn('binance_connection_id', $connectionIds);

        if ($symbol = $request->input('symbol')) {
            $query->whereHas('spotOrder', fn ($q) => $q->where('symbol', strtoupper($symbol)));
        }

        if ($side = $request->input('side')) {
            $query->whereHas('spotOrder', fn ($q) => $q->where('side', strtoupper($side)));
        }

        $this->filterService->apply($query, $request);

        $transactions = $query->paginate(20)->withQueryString();
        $symbols = SpotOrder::query()->distinct()->orderBy('symbol')->pluck('symbol');

        return view('admin.spot.index', [
            'transactions' => $transactions,
            'connection' => $connection,
            'symbols' => $symbols,
            'configuredSymbols' => $this->spotService->resolveConfiguredSymbols(),
            'filterOptions' => $this->filterService->filterOptions(),
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $connectionIds = BinanceConnection::ownedIdsFor($request->user());
        $query = Transaction::query()
            ->with(['asset', 'spotOrder'])
            ->where('module', Transaction::MODULE_SPOT)
            ->whereIn('binance_connection_id', $connectionIds);

        $this->filterService->apply($query, $request);

        $rows = $query->get()->map(fn (Transaction $t) => [
            $t->spotOrder?->symbol,
            $t->spotOrder?->order_id_external ?? $t->order_number,
            $t->spotOrder?->order_type,
            $t->spotOrder?->side,
            $t->spotOrder?->price ?? $t->price,
            $t->spotOrder?->quantity,
            $t->spotOrder?->executed_quantity ?? $t->amount,
            $t->spotOrder?->commission ?? $t->fee,
            $t->spotOrder?->order_status ?? $t->status,
            $t->transaction_date?->format('Y-m-d H:i:s'),
        ]);

        return $this->exportService->streamCsv(
            'binance_spot_'.now()->format('Ymd_His').'.csv',
            ['Par', 'Order ID', 'Tipo Orden', 'Lado', 'Precio', 'Cantidad', 'Ejecutada', 'Comisión', 'Estado', 'Fecha'],
            $rows
        );
    }
}
