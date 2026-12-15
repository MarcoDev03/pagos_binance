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
     * Sincroniza historial personal de Binance Pay mediante GET /sapi/v1/pay/transactions
     * (HMAC-SHA256) y conserva el refresco de órdenes Merchant si hay credenciales Merchant.
     */
    public function sync(BinanceConnection $connection, ?Carbon $start = null, ?Carbon $end = null): array
    {
        $stats = ['found' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0, 'external_ids' => []];

        if ($connection->hasCredentials() && ! $this->api->isTestnet($connection)) {
            $personalStats = $this->syncPersonalHistory($connection, $start, $end);
            foreach (['found', 'inserted', 'updated', 'skipped'] as $k) {
                $stats[$k] += $personalStats[$k];
            }
            $stats['external_ids'] = array_merge($stats['external_ids'], $personalStats['external_ids'] ?? []);
        } elseif ($this->api->isTestnet($connection) && ! $connection->hasPayMerchantCredentials()) {
            throw new BinanceApiException(
                'El endpoint GET /sapi/v1/pay/transactions solo está disponible en entorno Production según la documentación oficial de Binance; Spot Testnet no soporta /sapi/v1/*.',
                null,
                400,
                '/sapi/v1/pay/transactions'
            );
        } elseif (! $connection->hasCredentials() && ! $connection->hasPayMerchantCredentials()) {
            throw new BinanceApiException(
                'No hay API Key y API Secret configuradas para consultar el historial de Binance Pay.',
                null,
                null,
                '/sapi/v1/pay/transactions'
            );
        }

        // Mantener integración Merchant OpenAPI existente sin eliminarla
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
                    $liveExt = (string) ($res['data']['transactionId'] ?? $res['data']['prepayId'] ?? $res['data']['merchantTradeNo'] ?? '');
                    if ($liveExt !== '') {
                        $stats['external_ids'][] = $liveExt;
                    }
                } else {
                    $stats['skipped']++;
                }
            }
        }

        $stats['external_ids'] = array_values(array_unique(array_filter($stats['external_ids'])));

        return $stats;
    }

    /**
     * Consulta GET /sapi/v1/pay/transactions respetando el límite oficial de 90 días por ventana,
     * máximo 18 meses de histórico y límite de 100 registros por petición.
     */
    public function syncPersonalHistory(BinanceConnection $connection, ?Carbon $start = null, ?Carbon $end = null): array
    {
        $stats = ['found' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0, 'external_ids' => []];

        if ($start === null && $end === null) {
            $this->fetchPaginatedWindow($connection, null, null, $stats);

            return $stats;
        }

        $effectiveEnd = ($end ?? now())->copy();
        $minAllowedStart = now()->subMonths(18)->addMinutes(5);
        $effectiveStart = ($start ?? now()->subDays(89))->copy();

        if ($effectiveStart->lt($minAllowedStart)) {
            $effectiveStart = $minAllowedStart;
        }

        // Segmentar en ventanas de máximo 89 días (límite oficial: 90 días por consulta)
        $cursor = $effectiveStart->copy();
        while ($cursor->lt($effectiveEnd)) {
            $windowEnd = $cursor->copy()->addDays(89);
            if ($windowEnd->gt($effectiveEnd)) {
                $windowEnd = $effectiveEnd->copy();
            }

            $this->fetchPaginatedWindow($connection, $cursor, $windowEnd, $stats);
            $cursor = $windowEnd->copy()->addSecond();
        }

        return $stats;
    }

    private function fetchPaginatedWindow(
        BinanceConnection $connection,
        ?Carbon $windowStart,
        ?Carbon $windowEnd,
        array &$stats
    ): void {
        $currentEndMs = $windowEnd?->getTimestampMs();
        $startMs = $windowStart?->getTimestampMs();
        $iterations = 0;

        do {
            $iterations++;
            $params = ['limit' => 100];
            if ($startMs !== null) {
                $params['startTime'] = $startMs;
            }
            if ($currentEndMs !== null) {
                $params['endTime'] = $currentEndMs;
            }

            $response = $this->api->signedGet($connection, '/sapi/v1/pay/transactions', $params);
            $items = $response['data'] ?? [];
            $count = is_array($items) ? count($items) : 0;

            if ($count === 0) {
                break;
            }

            $oldestTimeMs = null;
            foreach ($items as $item) {
                $stats['found']++;
                $result = $this->upsertSapiPayTransaction($connection, $item);
                $stats[$result]++;

                $extId = (string) ($item['transactionId'] ?? $item['orderId'] ?? '');
                if ($extId !== '') {
                    $stats['external_ids'][] = $extId;
                }

                if (isset($item['transactionTime']) && is_numeric($item['transactionTime'])) {
                    $txMs = (int) $item['transactionTime'];
                    $oldestTimeMs = $oldestTimeMs === null ? $txMs : min($oldestTimeMs, $txMs);
                }
            }

            if ($count < 100 || $oldestTimeMs === null) {
                break;
            }

            $nextEndMs = $oldestTimeMs - 1;
            if ($startMs !== null && $nextEndMs <= $startMs) {
                break;
            }

            $currentEndMs = $nextEndMs;
            usleep(120_000);
        } while ($iterations < 20);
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
        $rawAmount = trim((string) ($item['amount'] ?? '0'));
        $isNegative = str_starts_with($rawAmount, '-');
        $unsignedRaw = ltrim($rawAmount, '+-');
        $decimalAmount = preg_match('/^\d+(?:\.\d+)?$/', $unsignedRaw)
            ? bcadd($unsignedRaw, '0', 8)
            : number_format(abs((float) $rawAmount), 8, '.', '');
        $direction = $isNegative ? 'OUT' : 'IN';
        $orderType = strtoupper((string) ($item['orderType'] ?? 'PAY'));
        $txTimeMs = $item['transactionTime'] ?? null;
        $txDate = $txTimeMs
            ? Carbon::createFromTimestampMsUTC((int) $txTimeMs)->setTimezone(config('app.timezone', 'America/La_Paz'))
            : now();

        $orderId = isset($item['orderId']) && $item['orderId'] !== '' ? (string) $item['orderId'] : null;
        $rawFee = trim((string) ($item['totalPaymentFee'] ?? '0'));
        $unsignedFee = ltrim($rawFee, '+-');
        $decimalFee = preg_match('/^\d+(?:\.\d+)?$/', $unsignedFee)
            ? bcadd($unsignedFee, '0', 8)
            : '0.00000000';

        [$payerName, $payerIdentifier] = $this->extractPartyInfo($item['payerInfo'] ?? null, $item['counterpartyId'] ?? null);
        [$receiverName, $receiverIdentifier] = $this->extractPartyInfo($item['receiverInfo'] ?? null);

        $note = $item['note'] ?? ($item['goodsInfo']['goodsName'] ?? null);
        $walletTypeLabel = $this->formatWalletType($item['walletType'] ?? null);
        $rawOrderStatus = isset($item['status']) ? strtoupper((string) $item['status']) : (isset($item['orderStatus']) ? strtoupper((string) $item['orderStatus']) : null);

        $extraInfo = array_filter([
            'payerInfo' => $item['payerInfo'] ?? null,
            'receiverInfo' => $item['receiverInfo'] ?? null,
            'fundsDetail' => $item['fundsDetail'] ?? null,
            'walletTypes' => $item['walletTypes'] ?? null,
            'goodsInfo' => $item['goodsInfo'] ?? null,
            'counterpartyId' => $item['counterpartyId'] ?? null,
        ], static fn ($v) => $v !== null && $v !== []);

        return DB::transaction(function () use (
            $connection,
            $item,
            $externalId,
            $orderId,
            $currency,
            $decimalAmount,
            $decimalFee,
            $direction,
            $orderType,
            $txDate,
            $payerName,
            $payerIdentifier,
            $receiverName,
            $receiverIdentifier,
            $note,
            $walletTypeLabel,
            $rawOrderStatus,
            $extraInfo
        ) {
            $asset = $this->resolveAsset($currency);

            $existing = Transaction::query()
                ->where('binance_connection_id', $connection->id)
                ->where('module', Transaction::MODULE_PAY)
                ->where('external_id', $externalId)
                ->first();

            $normalizedTxStatus = $rawOrderStatus ? $this->normalizeMerchantStatus($rawOrderStatus) : Transaction::STATUS_COMPLETED;

            $transactionData = [
                'asset_id' => $asset->id,
                'order_number' => $orderId,
                'transaction_type' => 'PAY_'.$orderType,
                'direction' => $direction,
                'amount' => $decimalAmount,
                'price' => null,
                'total' => $decimalAmount,
                'fiat_currency' => null,
                'fiat_amount' => null,
                'fee' => $decimalFee,
                'status' => $normalizedTxStatus,
                'transaction_date' => $txDate,
                'completed_at' => $normalizedTxStatus === Transaction::STATUS_COMPLETED ? $txDate : null,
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
                    'merchant_trade_no' => $orderId,
                    'prepay_id' => isset($item['prepayId']) ? (string) $item['prepayId'] : null,
                    'transaction_id_external' => $externalId,
                    'order_type' => $orderType,
                    'product_name' => $note ? mb_substr((string) $note, 0, 255) : null,
                    'payer_name' => $payerName ? mb_substr($payerName, 0, 255) : null,
                    'payer_identifier' => $payerIdentifier ? mb_substr($payerIdentifier, 0, 128) : null,
                    'receiver_name' => $receiverName ? mb_substr($receiverName, 0, 255) : null,
                    'receiver_identifier' => $receiverIdentifier ? mb_substr($receiverIdentifier, 0, 128) : null,
                    'currency' => $currency,
                    'wallet_type' => $walletTypeLabel,
                    'amount' => $decimalAmount,
                    'total_payment_fee' => bccomp($decimalFee, '0', 8) > 0 ? $decimalFee : null,
                    'note' => $note ? (string) $note : null,
                    'extra_info' => $extraInfo ?: null,
                    'order_status' => $rawOrderStatus,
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

        $appTz = config('app.timezone', 'America/La_Paz');
        $createTime = ! empty($data['createTime'])
            ? Carbon::createFromTimestampMsUTC((int) $data['createTime'])->setTimezone($appTz)
            : now();
        $paidAt = ! empty($data['transactTime'])
            ? Carbon::createFromTimestampMsUTC((int) $data['transactTime'])->setTimezone($appTz)
            : ($normalizedStatus === Transaction::STATUS_COMPLETED ? $createTime : null);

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
                    'order_type' => 'MERCHANT',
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

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function extractPartyInfo(mixed $party, mixed $fallbackId = null): array
    {
        if (! is_array($party)) {
            return [null, $fallbackId ? (string) $fallbackId : null];
        }

        $name = $party['name']
            ?? $party['institutionName']
            ?? null;

        $identifier = $party['binanceId']
            ?? $party['accountId']
            ?? $party['email']
            ?? $party['digitalWalletId']
            ?? $party['cardNumber']
            ?? $party['phoneNumber']
            ?? $fallbackId;

        return [
            $name !== null && $name !== '' ? (string) $name : null,
            $identifier !== null && $identifier !== '' ? (string) $identifier : null,
        ];
    }

    private function formatWalletType(mixed $walletType): ?string
    {
        if ($walletType === null || $walletType === '') {
            return null;
        }

        return match ((int) $walletType) {
            1 => 'Funding (1)',
            2 => 'Spot (2)',
            3 => 'Cross Margin (3)',
            4 => 'Isolated Margin (4)',
            5 => 'Earn (5)',
            6 => 'Fiat (6)',
            default => 'Wallet '.$walletType,
        };
    }

    private function normalizeMerchantStatus(string $status): string
    {
        return match ($status) {
            'PAID', 'COMPLETED', 'SUCCESS' => Transaction::STATUS_COMPLETED,
            'CANCELED', 'CANCELLED', 'EXPIRED' => Transaction::STATUS_CANCELLED,
            'ERROR', 'FAILED' => Transaction::STATUS_FAILED,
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
