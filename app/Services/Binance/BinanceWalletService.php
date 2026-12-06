<?php

namespace App\Services\Binance;

use App\Models\Asset;
use App\Models\BinanceConnection;
use App\Models\Transaction;
use App\Models\WalletMovement;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class BinanceWalletService
{
    public function __construct(
        private readonly BinanceApiService $api,
    ) {}

    /**
     * Sincroniza depósitos, retiros y transferencias universales mediante endpoints oficiales SAPI Wallet.
     */
    public function sync(BinanceConnection $connection, ?Carbon $start = null, ?Carbon $end = null): array
    {
        $stats = ['found' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0];

        $effectiveEnd = ($end ?? now())->copy();
        $effectiveStart = ($start ?? now()->subDays(30))->copy();

        $this->mergeStats($stats, $this->syncDeposits($connection, $effectiveStart, $effectiveEnd));
        $this->mergeStats($stats, $this->syncWithdrawals($connection, $effectiveStart, $effectiveEnd));
        $this->mergeStats($stats, $this->syncUniversalTransfers($connection, $effectiveStart, $effectiveEnd));

        return $stats;
    }

    public function syncDeposits(BinanceConnection $connection, Carbon $start, Carbon $end): array
    {
        $stats = ['found' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0];
        $cursor = $start->copy();

        while ($cursor->lt($end)) {
            $windowEnd = $cursor->copy()->addDays(89);
            if ($windowEnd->gt($end)) {
                $windowEnd = $end->copy();
            }

            $offset = 0;
            $limit = 1000;

            do {
                $items = $this->api->signedGet($connection, '/sapi/v1/capital/deposit/hisrec', [
                    'startTime' => $cursor->getTimestampMs(),
                    'endTime' => $windowEnd->getTimestampMs(),
                    'offset' => $offset,
                    'limit' => $limit,
                ]);

                $count = is_array($items) ? count($items) : 0;

                foreach ($items as $item) {
                    $stats['found']++;
                    $action = $this->upsertDeposit($connection, $item);
                    $stats[$action]++;
                }

                $offset += $limit;
                usleep(100_000);
            } while ($count === $limit);

            $cursor = $windowEnd->copy()->addSecond();
        }

        return $stats;
    }

    public function syncWithdrawals(BinanceConnection $connection, Carbon $start, Carbon $end): array
    {
        $stats = ['found' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0];
        $cursor = $start->copy();

        while ($cursor->lt($end)) {
            $windowEnd = $cursor->copy()->addDays(89);
            if ($windowEnd->gt($end)) {
                $windowEnd = $end->copy();
            }

            $offset = 0;
            $limit = 1000;

            do {
                $items = $this->api->signedGet($connection, '/sapi/v1/capital/withdraw/history', [
                    'startTime' => $cursor->getTimestampMs(),
                    'endTime' => $windowEnd->getTimestampMs(),
                    'offset' => $offset,
                    'limit' => $limit,
                ]);

                $count = is_array($items) ? count($items) : 0;

                foreach ($items as $item) {
                    $stats['found']++;
                    $action = $this->upsertWithdrawal($connection, $item);
                    $stats[$action]++;
                }

                $offset += $limit;
                usleep(100_000);
            } while ($count === $limit);

            $cursor = $windowEnd->copy()->addSecond();
        }

        return $stats;
    }

    public function syncUniversalTransfers(BinanceConnection $connection, Carbon $start, Carbon $end): array
    {
        $stats = ['found' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0];
        $types = config('binance.universal_transfer_types', ['MAIN_FUNDING', 'FUNDING_MAIN']);

        $minStart = now()->subMonths(6)->addMinutes(5);
        $effectiveStart = $start->lt($minStart) ? $minStart : $start;

        foreach ($types as $type) {
            $current = 1;
            $size = 100;

            do {
                try {
                    $response = $this->api->signedGet($connection, '/sapi/v1/asset/transfer', [
                        'type' => $type,
                        'startTime' => $effectiveStart->getTimestampMs(),
                        'endTime' => $end->getTimestampMs(),
                        'current' => $current,
                        'size' => $size,
                    ]);
                } catch (BinanceApiException $e) {
                    // Si un tipo de cuenta (ej. Futures/Margin) no está habilitado en la cuenta, continuar con los demás tipos
                    if (in_array($e->httpStatus, [400, 403], true)) {
                        break;
                    }
                    throw $e;
                }

                $rows = $response['rows'] ?? [];
                $count = is_array($rows) ? count($rows) : 0;

                foreach ($rows as $row) {
                    $stats['found']++;
                    $action = $this->upsertTransfer($connection, $row);
                    $stats[$action]++;
                }

                $current++;
                usleep(100_000);
            } while ($count === $size && $current <= 20);
        }

        return $stats;
    }

    private function upsertDeposit(BinanceConnection $connection, array $item): string
    {
        $id = (string) ($item['id'] ?? ($item['txId'] ?? ''));
        if ($id === '') {
            return 'skipped';
        }

        $externalId = 'DEP_'.$id;
        $coin = strtoupper((string) ($item['coin'] ?? 'USDT'));
        $amount = (float) ($item['amount'] ?? 0);
        $rawStatus = (int) ($item['status'] ?? 0);
        $statusLabel = match ($rawStatus) {
            1 => 'SUCCESS',
            6 => 'CREDITED_CANNOT_WITHDRAW',
            7 => 'WRONG_DEPOSIT',
            8 => 'WAITING_USER_CONFIRM',
            default => 'PENDING',
        };
        $normalizedStatus = match ($rawStatus) {
            1 => Transaction::STATUS_COMPLETED,
            7 => Transaction::STATUS_FAILED,
            default => Transaction::STATUS_PENDING,
        };
        $appTz = config('app.timezone', 'America/La_Paz');
        $insertTime = ! empty($item['insertTime'])
            ? Carbon::createFromTimestampMsUTC((int) $item['insertTime'])->setTimezone($appTz)
            : now();

        return $this->persistMovement(
            connection: $connection,
            externalId: $externalId,
            orderNumber: (string) ($item['id'] ?? $externalId),
            movementType: WalletMovement::TYPE_DEPOSIT,
            direction: 'IN',
            coin: $coin,
            amount: $amount,
            fee: 0.0,
            network: $item['network'] ?? null,
            address: $item['address'] ?? null,
            txid: $item['txId'] ?? null,
            walletType: isset($item['walletType']) ? (string) $item['walletType'] : 'SPOT',
            movementStatus: $statusLabel,
            normalizedStatus: $normalizedStatus,
            txDate: $insertTime,
            completedAt: $normalizedStatus === Transaction::STATUS_COMPLETED ? $insertTime : null,
            rawData: $item
        );
    }

    private function upsertWithdrawal(BinanceConnection $connection, array $item): string
    {
        $id = (string) ($item['id'] ?? ($item['withdrawOrderId'] ?? ''));
        if ($id === '') {
            return 'skipped';
        }

        $externalId = 'WDR_'.$id;
        $coin = strtoupper((string) ($item['coin'] ?? 'USDT'));
        $amount = (float) ($item['amount'] ?? 0);
        $fee = (float) ($item['transactionFee'] ?? 0);
        $rawStatus = (int) ($item['status'] ?? 0);
        $statusLabel = match ($rawStatus) {
            0 => 'EMAIL_SENT',
            1 => 'CANCELLED',
            2 => 'AWAITING_APPROVAL',
            3 => 'REJECTED',
            4 => 'PROCESSING',
            5 => 'FAILURE',
            6 => 'COMPLETED',
            default => 'UNKNOWN_'.$rawStatus,
        };
        $normalizedStatus = match ($rawStatus) {
            6 => Transaction::STATUS_COMPLETED,
            1 => Transaction::STATUS_CANCELLED,
            3, 5 => Transaction::STATUS_FAILED,
            default => Transaction::STATUS_PENDING,
        };
        $appTz = config('app.timezone', 'America/La_Paz');
        $applyTime = ! empty($item['applyTime']) ? Carbon::parse((string) $item['applyTime'], 'UTC')->setTimezone($appTz) : now();
        $completeTime = ! empty($item['completeTime']) ? Carbon::parse((string) $item['completeTime'], 'UTC')->setTimezone($appTz) : ($normalizedStatus === Transaction::STATUS_COMPLETED ? $applyTime : null);

        return $this->persistMovement(
            connection: $connection,
            externalId: $externalId,
            orderNumber: (string) ($item['withdrawOrderId'] ?? $id),
            movementType: WalletMovement::TYPE_WITHDRAWAL,
            direction: 'OUT',
            coin: $coin,
            amount: $amount,
            fee: $fee,
            network: $item['network'] ?? null,
            address: $item['address'] ?? null,
            txid: $item['txId'] ?? null,
            walletType: isset($item['walletType']) ? (string) $item['walletType'] : 'SPOT',
            movementStatus: $statusLabel,
            normalizedStatus: $normalizedStatus,
            txDate: $applyTime,
            completedAt: $completeTime,
            rawData: $item
        );
    }

    private function upsertTransfer(BinanceConnection $connection, array $row): string
    {
        $tranId = (string) ($row['tranId'] ?? '');
        if ($tranId === '') {
            return 'skipped';
        }

        $externalId = 'TRF_'.$tranId;
        $coin = strtoupper((string) ($row['asset'] ?? 'USDT'));
        $amount = (float) ($row['amount'] ?? 0);
        $rawStatus = strtoupper((string) ($row['status'] ?? 'CONFIRMED'));
        $normalizedStatus = match ($rawStatus) {
            'CONFIRMED' => Transaction::STATUS_COMPLETED,
            'FAILED' => Transaction::STATUS_FAILED,
            default => Transaction::STATUS_PENDING,
        };
        $appTz = config('app.timezone', 'America/La_Paz');
        $txDate = ! empty($row['timestamp'])
            ? Carbon::createFromTimestampMsUTC((int) $row['timestamp'])->setTimezone($appTz)
            : now();

        return $this->persistMovement(
            connection: $connection,
            externalId: $externalId,
            orderNumber: $tranId,
            movementType: WalletMovement::TYPE_TRANSFER,
            direction: 'INTERNAL',
            coin: $coin,
            amount: $amount,
            fee: 0.0,
            network: null,
            address: null,
            txid: $tranId,
            walletType: (string) ($row['type'] ?? 'UNIVERSAL'),
            movementStatus: $rawStatus,
            normalizedStatus: $normalizedStatus,
            txDate: $txDate,
            completedAt: $normalizedStatus === Transaction::STATUS_COMPLETED ? $txDate : null,
            rawData: $row
        );
    }

    private function persistMovement(
        BinanceConnection $connection,
        string $externalId,
        ?string $orderNumber,
        string $movementType,
        string $direction,
        string $coin,
        float $amount,
        float $fee,
        ?string $network,
        ?string $address,
        ?string $txid,
        ?string $walletType,
        string $movementStatus,
        string $normalizedStatus,
        Carbon $txDate,
        ?Carbon $completedAt,
        array $rawData
    ): string {
        return DB::transaction(function () use (
            $connection,
            $externalId,
            $orderNumber,
            $movementType,
            $direction,
            $coin,
            $amount,
            $fee,
            $network,
            $address,
            $txid,
            $walletType,
            $movementStatus,
            $normalizedStatus,
            $txDate,
            $completedAt,
            $rawData
        ) {
            $asset = Asset::query()->firstOrCreate(
                ['symbol' => $coin],
                ['name' => $coin, 'precision' => 8, 'is_active' => true]
            );

            $existing = Transaction::query()
                ->where('binance_connection_id', $connection->id)
                ->where('module', Transaction::MODULE_WALLET)
                ->where('external_id', $externalId)
                ->first();

            $payload = [
                'asset_id' => $asset->id,
                'order_number' => $orderNumber,
                'transaction_type' => $movementType,
                'direction' => $direction,
                'amount' => number_format($amount, 8, '.', ''),
                'price' => null,
                'total' => number_format($amount, 8, '.', ''),
                'fee' => number_format($fee, 8, '.', ''),
                'status' => $normalizedStatus,
                'transaction_date' => $txDate,
                'completed_at' => $completedAt,
                'raw_data' => $rawData,
            ];

            if ($existing) {
                $existing->update($payload);
                $transaction = $existing;
                $action = 'updated';
            } else {
                $transaction = Transaction::query()->create(array_merge($payload, [
                    'binance_connection_id' => $connection->id,
                    'module' => Transaction::MODULE_WALLET,
                    'external_id' => $externalId,
                ]));
                $action = 'inserted';
            }

            WalletMovement::query()->updateOrCreate(
                ['transaction_id' => $transaction->id],
                [
                    'movement_type' => $movementType,
                    'coin' => $coin,
                    'amount' => number_format($amount, 8, '.', ''),
                    'network' => $network,
                    'address' => $address,
                    'txid' => $txid,
                    'wallet_type' => $walletType,
                    'movement_status' => $movementStatus,
                    'created_at_external' => $txDate,
                ]
            );

            return $action;
        });
    }

    private function mergeStats(array &$target, array $source): void
    {
        foreach (['found', 'inserted', 'updated', 'skipped'] as $key) {
            $target[$key] += $source[$key] ?? 0;
        }
    }
}
