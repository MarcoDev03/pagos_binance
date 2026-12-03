<?php

namespace App\Services\Admin;

use App\Models\Asset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class TransactionFilterService
{
    /**
     * Aplica búsqueda, fechas, estado, activo, tipo de movimiento y ordenamiento real en SQL.
     */
    public function apply(Builder $query, Request $request, array $allowedSorts = ['transaction_date', 'amount', 'status', 'module', 'created_at']): Builder
    {
        $query->search($request->input('search'))
            ->module($request->input('module'))
            ->status($request->input('status'))
            ->transactionType($request->input('transaction_type'))
            ->assetSymbol($request->input('asset'))
            ->dateBetween($request->input('date_from'), $request->input('date_to'));

        $sort = (string) $request->input('sort', 'transaction_date');
        $dir = strtolower((string) $request->input('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        if (! in_array($sort, $allowedSorts, true)) {
            $sort = 'transaction_date';
        }

        return $query->orderBy($sort, $dir)->orderByDesc('id');
    }

    public function filterOptions(): array
    {
        return [
            'assets' => Asset::query()->orderBy('symbol')->pluck('symbol'),
            'statuses' => ['COMPLETED', 'PENDING', 'CANCELLED', 'FAILED'],
            'modules' => [
                'pay' => 'Binance Pay',
                'p2p' => 'P2P',
                'spot' => 'Spot',
                'wallet' => 'Wallet',
            ],
            'types' => [
                'PAY_PAY',
                'PAY_INCOME',
                'PAY_MERCHANT',
                'P2P_BUY',
                'P2P_SELL',
                'SPOT_BUY',
                'SPOT_SELL',
                'DEPOSIT',
                'WITHDRAWAL',
                'TRANSFER',
            ],
        ];
    }
}
