<?php

namespace App\Services\Binance;

use App\Models\Asset;
use App\Models\BinanceConnection;
use App\Models\P2POrder;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class BinanceP2PService
{
    public function __construct(
        private readonly BinanceApiService $api,
    ) {}

    /**
     * Sincroniza historial P2P (BUY y SELL) mediante GET /sapi/v1/c2c/orderMatch/listUserOrderHistory.
     * Respeta el límite oficial de 30 días por ventana y máximo 6 meses de antigüedad.
     */
    public function sync(BinanceConnection $connection, ?Carbon $start = null, ?Carbon $end = null): array
    {
        $stats = ['found' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0];

        $effectiveEnd = ($end ?? now())->copy();
        $minAllowedStart = now()->subMonths(6)->addMinutes(5);
        $effectiveStart = ($start ?? now()->subDays(30))->copy();

        if ($effectiveStart->lt($minAllowedStart)) {
            $effectiveStart = $minAllowedStart;
        }

        // Dividir en bloques de máximo 29 días (límite oficial: 30 días por consulta)
        $cursor = $effectiveStart->copy();
        while ($cursor->lt($effectiveEnd)) {
            $windowEnd = $cursor->copy()->addDays(29);
            if ($windowEnd->gt($effectiveEnd)) {
                $windowEnd = $effectiveEnd->copy();
            }

            foreach (['BUY', 'SELL'] as $tradeType) {
                $page = 1;
                $rows = 100;

                do {
                    $response = $this->api->signedGet($connection, '/sapi/v1/c2c/orderMatch/listUserOrderHistory', [
                        'tradeType' => $tradeType,
                        'startTimestamp' => $cursor->getTimestampMs(),
                        'endTimestamp' => $windowEnd->getTimestampMs(),
                        'page' => $page,
                        'rows' => $rows,
                    ]);

                    $items = $response['data'] ?? [];
                    $count = is_array($items) ? count($items) : 0;

                    foreach ($items as $item) {
                        $stats['found']++;
                        $action = $this->upsertP2POrder($connection, $item);
                        $stats[$action]++;
                    }

                    $page++;
                    usleep(120_000);
                } while ($count === $rows && $page <= 50);
            }

            $cursor = $windowEnd->copy()->addSecond();
        }

        return $stats;
    }

    private function upsertP2POrder(BinanceConnection $connection, array $item): string
    {
        $orderNumber = (string) ($item['orderNumber'] ?? '');
        if ($orderNumber === '') {
            return 'skipped';
        }

        $tradeType = strtoupper((string) ($item['tradeType'] ?? 'BUY'));
        $assetSymbol = strtoupper((string) ($item['asset'] ?? 'USDT'));
        $fiat = strtoupper((string) ($item['fiat'] ?? 'USD'));
        $amount = (float) ($item['amount'] ?? 0);
        $unitPrice = (float) ($item['unitPrice'] ?? 0);
        $totalPrice = (float) ($item['totalPrice'] ?? ($amount * $unitPrice));
        $commission = (float) ($item['commission'] ?? 0);
        $rawStatus = strtoupper((string) ($item['orderStatus'] ?? 'TRADING'));
        $normalizedStatus = $this->normalizeStatus($rawStatus);

        $appTz = config('app.timezone', 'America/La_Paz');
        $createdExt = ! empty($item['createTime'])
            ? Carbon::createFromTimestampMsUTC((int) $item['createTime'])->setTimezone($appTz)
            : now();
        $completedExt = $normalizedStatus === Transaction::STATUS_COMPLETED
            ? (! empty($item['updateTime'])
                ? Carbon::createFromTimestampMsUTC((int) $item['updateTime'])->setTimezone($appTz)
                : $createdExt)
            : null;

        $paymentMethod = $item['payMethodName']
            ?? ($item['paymentMethod'] ?? ($item['tradeMethodName'] ?? null));

        $counterparty = $item['counterPartNickName']
            ?? ($item['takerNickname'] ?? ($item['makerNickname'] ?? null));

        return DB::transaction(function () use (
            $connection,
            $item,
            $orderNumber,
            $tradeType,
            $assetSymbol,
            $fiat,
            $amount,
            $unitPrice,
            $totalPrice,
            $commission,
            $rawStatus,
            $normalizedStatus,
            $createdExt,
            $completedExt,
            $paymentMethod,
            $counterparty
        ) {
            $asset = Asset::query()->firstOrCreate(
                ['symbol' => $assetSymbol],
                ['name' => $assetSymbol, 'precision' => 8, 'is_active' => true]
            );

            $existing = Transaction::query()
                ->where('binance_connection_id', $connection->id)
                ->where('module', Transaction::MODULE_P2P)
                ->where('external_id', $orderNumber)
                ->first();

            $payload = [
                'asset_id' => $asset->id,
                'order_number' => $orderNumber,
                'transaction_type' => 'P2P_'.$tradeType,
                'direction' => $tradeType === 'BUY' ? 'IN' : 'OUT',
                'amount' => number_format($amount, 8, '.', ''),
                'price' => number_format($unitPrice, 8, '.', ''),
                'total' => number_format($totalPrice, 8, '.', ''),
                'fiat_currency' => $fiat,
                'fiat_amount' => number_format($totalPrice, 8, '.', ''),
                'fee' => number_format($commission, 8, '.', ''),
                'status' => $normalizedStatus,
                'transaction_date' => $createdExt,
                'completed_at' => $completedExt,
                'raw_data' => $item,
            ];

            if ($existing) {
                $existing->update($payload);
                $transaction = $existing;
                $action = 'updated';
            } else {
                $transaction = Transaction::query()->create(array_merge($payload, [
                    'binance_connection_id' => $connection->id,
                    'module' => Transaction::MODULE_P2P,
                    'external_id' => $orderNumber,
                ]));
                $action = 'inserted';
            }

            P2POrder::query()->updateOrCreate(
                ['transaction_id' => $transaction->id],
                [
                    'order_number' => $orderNumber,
                    'trade_type' => $tradeType,
                    'asset' => $assetSymbol,
                    'fiat' => $fiat,
                    'amount' => number_format($amount, 8, '.', ''),
                    'unit_price' => number_format($unitPrice, 8, '.', ''),
                    'total_price' => number_format($totalPrice, 8, '.', ''),
                    'payment_method' => $paymentMethod ? mb_substr((string) $paymentMethod, 0, 128) : null,
                    'counterparty_reference' => $counterparty ? mb_substr((string) $counterparty, 0, 128) : null,
                    'order_status' => $rawStatus,
                    'created_at_external' => $createdExt,
                    'completed_at_external' => $completedExt,
                ]
            );

            return $action;
        });
    }

    private function normalizeStatus(string $status): string
    {
        return match ($status) {
            'COMPLETED' => Transaction::STATUS_COMPLETED,
            'CANCELLED', 'CANCELED', 'CANCELLED_BY_SYSTEM' => Transaction::STATUS_CANCELLED,
            'FAILED', 'EXPIRED' => Transaction::STATUS_FAILED,
            default => Transaction::STATUS_PENDING,
        };
    }
}
