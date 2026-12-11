<?php

namespace App\Services\Binance;

use App\Models\BinanceConnection;
use App\Models\BinanceInternalTransfer;
use App\Models\Setting;
use App\Models\SyncLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class BinanceInternalTransferService
{
    public const SYNC_MODULE = 'binance_internal';

    public function __construct(
        private readonly BinanceApiService $api,
    ) {}

    /**
     * Consulta GET /sapi/v1/capital/deposit/hisrec (HMAC-SHA256) para sincronizar únicamente
     * transferencias recibidas del endpoint oficial, separándolas de Binance Pay.
     */
    public function sync(
        BinanceConnection $connection,
        ?Carbon $start = null,
        ?Carbon $end = null,
        ?string $coin = 'USDT'
    ): SyncLog {
        $lock = Cache::lock("binance_internal_sync_{$connection->id}", 300);

        if (! $lock->get()) {
            return SyncLog::query()->create([
                'binance_connection_id' => $connection->id,
                'module' => self::SYNC_MODULE,
                'started_at' => now(),
                'finished_at' => now(),
                'status' => SyncLog::STATUS_FAILED,
                'error_message' => 'Ya existe una sincronización de transferencias internas en curso.',
            ]);
        }

        $syncLog = SyncLog::query()->create([
            'binance_connection_id' => $connection->id,
            'module' => self::SYNC_MODULE,
            'started_at' => now(),
            'status' => SyncLog::STATUS_RUNNING,
        ]);

        try {
            if (! $connection->enabled) {
                throw new BinanceApiException('La conexión de Binance está deshabilitada.');
            }

            if (! $connection->hasCredentials()) {
                throw new BinanceApiException('No hay API Key ni API Secret configuradas para consultar /sapi/v1/capital/deposit/hisrec.');
            }

            if ($this->api->isTestnet($connection)) {
                throw new BinanceApiException(
                    'El endpoint GET /sapi/v1/capital/deposit/hisrec solo está disponible en entorno Production según la documentación oficial de Binance; Spot Testnet no soporta /sapi/v1/*.',
                    null,
                    400,
                    '/sapi/v1/capital/deposit/hisrec'
                );
            }

            $effectiveEnd = ($end ?? now())->copy();
            // Rango máximo permitido por Binance en GET /sapi/v1/capital/deposit/hisrec: 90 días
            $effectiveStart = ($start ?? $effectiveEnd->copy()->subDays(90)->addMinutes(5))->copy();
            if ($effectiveStart->lt($effectiveEnd->copy()->subDays(90))) {
                $effectiveStart = $effectiveEnd->copy()->subDays(90)->addMinutes(5);
            }

            $normalizedCoin = ($coin !== null && trim($coin) !== '' && strtoupper(trim($coin)) !== 'ALL')
                ? strtoupper(trim($coin))
                : null;

            $stats = [
                'found' => 0,
                'inserted' => 0,
                'updated' => 0,
                'skipped' => 0,
                'raw_items' => 0,
            ];

            $cursor = $effectiveStart->copy();
            while ($cursor->lt($effectiveEnd)) {
                $windowEnd = $cursor->copy()->addDays(89);
                if ($windowEnd->gt($effectiveEnd)) {
                    $windowEnd = $effectiveEnd->copy();
                }

                $this->fetchPaginatedWindow($connection, $cursor, $windowEnd, $stats, $normalizedCoin);
                $cursor = $windowEnd->copy()->addSecond();
            }

            Cache::put("binance_internal_diag_{$connection->id}", [
                'checked_at' => now()->format('Y-m-d H:i:s'),
                'endpoint' => 'GET /sapi/v1/capital/deposit/hisrec',
                'coin' => $normalizedCoin ?? 'TODAS',
                'start' => $effectiveStart->format('Y-m-d H:i:s'),
                'end' => $effectiveEnd->format('Y-m-d H:i:s'),
                'raw_count' => $stats['raw_items'],
                'internal_count' => $stats['found'],
                'skipped_count' => $stats['skipped'],
                'status' => 'success',
                'message' => $stats['raw_items'] === 0
                    ? 'Binance respondió HTTP 200 con lista vacía ([]). No hay registros devueltos por /sapi/v1/capital/deposit/hisrec en este rango.'
                    : "Binance devolvió {$stats['raw_items']} registro(s) en /sapi/v1/capital/deposit/hisrec ({$stats['found']} transferencias internas procesadas, {$stats['skipped']} omitidas).",
            ], now()->addHours(12));

            $connection->forceFill([
                'connection_status' => BinanceConnection::STATUS_CONNECTED,
                'last_connection_at' => now(),
                'last_error' => null,
            ])->save();

            $syncLog->update([
                'finished_at' => now(),
                'status' => SyncLog::STATUS_SUCCESS,
                'records_found' => $stats['found'],
                'records_inserted' => $stats['inserted'],
                'records_updated' => $stats['updated'],
                'records_skipped' => $stats['skipped'],
            ]);
        } catch (\Throwable $e) {
            $friendlyError = $this->formatBinanceError($e);

            Cache::put("binance_internal_diag_{$connection->id}", [
                'checked_at' => now()->format('Y-m-d H:i:s'),
                'endpoint' => 'GET /sapi/v1/capital/deposit/hisrec',
                'coin' => $coin ?: 'USDT',
                'start' => isset($effectiveStart) ? $effectiveStart->format('Y-m-d H:i:s') : null,
                'end' => isset($effectiveEnd) ? $effectiveEnd->format('Y-m-d H:i:s') : null,
                'raw_count' => 0,
                'internal_count' => 0,
                'skipped_count' => 0,
                'status' => 'failed',
                'message' => $friendlyError,
            ], now()->addHours(12));

            $syncLog->update([
                'finished_at' => now(),
                'status' => SyncLog::STATUS_FAILED,
                'error_message' => mb_substr($friendlyError, 0, 2000),
            ]);

            $connection->forceFill([
                'last_error' => mb_substr($friendlyError, 0, 1000),
            ])->save();
        } finally {
            $lock->release();
        }

        return $syncLog->fresh();
    }

    private function fetchPaginatedWindow(
        BinanceConnection $connection,
        Carbon $windowStart,
        Carbon $windowEnd,
        array &$stats,
        ?string $coin = null
    ): void {
        $offset = 0;
        $limit = 1000;
        $iterations = 0;

        do {
            $iterations++;
            $query = [
                'startTime' => $windowStart->getTimestampMs(),
                'endTime' => $windowEnd->getTimestampMs(),
                'includeSource' => 'true',
                'offset' => $offset,
                'limit' => $limit,
            ];

            if ($coin !== null) {
                $query['coin'] = $coin;
            }

            $items = $this->api->signedGet($connection, '/sapi/v1/capital/deposit/hisrec', $query);

            $count = is_array($items) ? count($items) : 0;
            $stats['raw_items'] += $count;

            if ($count === 0) {
                break;
            }

            foreach ($items as $item) {
                if (! is_array($item) || ! $this->isInternalTransferRecord($item)) {
                    // Excluir depósitos blockchain externos o registros inválidos
                    $stats['skipped']++;
                    continue;
                }

                $result = $this->upsertInternalTransfer($connection, $item);
                if ($result === 'skipped') {
                    $stats['skipped']++;
                    continue;
                }

                $stats['found']++;
                $stats[$result]++;
            }

            $offset += $limit;
            if ($count < $limit) {
                break;
            }

            usleep(100_000);
        } while ($iterations < 20);
    }

    /**
     * Distingue estrictamente transferencias internas/off-chain frente a depósitos blockchain.
     */
    public function isInternalTransferRecord(array $item): bool
    {
        $transferType = isset($item['transferType']) ? (int) $item['transferType'] : null;
        if ($transferType === 1) {
            return true;
        }

        $txIdLower = mb_strtolower(trim((string) ($item['txId'] ?? '')), 'UTF-8');
        if ($txIdLower === '') {
            return false;
        }

        return str_starts_with($txIdLower, 'off-chain transfer')
            || str_contains($txIdLower, 'internal transfer');
    }

    /**
     * Extrae una referencia verificable únicamente si Binance proporciona un identificador
     * específico más allá del prefijo genérico "Off-chain transfer".
     */
    public function extractVerifiableReference(?string $rawTxId): ?string
    {
        $trimmed = trim((string) $rawTxId);
        if ($trimmed === '') {
            return null;
        }

        $lower = mb_strtolower($trimmed, 'UTF-8');
        if (in_array($lower, ['off-chain transfer', 'internal transfer', 'internal'], true)) {
            return null;
        }

        if (preg_match('/^(?:off-chain transfer|internal transfer)\s*[:#\-]?\s*([A-Za-z0-9_\-]{6,128})$/i', $trimmed, $m)) {
            return $m[1];
        }

        return mb_substr($trimmed, 0, 128);
    }

    private function upsertInternalTransfer(BinanceConnection $connection, array $item): string
    {
        $depositId = trim((string) ($item['id'] ?? ''));
        if ($depositId === '') {
            return 'skipped';
        }

        $coin = strtoupper(trim((string) ($item['coin'] ?? 'USDT')));
        $amount = number_format((float) ($item['amount'] ?? 0), 8, '.', '');
        $rawTxId = isset($item['txId']) && $item['txId'] !== '' ? trim((string) $item['txId']) : null;
        $verifiableRef = $this->extractVerifiableReference($rawTxId);

        $statusCode = (int) ($item['status'] ?? 0);
        $statusLabel = match ($statusCode) {
            1 => BinanceInternalTransfer::STATUS_SUCCESS,
            2 => BinanceInternalTransfer::STATUS_REJECTED,
            6 => BinanceInternalTransfer::STATUS_CREDITED_CANNOT_WITHDRAW,
            7 => BinanceInternalTransfer::STATUS_WRONG_DEPOSIT,
            8 => BinanceInternalTransfer::STATUS_WAITING_USER_CONFIRM,
            default => BinanceInternalTransfer::STATUS_PENDING,
        };

        $appTz = config('app.timezone', 'America/La_Paz');
        $transferredAt = ! empty($item['insertTime']) && is_numeric($item['insertTime'])
            ? Carbon::createFromTimestampMsUTC((int) $item['insertTime'])->setTimezone($appTz)
            : now();

        $completedAt = ! empty($item['completeTime']) && is_numeric($item['completeTime'])
            ? Carbon::createFromTimestampMsUTC((int) $item['completeTime'])->setTimezone($appTz)
            : null;

        $sourceAddress = isset($item['sourceAddress']) && trim((string) $item['sourceAddress']) !== ''
            ? mb_substr(trim((string) $item['sourceAddress']), 0, 255)
            : null;

        return DB::transaction(function () use (
            $connection,
            $depositId,
            $rawTxId,
            $verifiableRef,
            $item,
            $coin,
            $amount,
            $sourceAddress,
            $statusCode,
            $statusLabel,
            $transferredAt,
            $completedAt
        ): string {
            $existing = BinanceInternalTransfer::query()
                ->where('binance_connection_id', $connection->id)
                ->where('binance_deposit_id', $depositId)
                ->first();

            $payload = [
                'tx_id' => $rawTxId ? mb_substr($rawTxId, 0, 255) : null,
                'verifiable_reference' => $verifiableRef,
                'transfer_type' => isset($item['transferType']) ? (int) $item['transferType'] : null,
                'is_internal' => true,
                'coin' => $coin,
                'amount' => $amount,
                'network' => isset($item['network']) && $item['network'] !== '' ? mb_substr((string) $item['network'], 0, 48) : null,
                'address' => isset($item['address']) && $item['address'] !== '' ? mb_substr((string) $item['address'], 0, 255) : null,
                'address_tag' => isset($item['addressTag']) && $item['addressTag'] !== '' ? mb_substr((string) $item['addressTag'], 0, 128) : null,
                'source_address' => $sourceAddress,
                'wallet_type' => isset($item['walletType']) ? (int) $item['walletType'] : null,
                'status_code' => $statusCode,
                'status_label' => $statusLabel,
                'confirm_times' => isset($item['confirmTimes']) && $item['confirmTimes'] !== '' ? mb_substr((string) $item['confirmTimes'], 0, 32) : null,
                'transferred_at' => $transferredAt,
                'completed_at' => $completedAt,
                'raw_data' => $item,
            ];

            if ($existing) {
                $existing->update($payload);

                return 'updated';
            }

            BinanceInternalTransfer::query()->create(array_merge($payload, [
                'binance_connection_id' => $connection->id,
                'binance_deposit_id' => $depositId,
            ]));

            return 'inserted';
        });
    }

    /**
     * Base preparada para futura verificación de compras por transferencia interna sin modificar
     * la lógica activa de Binance Pay. Nunca confirma por coincidencia exclusiva de importe o fecha.
     *
     * @return array{found: bool, verifiable: bool, transfer: ?BinanceInternalTransfer, reason: string}
     */
    public function findVerifiableTransferForPurchase(
        string $referenceCode,
        string $expectedAmount,
        string $currency = 'USDT'
    ): array {
        $code = trim($referenceCode);
        if ($code === '') {
            return [
                'found' => false,
                'verifiable' => false,
                'transfer' => null,
                'reason' => 'Debe proporcionar un identificador verificable de transferencia interna.',
            ];
        }

        $transfer = BinanceInternalTransfer::query()
            ->where('is_internal', true)
            ->where(function ($q) use ($code) {
                $q->where('verifiable_reference', $code)
                    ->orWhere('binance_deposit_id', $code);
            })
            ->first();

        if (! $transfer) {
            return [
                'found' => false,
                'verifiable' => false,
                'transfer' => null,
                'reason' => "No se encontró ninguna transferencia interna con el identificador [{$code}] en /sapi/v1/capital/deposit/hisrec.",
            ];
        }

        if ($transfer->used_for_order_id !== null) {
            return [
                'found' => true,
                'verifiable' => false,
                'transfer' => $transfer,
                'reason' => "La transferencia interna [{$code}] ya fue utilizada en otro pedido.",
            ];
        }

        if ($transfer->status_label !== BinanceInternalTransfer::STATUS_SUCCESS) {
            return [
                'found' => true,
                'verifiable' => false,
                'transfer' => $transfer,
                'reason' => "La transferencia interna presenta estado [{$transfer->status_label}] y no está acreditada.",
            ];
        }

        if (strtoupper($transfer->coin) !== strtoupper(trim($currency))) {
            return [
                'found' => true,
                'verifiable' => false,
                'transfer' => $transfer,
                'reason' => "Moneda inválida: se esperaba {$currency} y se recibió {$transfer->coin}.",
            ];
        }

        $normalizedExpected = number_format((float) $expectedAmount, 8, '.', '');
        $normalizedActual = number_format((float) $transfer->amount, 8, '.', '');
        if (bccomp($normalizedActual, $normalizedExpected, 8) !== 0) {
            return [
                'found' => true,
                'verifiable' => false,
                'transfer' => $transfer,
                'reason' => "El importe recibido ({$normalizedActual}) no coincide con el esperado ({$normalizedExpected}).",
            ];
        }

        return [
            'found' => true,
            'verifiable' => true,
            'transfer' => $transfer,
            'reason' => 'Transferencia interna acreditada y coincidente.',
        ];
    }

    private function formatBinanceError(\Throwable $e): string
    {
        $raw = $e->getMessage();

        if ($e instanceof BinanceApiException) {
            if (in_array($e->binanceCode, [-2015, -2014], true) || $e->httpStatus === 401 || $e->httpStatus === 403) {
                return 'Permisos insuficientes o API Key inválida/restringida por IP para consultar /sapi/v1/capital/deposit/hisrec (habilita permiso "Enable Reading"): ' . $raw;
            }
            if ($e->binanceCode === -1022) {
                return 'Error de autenticación HMAC-SHA256 al firmar la consulta con tu Secret Key: ' . $raw;
            }
            if ($e->binanceCode === -1021) {
                return 'Desfase horario detectado con el servidor de Binance (timestamp fuera de recvWindow): ' . $raw;
            }
        }

        return $raw;
    }
}
