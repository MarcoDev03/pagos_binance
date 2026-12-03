<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BinanceConnection;
use App\Models\Transaction;
use App\Models\WalletMovement;
use App\Services\Admin\DashboardAnalyticsService;
use App\Services\Admin\ExportService;
use App\Services\Admin\TransactionFilterService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WalletController extends Controller
{
    public function __construct(
        private readonly TransactionFilterService $filterService,
        private readonly ExportService $exportService,
        private readonly DashboardAnalyticsService $analytics,
    ) {}

    public function index(Request $request): View
    {
        $connection = BinanceConnection::query()->where('enabled', true)->first() ?? BinanceConnection::query()->first();

        $query = Transaction::query()
            ->with(['asset', 'walletMovement', 'binanceConnection'])
            ->where('module', Transaction::MODULE_WALLET);

        $this->filterService->apply($query, $request);

        $transactions = $query->paginate(20)->withQueryString();
        $balances = $this->analytics->latestBalancesQuery()->limit(12)->get();

        return view('admin.wallet.index', [
            'transactions' => $transactions,
            'balances' => $balances,
            'connection' => $connection,
            'filterOptions' => $this->filterService->filterOptions(),
        ]);
    }

    public function transfers(Request $request): View
    {
        $connection = BinanceConnection::query()->where('enabled', true)->first() ?? BinanceConnection::query()->first();

        $query = Transaction::query()
            ->with(['asset', 'walletMovement', 'binanceConnection'])
            ->where('module', Transaction::MODULE_WALLET)
            ->where('transaction_type', WalletMovement::TYPE_TRANSFER);

        $this->filterService->apply($query, $request);

        $transactions = $query->paginate(20)->withQueryString();

        return view('admin.wallet.transfers', [
            'transactions' => $transactions,
            'connection' => $connection,
            'filterOptions' => $this->filterService->filterOptions(),
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $query = Transaction::query()
            ->with(['asset', 'walletMovement'])
            ->where('module', Transaction::MODULE_WALLET);

        $this->filterService->apply($query, $request);

        $rows = $query->get()->map(fn (Transaction $t) => [
            $t->walletMovement?->movement_type ?? $t->transaction_type,
            $t->walletMovement?->coin ?? $t->asset?->symbol,
            $t->amount,
            $t->fee,
            $t->walletMovement?->network,
            $t->walletMovement?->address,
            $t->walletMovement?->txid,
            $t->walletMovement?->wallet_type,
            $t->walletMovement?->movement_status ?? $t->status,
            $t->transaction_date?->format('Y-m-d H:i:s'),
        ]);

        return $this->exportService->streamCsv(
            'binance_wallet_'.now()->format('Ymd_His').'.csv',
            ['Tipo', 'Activo', 'Cantidad', 'Comisión', 'Red', 'Dirección', 'TXID', 'Cuenta / Tipo', 'Estado', 'Fecha'],
            $rows
        );
    }
}
