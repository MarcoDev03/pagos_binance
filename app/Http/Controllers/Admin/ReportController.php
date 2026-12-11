<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Services\Admin\DateRangeResolver;
use App\Services\Admin\ExportService;
use App\Services\Admin\TransactionFilterService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        private readonly DateRangeResolver $dateRangeResolver,
        private readonly TransactionFilterService $filterService,
        private readonly ExportService $exportService,
    ) {}

    public function index(Request $request): View
    {
        $resolved = $this->dateRangeResolver->resolve($request, '30d');
        $connectionIds = \App\Models\BinanceConnection::ownedIdsFor($request->user());

        $query = Transaction::query()
            ->with(['asset', 'binanceConnection'])
            ->whereIn('binance_connection_id', $connectionIds)
            ->whereBetween('transaction_date', [$resolved['from'], $resolved['to']]);

        $this->filterService->apply($query, $request);

        $summary = [
            'total_records' => (clone $query)->count(),
            'total_amount' => (float) (clone $query)->sum('amount'),
            'total_fee' => (float) (clone $query)->sum('fee'),
            'completed' => (clone $query)->where('status', Transaction::STATUS_COMPLETED)->count(),
        ];

        return view('admin.reports.index', [
            'transactions' => $query->paginate(25)->withQueryString(),
            'summary' => $summary,
            'filterOptions' => $this->filterService->filterOptions(),
            'range' => $resolved['range'],
            'dateFrom' => $resolved['from_input'],
            'dateTo' => $resolved['to_input'],
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        [$headers, $rows] = $this->prepareReportData($request);

        return $this->exportService->streamCsv(
            'reporte_binance_'.now()->format('Ymd_His').'.csv',
            $headers,
            $rows
        );
    }

    public function exportExcel(Request $request): StreamedResponse
    {
        [$headers, $rows] = $this->prepareReportData($request);

        return $this->exportService->streamExcelXml(
            'reporte_binance_'.now()->format('Ymd_His').'.xls',
            'Reporte Binance',
            $headers,
            $rows
        );
    }

    private function prepareReportData(Request $request): array
    {
        $resolved = $this->dateRangeResolver->resolve($request, '30d');
        $connectionIds = \App\Models\BinanceConnection::ownedIdsFor($request->user());

        $query = Transaction::query()
            ->with(['asset', 'binanceConnection'])
            ->whereIn('binance_connection_id', $connectionIds)
            ->whereBetween('transaction_date', [$resolved['from'], $resolved['to']]);

        $this->filterService->apply($query, $request);

        $headers = ['ID Externo', 'Conexión', 'Módulo', 'Tipo', 'Dirección', 'Activo', 'Importe', 'Precio', 'Fiat', 'Importe Fiat', 'Comisión', 'Estado', 'Fecha'];

        $rows = $query->get()->map(fn (Transaction $t) => [
            $t->external_id,
            $t->binanceConnection?->name,
            strtoupper($t->module),
            $t->transaction_type,
            $t->direction,
            $t->asset?->symbol,
            (float) $t->amount,
            $t->price !== null ? (float) $t->price : null,
            $t->fiat_currency,
            $t->fiat_amount !== null ? (float) $t->fiat_amount : null,
            (float) $t->fee,
            $t->status,
            $t->transaction_date?->format('Y-m-d H:i:s'),
        ]);

        return [$headers, $rows];
    }
}
