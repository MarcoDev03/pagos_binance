<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountBalance;
use App\Models\Asset;
use App\Models\BinanceConnection;
use App\Services\Admin\DashboardAnalyticsService;
use App\Services\Admin\ExportService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BalanceController extends Controller
{
    public function __construct(
        private readonly DashboardAnalyticsService $analytics,
        private readonly ExportService $exportService,
    ) {}

    public function index(Request $request): View
    {
        $connectionId = $request->integer('connection_id') ?: null;
        $search = trim((string) $request->input('search', ''));

        $latestQuery = $this->analytics->latestBalancesQuery($connectionId);
        if ($search !== '') {
            $latestQuery->whereHas('asset', fn ($q) => $q->where('symbol', 'like', "%{$search}%"));
        }

        $latestBalances = $latestQuery->paginate(25)->withQueryString();
        $connections = BinanceConnection::query()->orderBy('id')->get();
        $assets = Asset::query()->orderBy('symbol')->get();

        $history = AccountBalance::query()
            ->with(['asset', 'binanceConnection'])
            ->when($connectionId, fn ($q) => $q->where('binance_connection_id', $connectionId))
            ->when($request->input('asset'), fn ($q, $sym) => $q->whereHas('asset', fn ($aq) => $aq->where('symbol', strtoupper($sym))))
            ->latest('snapshot_at')
            ->limit(30)
            ->get();

        return view('admin.balances.index', [
            'balances' => $latestBalances,
            'history' => $history,
            'connections' => $connections,
            'assets' => $assets,
        ]);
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
