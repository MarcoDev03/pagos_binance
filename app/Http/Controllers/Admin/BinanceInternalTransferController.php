<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BinanceConnection;
use App\Models\BinanceInternalTransfer;
use App\Models\SyncLog;
use App\Models\SystemLog;
use App\Services\Admin\ExportService;
use App\Services\Binance\BinanceInternalTransferService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BinanceInternalTransferController extends Controller
{
    public function __construct(
        private readonly BinanceInternalTransferService $internalTransferService,
        private readonly ExportService $exportService,
    ) {}

    public function index(Request $request): View
    {
        return view('admin.binance.internal-transfers.index', $this->buildInternalIndexData($request));
    }

    /**
     * @return array<string, mixed>
     */
    public function buildInternalIndexData(Request $request): array
    {
        $user = $request->user();
        $connection = BinanceConnection::resolveForUser($user, true);
        $connectionIds = BinanceConnection::ownedIdsFor($user);

        $transfers = $this->buildQuery($request)
            ->orderByDesc('transferred_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $totalsByCoin = BinanceInternalTransfer::query()
            ->whereIn('binance_connection_id', $connectionIds)
            ->where('is_internal', true)
            ->where('status_label', BinanceInternalTransfer::STATUS_SUCCESS)
            ->selectRaw('coin, SUM(amount) as total_amount')
            ->groupBy('coin')
            ->orderByDesc('total_amount')
            ->get();

        $primaryTotal = $totalsByCoin->first();
        $totalReceivedLabel = $primaryTotal
            ? rtrim(rtrim(number_format((float) $primaryTotal->total_amount, 8, '.', ''), '0'), '.') . ' ' . $primaryTotal->coin
            : '0.00 USDT';

        $summary = [
            'total_count' => BinanceInternalTransfer::query()->whereIn('binance_connection_id', $connectionIds)->where('is_internal', true)->count(),
            'total_received_label' => $totalReceivedLabel,
            'totals_by_coin' => $totalsByCoin,
        ];

        $coins = BinanceInternalTransfer::query()
            ->whereIn('binance_connection_id', $connectionIds)
            ->where('is_internal', true)
            ->distinct()
            ->orderBy('coin')
            ->pluck('coin');

        $statuses = BinanceInternalTransfer::query()
            ->whereIn('binance_connection_id', $connectionIds)
            ->where('is_internal', true)
            ->distinct()
            ->orderBy('status_label')
            ->pluck('status_label');

        $lastInternalSync = SyncLog::query()
            ->where('module', BinanceInternalTransferService::SYNC_MODULE)
            ->whereIn('binance_connection_id', $connectionIds)
            ->latest('id')
            ->first();

        $lastDiagnostic = $connection
            ? Cache::get("binance_internal_diag_{$connection->id}")
            : null;

        return [
            'connection' => $connection,
            'transfers' => $transfers,
            'summary' => $summary,
            'coins' => $coins,
            'statuses' => $statuses,
            'lastInternalSync' => $lastInternalSync,
            'lastDiagnostic' => $lastDiagnostic,
        ];
    }

    public function syncNow(Request $request): RedirectResponse
    {
        $connection = BinanceConnection::resolveForUser($request->user(), true);

        if (! $connection) {
            return redirect()
                ->route('admin.binance.internal.index')
                ->with('error', 'No existe una conexión Binance configurada en el sistema.');
        }

        if (! $connection->enabled) {
            return redirect()
                ->route('admin.binance.internal.index')
                ->with('error', 'La conexión Binance está deshabilitada. Habilítala en Configuración API antes de sincronizar.');
        }

        if (! $connection->hasCredentials()) {
            return redirect()
                ->route('admin.binance.internal.index')
                ->with('error', 'No hay credenciales API Key y API Secret configuradas para consultar /sapi/v1/capital/deposit/hisrec.');
        }

        $requestedCoin = strtoupper(trim((string) $request->input('coin', 'USDT')));
        $syncCoin = $requestedCoin === '' ? 'USDT' : $requestedCoin;

        $end = now();
        $start = $end->copy()->subDays(90)->addMinutes(5);

        $syncLog = $this->internalTransferService->sync($connection, $start, $end, $syncCoin);

        SystemLog::record(
            'sync_binance_internal_transfers',
            'binance_internal',
            $syncLog->status === SyncLog::STATUS_SUCCESS
                ? "Consulta Binance hisrec (coin={$syncCoin}, últimos 90 días): {$syncLog->records_found} internas, {$syncLog->records_inserted} nuevas, {$syncLog->records_updated} actualizadas, {$syncLog->records_skipped} omitidas."
                : "Error al consultar /sapi/v1/capital/deposit/hisrec: {$syncLog->error_message}",
            $request
        );

        if ($syncLog->status !== SyncLog::STATUS_SUCCESS) {
            return redirect()
                ->route('admin.binance.internal.index')
                ->with('error', $syncLog->error_message ?: 'Binance rechazó la consulta de /sapi/v1/capital/deposit/hisrec.');
        }

        if ($syncLog->records_found === 0) {
            $diag = Cache::get("binance_internal_diag_{$connection->id}");
            $rawCount = (int) ($diag['raw_count'] ?? 0);
            $detail = $rawCount === 0
                ? "Binance respondió sin registros en GET /sapi/v1/capital/deposit/hisrec (coin={$syncCoin}, últimos 90 días)."
                : "Binance devolvió {$rawCount} depósito(s) externo(s), pero ninguna transferencia interna/off-chain para coin={$syncCoin} en los últimos 90 días.";

            return redirect()
                ->route('admin.binance.internal.index')
                ->with('info', $detail);
        }

        return redirect()
            ->route('admin.binance.internal.index')
            ->with('success', "Transferencias actualizadas (coin={$syncCoin}): {$syncLog->records_found} encontradas, {$syncLog->records_inserted} nuevas, {$syncLog->records_updated} actualizadas ({$syncLog->records_skipped} omitidas).");
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $rows = $this->buildQuery($request)
            ->orderByDesc('transferred_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (BinanceInternalTransfer $t) {
                return [
                    $t->binance_deposit_id,
                    $t->amount,
                    $t->coin,
                    $t->statusDisplayLabel() . " ({$t->status_code})",
                    $t->transferred_at?->format('Y-m-d H:i:s'),
                    $t->completed_at?->format('Y-m-d H:i:s') ?? '—',
                    $t->network ?? '—',
                    $t->tx_id ?? '—',
                    $t->verifiable_reference ?? 'No disponible',
                    $t->senderDisplay(),
                ];
            });

        return $this->exportService->streamCsv(
            'binance_transferencias_internas_' . now()->format('Ymd_His') . '.csv',
            ['ID Operación (id)', 'Importe', 'Moneda', 'Estado', 'Fecha de recepción', 'Fecha de acreditación', 'Red', 'TXID', 'Referencia verificable', 'Remitente / Origen'],
            $rows
        );
    }

    private function buildQuery(Request $request): Builder
    {
        $connectionIds = BinanceConnection::ownedIdsFor($request->user());

        return BinanceInternalTransfer::query()
            ->with('binanceConnection:id,name')
            ->whereIn('binance_connection_id', $connectionIds)
            ->where('is_internal', true)
            ->when($request->input('search'), function (Builder $q, string $search) {
                $term = '%' . trim($search) . '%';
                $q->where(function (Builder $sub) use ($term) {
                    $sub->where('binance_deposit_id', 'like', $term)
                        ->orWhere('tx_id', 'like', $term)
                        ->orWhere('verifiable_reference', 'like', $term)
                        ->orWhere('source_address', 'like', $term)
                        ->orWhere('address', 'like', $term);
                });
            })
            ->when($request->input('coin'), fn (Builder $q, string $coin) => $q->where('coin', strtoupper(trim($coin))))
            ->when($request->input('status'), fn (Builder $q, string $status) => $q->where('status_label', strtoupper(trim($status))))
            ->when($request->input('date_from'), fn (Builder $q, string $from) => $q->where('transferred_at', '>=', $from . ' 00:00:00'))
            ->when($request->input('date_to'), fn (Builder $q, string $to) => $q->where('transferred_at', '<=', $to . ' 23:59:59'));
    }
}
