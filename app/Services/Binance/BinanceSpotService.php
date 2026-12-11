<?php

namespace App\Services\Binance;

use App\Models\AccountBalance;
use App\Models\Asset;
use App\Models\BinanceConnection;
use App\Models\Setting;
use App\Models\SpotOrder;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class BinanceSpotService
{
    public function __construct(
        private readonly BinanceApiService $api,
    ) {}

    /**
     * Sincroniza balances actuales de la cuenta Spot mediante GET /api/v3/account
     * (calculando total = free + locked con precisión exacta de 8 decimales) y registra
     * el desglose informativo por billeteras vía GET /sapi/v1/asset/wallet/balance.
     */
    public function syncBalances(BinanceConnection $connection): array
    {
        $account = $this->api->signedGet($connection, '/api/v3/account');
        $balances = $account['balances'] ?? [];
        $snapshotAt = now();
        $stats = ['found' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0];

        foreach ($balances as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $symbol = strtoupper(trim((string) ($entry['asset'] ?? '')));
            if ($symbol === '') {
                $stats['skipped']++;
                continue;
            }

            $rawFree = is_numeric($entry['free'] ?? null) ? (string) $entry['free'] : '0';
            $rawLocked = is_numeric($entry['locked'] ?? null) ? (string) $entry['locked'] : '0';

            $free = bcadd($rawFree, '0', 8);
            $locked = bcadd($rawLocked, '0', 8);
            $total = bcadd($free, $locked, 8);

            // Registrar todos los activos con saldo > 0 y siempre mantener actualizado USDT aunque sea 0
            if (bccomp($total, '0', 8) <= 0 && $symbol !== 'USDT') {
                continue;
            }

            $stats['found']++;

            $asset = Asset::query()->firstOrCreate(
                ['symbol' => $symbol],
                ['name' => $symbol, 'precision' => 8, 'is_active' => true]
            );

            AccountBalance::query()->create([
                'binance_connection_id' => $connection->id,
                'asset_id' => $asset->id,
                'free_balance' => $free,
                'locked_balance' => $locked,
                'total_balance' => $total,
                'snapshot_at' => $snapshotAt,
            ]);

            $stats['inserted']++;
        }

        // Consultar desglose oficial entre Spot / Funding / Earn / Margin / Futures cuando esté disponible en Production
        $walletBreakdown = $this->fetchWalletBalancesBreakdown($connection);
        if ($walletBreakdown !== null) {
            Setting::setValue(
                "wallet_breakdown_{$connection->id}",
                json_encode($walletBreakdown, JSON_UNESCAPED_UNICODE),
                'Último desglose por billeteras de Binance (/sapi/v1/asset/wallet/balance)'
            );
        }

        return $stats;
    }

    /**
     * Consulta opcional de solo lectura sobre distribución por billeteras (Spot, Funding, Margin, Earn, Futures).
     *
     * @return array<int, array<string, mixed>>|null
     */
    public function fetchWalletBalancesBreakdown(BinanceConnection $connection): ?array
    {
        if ($this->api->isTestnet($connection) || ! $connection->hasCredentials()) {
            return null;
        }

        try {
            $rows = $this->api->signedGet($connection, '/sapi/v1/asset/wallet/balance', [
                'quoteAsset' => 'USDT',
            ]);

            if (! is_array($rows) || array_is_list($rows) === false) {
                return null;
            }

            return array_values(array_map(static function (array $row): array {
                return [
                    'walletName' => (string) ($row['walletName'] ?? 'Unknown'),
                    'balance' => is_numeric($row['balance'] ?? null) ? (string) $row['balance'] : '0',
                    'activate' => (bool) ($row['activate'] ?? false),
                ];
            }, array_filter($rows, 'is_array')));
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Sincroniza órdenes y trades Spot por símbolo mediante /api/v3/allOrders y /api/v3/myTrades.
     * Nota oficial: Binance Spot exige el parámetro obligatorio `symbol`.
     */
    public function syncOrdersAndTrades(
        BinanceConnection $connection,
        ?Carbon $start = null,
        ?Carbon $end = null,
        ?array $symbols = null
    ): array {
        $stats = ['found' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0];
        $targetSymbols = $symbols ?? $this->resolveConfiguredSymbols();

        foreach ($targetSymbols as $symbol) {
            $symbol = strtoupper(trim((string) $symbol));
            if ($symbol === '') {
                continue;
            }

            $params = [
                'symbol' => $symbol,
                'limit' => 500,
            ];
            if ($start) {
                $params['startTime'] = $start->getTimestampMs();
            }
            if ($end) {
                $params['endTime'] = $end->getTimestampMs();
            }

            try {
                $orders = $this->api->signedGet($connection, '/api/v3/allOrders', $params);
                $trades = $this->api->signedGet($connection, '/api/v3/myTrades', $params);
            } catch (BinanceApiException $e) {
                // Si un símbolo configurado no es válido en ese entorno (ej. Testnet vs Production), omitirlo y continuar
                if ($e->binanceCode === -1121) {
                    continue;
                }
                throw $e;
            }

            $commissionByOrderId = [];
            if (is_array($trades)) {
                foreach ($trades as $trade) {
                    $oid = (string) ($trade['orderId'] ?? '');
                    if ($oid !== '') {
                        $commissionByOrderId[$oid] = ($commissionByOrderId[$oid] ?? 0.0) + (float) ($trade['commission'] ?? 0);
                    }
                }
            }

            if (is_array($orders)) {
                foreach ($orders as $order) {
                    $stats['found']++;
                    $oid = (string) ($order['orderId'] ?? '');
                    $commission = $commissionByOrderId[$oid] ?? 0.0;
                    $action = $this->upsertSpotOrder($connection, $order, $commission);
                    $stats[$action]++;
                }
            }

            usleep(120_000);
        }

        return $stats;
    }

    public function resolveConfiguredSymbols(): array
    {
        $raw = Setting::getValue('spot_symbols');
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && count($decoded) > 0) {
                return $decoded;
            }

            return array_values(array_filter(array_map('trim', explode(',', $raw))));
        }

        return config('binance.default_spot_symbols', ['BTCUSDT', 'ETHUSDT', 'BNBUSDT']);
    }

    private function upsertSpotOrder(BinanceConnection $connection, array $order, float $commission): string
    {
        $orderId = (string) ($order['orderId'] ?? '');
        $symbol = strtoupper((string) ($order['symbol'] ?? ''));

        if ($orderId === '' || $symbol === '') {
            return 'skipped';
        }

        $externalId = $symbol.'_'.$orderId;
        $side = strtoupper((string) ($order['side'] ?? 'BUY'));
        $orderType = strtoupper((string) ($order['type'] ?? 'LIMIT'));
        $origQty = (float) ($order['origQty'] ?? 0);
        $executedQty = (float) ($order['executedQty'] ?? 0);
        $quoteQty = (float) ($order['cummulativeQuoteQty'] ?? 0);
        $price = (float) ($order['price'] ?? 0);

        if ($price <= 0 && $executedQty > 0 && $quoteQty > 0) {
            $price = $quoteQty / $executedQty;
        }

        $total = $quoteQty > 0 ? $quoteQty : ($price * $executedQty);
        $rawStatus = strtoupper((string) ($order['status'] ?? 'NEW'));
        $normalizedStatus = $this->normalizeStatus($rawStatus);

        $appTz = config('app.timezone', 'America/La_Paz');
        $orderTime = ! empty($order['time'])
            ? Carbon::createFromTimestampMsUTC((int) $order['time'])->setTimezone($appTz)
            : now();
        $updateTime = ! empty($order['updateTime'])
            ? Carbon::createFromTimestampMsUTC((int) $order['updateTime'])->setTimezone($appTz)
            : $orderTime;

        $baseAssetSymbol = $this->extractBaseAsset($symbol);

        return DB::transaction(function () use (
            $connection,
            $order,
            $externalId,
            $orderId,
            $symbol,
            $baseAssetSymbol,
            $side,
            $orderType,
            $price,
            $origQty,
            $executedQty,
            $total,
            $commission,
            $rawStatus,
            $normalizedStatus,
            $orderTime,
            $updateTime
        ) {
            $asset = Asset::query()->firstOrCreate(
                ['symbol' => $baseAssetSymbol],
                ['name' => $baseAssetSymbol, 'precision' => 8, 'is_active' => true]
            );

            $existing = Transaction::query()
                ->where('binance_connection_id', $connection->id)
                ->where('module', Transaction::MODULE_SPOT)
                ->where('external_id', $externalId)
                ->first();

            $payload = [
                'asset_id' => $asset->id,
                'order_number' => $orderId,
                'transaction_type' => 'SPOT_'.$side,
                'direction' => $side === 'BUY' ? 'IN' : 'OUT',
                'amount' => number_format($executedQty > 0 ? $executedQty : $origQty, 8, '.', ''),
                'price' => number_format($price, 8, '.', ''),
                'total' => number_format($total, 8, '.', ''),
                'fee' => number_format($commission, 8, '.', ''),
                'status' => $normalizedStatus,
                'transaction_date' => $orderTime,
                'completed_at' => $normalizedStatus === Transaction::STATUS_COMPLETED ? $updateTime : null,
                'raw_data' => $order,
            ];

            if ($existing) {
                $existing->update($payload);
                $transaction = $existing;
                $action = 'updated';
            } else {
                $transaction = Transaction::query()->create(array_merge($payload, [
                    'binance_connection_id' => $connection->id,
                    'module' => Transaction::MODULE_SPOT,
                    'external_id' => $externalId,
                ]));
                $action = 'inserted';
            }

            SpotOrder::query()->updateOrCreate(
                ['transaction_id' => $transaction->id],
                [
                    'symbol' => $symbol,
                    'order_id_external' => $orderId,
                    'order_type' => $orderType,
                    'side' => $side,
                    'price' => number_format($price, 8, '.', ''),
                    'quantity' => number_format($origQty, 8, '.', ''),
                    'executed_quantity' => number_format($executedQty, 8, '.', ''),
                    'commission' => number_format($commission, 8, '.', ''),
                    'order_status' => $rawStatus,
                    'order_time' => $orderTime,
                ]
            );

            return $action;
        });
    }

    private function extractBaseAsset(string $symbol): string
    {
        foreach (['USDT', 'USDC', 'FDUSD', 'BUSD', 'BTC', 'ETH', 'BNB', 'EUR', 'TRY'] as $quote) {
            if (str_ends_with($symbol, $quote) && strlen($symbol) > strlen($quote)) {
                return substr($symbol, 0, -strlen($quote));
            }
        }

        return $symbol;
    }

    private function normalizeStatus(string $status): string
    {
        return match ($status) {
            'FILLED' => Transaction::STATUS_COMPLETED,
            'CANCELED', 'CANCELLED', 'EXPIRED', 'EXPIRED_IN_MATCH' => Transaction::STATUS_CANCELLED,
            'REJECTED' => Transaction::STATUS_FAILED,
            default => Transaction::STATUS_PENDING,
        };
    }
}
