<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountBalance;
use App\Models\Asset;
use App\Models\BinanceConnection;
use App\Models\Setting;
use App\Models\SyncLog;
use App\Models\SystemLog;
use App\Services\Admin\DashboardAnalyticsService;
use App\Services\Admin\ExportService;
use App\Services\Binance\BinanceSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BalanceController extends Controller
{
    public function __construct(
        private readonly DashboardAnalyticsService $analytics,
        private readonly ExportService $exportService,
        private readonly BinanceSyncService $syncService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $connections = BinanceConnection::query()->visibleTo($user)->orderBy('id')->get();
        $connectionIds = $connections->pluck('id');
        $requestedId = $request->integer('connection_id') ?: null;
        $connectionId = ($requestedId && $connectionIds->contains($requestedId)) ? $requestedId : null;
        $search = trim((string) $request->input('search', ''));

        $activeConnection = $connectionId
            ? $connections->firstWhere('id', $connectionId)
            : (BinanceConnection::resolveForUser($user, false) ?? $connections->first());
        $effectiveConnectionId = $connectionId ?? $activeConnection?->id;

        $latestQuery = $this->analytics->latestBalancesQuery($effectiveConnectionId);
        if (! $effectiveConnectionId) {
            $latestQuery->whereIn('binance_connection_id', $connectionIds);
        }
        if ($search !== '') {
            $latestQuery->whereHas('asset', fn ($q) => $q->where('symbol', 'like', "%{$search}%"));
        }

        $latestBalances = $latestQuery->paginate(25)->withQueryString();
        $assets = Asset::query()->orderBy('symbol')->get();

        $usdtRow = AccountBalance::query()
            ->with('asset')
            ->whereIn('binance_connection_id', $connectionIds)
            ->when($activeConnection, fn ($q) => $q->where('binance_connection_id', $activeConnection->id))
            ->whereHas('asset', fn ($q) => $q->where('symbol', 'USDT'))
            ->latest('id')
            ->first();

        $usdtSummary = [
            'free' => (string) ($usdtRow?->free_balance ?? '0.00000000'),
            'locked' => (string) ($usdtRow?->locked_balance ?? '0.00000000'),
            'total' => (string) ($usdtRow?->total_balance ?? '0.00000000'),
            'snapshot_at' => $usdtRow?->snapshot_at,
        ];

        $walletBreakdown = [];
        if ($activeConnection) {
            $rawBreakdown = Setting::getValue("wallet_breakdown_{$activeConnection->id}");
            if (is_string($rawBreakdown) && $rawBreakdown !== '') {
                $decoded = json_decode($rawBreakdown, true);
                if (is_array($decoded)) {
                    $walletBreakdown = $decoded;
                }
            }
        }

        $lastBalancesSync = SyncLog::query()
            ->where('module', 'balances')
            ->when($activeConnection, fn ($q) => $q->where('binance_connection_id', $activeConnection->id))
            ->latest('id')
            ->first();

        $history = AccountBalance::query()
            ->with(['asset', 'binanceConnection'])
            ->whereIn('binance_connection_id', $connectionIds)
            ->when($connectionId, fn ($q) => $q->where('binance_connection_id', $connectionId))
            ->when($request->input('asset'), fn ($q, $sym) => $q->whereHas('asset', fn ($aq) => $aq->where('symbol', strtoupper($sym))))
            ->latest('snapshot_at')
            ->latest('id')
            ->limit(30)
            ->get();

        return view('admin.balances.index', [
            'balances' => $latestBalances,
            'history' => $history,
            'connections' => $connections,
            'activeConnection' => $activeConnection,
            'assets' => $assets,
            'usdtSummary' => $usdtSummary,
            'walletBreakdown' => $walletBreakdown,
            'lastBalancesSync' => $lastBalancesSync,
        ]);
    }

    public function syncNow(Request $request): RedirectResponse
    {
        $connection = BinanceConnection::resolveForUser($request->user(), true);

        if (! $connection) {
            return redirect()
                ->route('admin.balances.index')
                ->with('error', 'No existe una conexión Binance configurada en el sistema.');
        }

        if (! $connection->enabled) {
            return redirect()
                ->route('admin.balances.index')
                ->with('error', 'La conexión Binance está deshabilitada. Habilítala en Configuración API antes de sincronizar.');
        }

        if (! $connection->hasCredentials()) {
            return redirect()
                ->route('admin.balances.index')
                ->with('error', 'No hay credenciales API Key y API Secret configuradas para consultar /api/v3/account.');
        }

        $syncLog = $this->syncService->syncModule($connection, 'balances');

        SystemLog::record(
            'sync_spot_balances',
            'balances',
            $syncLog->status === SyncLog::STATUS_SUCCESS
                ? "Balances Spot sincronizados: {$syncLog->records_found} activo(s) registrado(s)."
                : "Error al sincronizar balances Spot: {$syncLog->error_message}",
            $request
        );

        if ($syncLog->status !== SyncLog::STATUS_SUCCESS) {
            return redirect()
                ->route('admin.balances.index')
                ->with('error', $syncLog->error_message ?: 'No se pudieron consultar los balances en Binance API.');
        }

        $usdtRow = AccountBalance::query()
            ->where('binance_connection_id', $connection->id)
            ->whereHas('asset', fn ($q) => $q->where('symbol', 'USDT'))
            ->latest('id')
            ->first();

        $free = number_format((float) ($usdtRow?->free_balance ?? 0), 8, '.', '');
        $locked = number_format((float) ($usdtRow?->locked_balance ?? 0), 8, '.', '');
        $total = number_format((float) ($usdtRow?->total_balance ?? 0), 8, '.', '');

        return redirect()
            ->route('admin.balances.index')
            ->with('success', "Saldos Spot actualizados desde GET /api/v3/account · USDT Disponible (free): {$free} · Bloqueado (locked): {$locked} · Total: {$total}.");
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $connectionId = $request->integer('connection_id') ?: null;
        $rows = $this->analytics->latestBalancesQuery($connectionId)->get()->map(fn (AccountBalance $b) => [
            $b->binanceConnection?->name,
            $b->asset?->symbol,
            (float) $b->free_balance,
            (float) $b->locked_balance,
            (float) $b->total_balance,
            $b->snapshot_at?->format('Y-m-d H:i:s'),
        ]);

        return $this->exportService->streamCsv(
            'binance_balances_'.now()->format('Ymd_His').'.csv',
            ['Conexión', 'Activo', 'Disponible', 'Bloqueado', 'Total', 'Instantánea'],
            $rows
        );
    }
}
