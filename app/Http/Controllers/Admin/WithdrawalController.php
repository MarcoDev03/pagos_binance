<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BinanceConnection;
use App\Models\Transaction;
use App\Models\WalletMovement;
use App\Services\Admin\ExportService;
use App\Services\Admin\TransactionFilterService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WithdrawalController extends Controller
{
    public function __construct(
        private readonly TransactionFilterService $filterService,
        private readonly ExportService $exportService,
    ) {}

    public function index(Request $request): View
    {
        $connection = BinanceConnection::query()->where('enabled', true)->first() ?? BinanceConnection::query()->first();

        $query = Transaction::query()
            ->with(['asset', 'walletMovement', 'binanceConnection'])
            ->where('module', Transaction::MODULE_WALLET)
            ->where('transaction_type', WalletMovement::TYPE_WITHDRAWAL);

        $this->filterService->apply($query, $request);

        return view('admin.withdrawals.index', [
            'transactions' => $query->paginate(20)->withQueryString(),
            'connection' => $connection,
            'filterOptions' => $this->filterService->filterOptions(),
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $query = Transaction::query()
            ->with(['asset', 'walletMovement'])
            ->where('module', Transaction::MODULE_WALLET)
            ->where('transaction_type', WalletMovement::TYPE_WITHDRAWAL);

        $this->filterService->apply($query, $request);

        $rows = $query->get()->map(fn (Transaction $t) => [
            $t->external_id,
            $t->walletMovement?->coin ?? $t->asset?->symbol,
            $t->amount,
            $t->fee,
            $t->walletMovement?->network,
            $t->walletMovement?->address,
            $t->walletMovement?->txid,
            $t->walletMovement?->movement_status ?? $t->status,
            $t->transaction_date?->format('Y-m-d H:i:s'),
        ]);

        return $this->exportService->streamCsv(
            'binance_withdrawals_'.now()->format('Ymd_His').'.csv',
            ['ID', 'Moneda', 'Importe', 'Comisión', 'Red', 'Dirección', 'TXID', 'Estado', 'Fecha'],
            $rows
        );
    }
}
