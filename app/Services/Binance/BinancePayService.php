<?php

namespace App\Services\Binance;

use App\Models\Asset;
use App\Models\BinanceConnection;
use App\Models\PayOrder;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class BinancePayService
{
    public function __construct(
        private readonly BinanceApiService $api,
    ) {}

    /**
     * Sincroniza historial de Binance Pay mediante el endpoint oficial GET /sapi/v1/pay/transactions
     * y actualiza órdenes Merchant pendientes si existen credenciales de Pay Merchant.
     */
    public function sync(BinanceConnection $connection, ?Carbon $start = null, ?Carbon $end = null): array
    {
        $stats = ['found' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0];

        if ($connection->hasCredentials() && ! $this->api->isTestnet($connection)) {
            $params = ['limit' => 100];
            if ($start) {
                $params['startTime'] = $start->getTimestampMs();
            }
            if ($end) {
                $params['endTime'] = $end->getTimestampMs();
            }

            $response = $this->api->signedGet($connection, '/sapi/v1/pay/transactions', $params);
            $items = $response['data'] ?? [];

            if (is_array($items)) {
                foreach ($items as $item) {
                    $stats['found']++;
                    $result = $this->upsertSapiPayTransaction($connection, $item);
                    $stats[$result]++;
                }
            }
        } elseif ($this->api->isTestnet($connection) && ! $connection->hasPayMerchantCredentials()) {
            throw new BinanceApiException(
                'El endpoint GET /sapi/v1/pay/transactions solo está disponible en entorno Production. Para consultar órdenes Merchant usa POST /binancepay/openapi/v2/order/query con credenciales Binance Pay.',
                null,
                400,
                '/sapi/v1/pay/transactions'
            );
        }

        // Refrescar órdenes Merchant Pay pendientes si existen credenciales Merchant (HMAC-SHA512)
        if ($connection->hasPayMerchantCredentials()) {
            $pendingPayOrders = PayOrder::query()
                ->whereHas('transaction', fn ($q) => $q->where('binance_connection_id', $connection->id))
                ->whereIn('order_status', ['INITIAL', 'PENDING'])
                ->where(function ($q) {
                    $q->whereNotNull('merchant_trade_no')->orWhereNotNull('prepay_id');
                })
                ->limit(25)
                ->get();

            foreach ($pendingPayOrders as $payOrder) {
                $stats['found']++;
                $res = $this->queryAndSyncMerchantOrder(
                    $connection,
                    $payOrder->merchant_trade_no,
                    $payOrder->prepay_id
                );
                if ($res['synced']) {
                    $stats[$res['action']]++;
                } else {
                    $stats['skipped']++;
                }
            }
        }

        return $stats;
    }

    /**
     * Consulta una orden específica mediante la API oficial Merchant OpenAPI:
     * POST /binancepay/openapi/v2/order/query (HMAC-SHA512).
     */
    public function queryAndSyncMerchantOrder(
        BinanceConnection $connection,
        ?string $merchantTradeNo = null,
        ?string $prepayId = null
    ): array {
        $payload = array_filter([
            'merchantTradeNo' => $merchantTradeNo,
            'prepayId' => $prepayId,
        ], static fn ($v) => ! empty($v));

        if (empty($payload)) {
            throw new BinanceApiException('Debes indicar merchantTradeNo o prepayId para consultar la orden de Binance Pay.');
        }

        $response = $this->api->payMerchantPost($connection, '/binancepay/openapi/v2/order/query', $payload);
        $data = $response['data'] ?? null;

        if (! is_array($data)) {
            return ['synced' => false, 'action' => 'skipped', 'data' => $response];
        }

        $action = $this->upsertMerchantOrder($connection, $data);

        return ['synced' => true, 'action' => $action, 'data' => $data];
    }

    private function upsertSapiPayTransaction(BinanceConnection $connection, array $item): string
    {
        $externalId = (string) ($item['transactionId'] ?? $item['orderId'] ?? '');
        if ($externalId === '') {
            return 'skipped';
        }

        $currency = strtoupper((string) ($item['currency'] ?? 'USDT'));
        $rawAmount = (string) ($item['amount'] ?? '0');
        $numericAmount = abs((float) $rawAmount);
        $direction = ((float) $rawAmount) < 0 || strtoupper((string) ($item['orderType'] ?? '')) === 'PAY' ? 'OUT' : 'IN';
        $orderType = strtoupper((string) ($item['orderType'] ?? 'PAY'));
        $txTimeMs = $item['transactionTime'] ?? null;
        $txDate = $txTimeMs ? Carbon::createFromTimestampMs((int) $txTimeMs) : now();

        $productName = $item['note']
            ?? ($item['goodsInfo']['goodsName'] ?? null)
            ?? ($item['receiverInfo']['name'] ?? ($item['payerInfo']['name'] ?? null));

        return DB::transaction(function () use ($connection, $item, $externalId, $currency, $numericAmount, $direction, $orderType, $txDate, $productName) {
            $asset = $this->resolveAsset($currency);

            $existing = Transaction::query()
                ->where('binance_connection_id', $connection->id)
                ->where('module', Transaction::MODULE_PAY)
                ->where('external_id', $externalId)
                ->first();

            $transactionData = [
                'asset_id' => $asset->id,
                'order_number' => (string) ($item['orderId'] ?? $externalId),
                'transaction_type' => 'PAY_'.$orderType,
                'direction' => $direction,
                'amount' => number_format($numericAmount, 8, '.', ''),
                'price' => null,
                'total' => number_format($numericAmount, 8, '.', ''),
                'fiat_currency' => null,
                'fiat_amount' => null,
                'fee' => '0.00000000',
                'status' => Transaction::STATUS_COMPLETED,
                'transaction_date' => $txDate,
                'completed_at' => $txDate,
                'raw_data' => $item,
            ];

            if ($existing) {
                $existing->update($transactionData);
                $transaction = $existing;
                $action = 'updated';
            } else {
                $transaction = Transaction::query()->create(array_merge($transactionData, [
                    'binance_connection_id' => $connection->id,
                    'module' => Transaction::MODULE_PAY,
                    'external_id' => $externalId,
                ]));
                $action = 'inserted';
            }

            PayOrder::query()->updateOrCreate(
                ['transaction_id' => $transaction->id],
                [
                    'merchant_trade_no' => isset($item['orderId']) ? (string) $item['orderId'] : null,
                    'prepay_id' => isset($item['prepayId']) ? (string) $item['prepayId'] : null,
                    'transaction_id_external' => $externalId,
                    'product_name' => $productName ? mb_substr((string) $productName, 0, 255) : null,
                    'currency' => $currency,
                    'amount' => number_format($numericAmount, 8, '.', ''),
                    'order_status' => 'PAID',
                    'paid_at' => $txDate,
                ]
            );

            return $action;
        });
    }

    private function upsertMerchantOrder(BinanceConnection $connection, array $data): string
    {
        $merchantTradeNo = (string) ($data['merchantTradeNo'] ?? '');
        $prepayId = (string) ($data['prepayId'] ?? '');
        $extTxId = (string) ($data['transactionId'] ?? '');
        $externalId = $extTxId !== '' ? $extTxId : ($prepayId !== '' ? $prepayId : $merchantTradeNo);

        if ($externalId === '') {
            return 'skipped';
        }

        $currency = strtoupper((string) ($data['currency'] ?? 'USDT'));
        $amount = (float) ($data['orderAmount'] ?? $data['totalFee'] ?? 0);
        $rawStatus = strtoupper((string) ($data['status'] ?? 'INITIAL'));
        $normalizedStatus = $this->normalizeMerchantStatus($rawStatus);

        $createTime = ! empty($data['createTime']) ? Carbon::createFromTimestampMs((int) $data['createTime']) : now();
        $paidAt = ! empty($data['transactTime']) ? Carbon::createFromTimestampMs((int) $data['transactTime']) : ($normalizedStatus === Transaction::STATUS_COMPLETED ? $createTime : null);

        return DB::transaction(function () use ($connection, $data, $externalId, $merchantTradeNo, $prepayId, $extTxId, $currency, $amount, $rawStatus, $normalizedStatus, $createTime, $paidAt) {
            $asset = $this->resolveAsset($currency);

            $existing = Transaction::query()
                ->where('binance_connection_id', $connection->id)
                ->where('module', Transaction::MODULE_PAY)
                ->where('external_id', $externalId)
                ->first();

            $payload = [
                'asset_id' => $asset->id,
                'order_number' => $merchantTradeNo !== '' ? $merchantTradeNo : $prepayId,
                'transaction_type' => 'PAY_MERCHANT',
                'direction' => 'IN',
                'amount' => number_format($amount, 8, '.', ''),
                'price' => null,
                'total' => number_format($amount, 8, '.', ''),
                'fee' => '0.00000000',
                'status' => $normalizedStatus,
                'transaction_date' => $createTime,
                'completed_at' => $paidAt,
                'raw_data' => $data,
            ];

            if ($existing) {
                $existing->update($payload);
                $transaction = $existing;
                $action = 'updated';
            } else {
                $transaction = Transaction::query()->create(array_merge($payload, [
                    'binance_connection_id' => $connection->id,
                    'module' => Transaction::MODULE_PAY,
                    'external_id' => $externalId,
                ]));
                $action = 'inserted';
            }

            PayOrder::query()->updateOrCreate(
                ['transaction_id' => $transaction->id],
                [
                    'merchant_trade_no' => $merchantTradeNo ?: null,
                    'prepay_id' => $prepayId ?: null,
                    'transaction_id_external' => $extTxId ?: null,
                    'product_name' => $data['productName'] ?? ($data['goods']['goodsName'] ?? null),
                    'currency' => $currency,
                    'amount' => number_format($amount, 8, '.', ''),
                    'order_status' => $rawStatus,
                    'paid_at' => $paidAt,
                ]
            );

            return $action;
        });
    }

    private function normalizeMerchantStatus(string $status): string
    {
        return match ($status) {
            'PAID' => Transaction::STATUS_COMPLETED,
            'CANCELED', 'CANCELLED', 'EXPIRED' => Transaction::STATUS_CANCELLED,
            'ERROR' => Transaction::STATUS_FAILED,
            default => Transaction::STATUS_PENDING,
        };
    }

    private function resolveAsset(string $symbol): Asset
    {
        return Asset::query()->firstOrCreate(
            ['symbol' => strtoupper($symbol)],
            ['name' => strtoupper($symbol), 'precision' => 8, 'is_active' => true]
        );
    }
}
