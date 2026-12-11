<?php

namespace App\Services\Binance;

use App\Models\BinanceConnection;
use App\Models\Setting;
use App\Models\SyncLog;
use App\Services\Shop\OrderPaymentVerificationService;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

class BinanceSyncService
{
    public function __construct(
        private readonly BinancePayService $payService,
        private readonly BinanceP2PService $p2pService,
        private readonly BinanceSpotService $spotService,
        private readonly BinanceWalletService $walletService,
        private readonly OrderPaymentVerificationService $orderVerificationService,
    ) {}

    public function syncModule(
        BinanceConnection $connection,
        string $module,
        ?Carbon $start = null,
        ?Carbon $end = null,
        int $lockWaitSeconds = 0,
        ?int $targetOrderId = null
    ): SyncLog {
        if ($module === BinanceInternalTransferService::SYNC_MODULE) {
            return app(BinanceInternalTransferService::class)->sync($connection, $start, $end);
        }

        $lockKey = "binance_sync_{$connection->id}_{$module}";
        $lock = Cache::lock($lockKey, 300);

        $acquired = false;
        if ($lockWaitSeconds > 0) {
            try {
                $lock->block($lockWaitSeconds);
                $acquired = true;
            } catch (LockTimeoutException) {
                $acquired = false;
            }
        } else {
            $acquired = $lock->get();
        }

        if (! $acquired) {
            return SyncLog::query()->create([
                'binance_connection_id' => $connection->id,
                'module' => $module,
                'started_at' => now(),
                'finished_at' => now(),
                'status' => SyncLog::STATUS_FAILED,
                'error_message' => "Ya existe una sincronización en curso para el módulo [{$module}].",
            ]);
        }

        $syncLog = SyncLog::query()->create([
            'binance_connection_id' => $connection->id,
            'module' => $module,
            'started_at' => now(),
            'status' => SyncLog::STATUS_RUNNING,
        ]);

        $liveExternalIds = [];

        try {
            if (! $connection->enabled) {
                throw new BinanceApiException('La conexión de Binance está deshabilitada.');
            }

            if ($module !== 'pay' && ! $connection->hasCredentials()) {
                throw new BinanceApiException('No hay API Key ni API Secret configuradas para esta conexión.');
            }

            if ($module !== 'balances' && ! $connection->hasModuleEnabled($module)) {
                throw new BinanceApiException("El módulo [{$module}] no está habilitado en la configuración de esta conexión.");
            }

            if ($start === null) {
                $lookbackDays = max(1, (int) Setting::getValue('sync_lookback_days', 30));
                $lastSuccess = SyncLog::query()
                    ->where('binance_connection_id', $connection->id)
                    ->where('module', $module)
                    ->where('status', SyncLog::STATUS_SUCCESS)
                    ->latest('id')
                    ->first();

                $start = $lastSuccess && $lastSuccess->finished_at
                    ? $lastSuccess->finished_at->copy()->subHours(6)
                    : now()->subDays($lookbackDays);
            }

            $end ??= now();

            $stats = match ($module) {
                'pay' => $this->payService->sync($connection, $start, $end),
                'p2p' => $this->p2pService->sync($connection, $start, $end),
                'spot' => $this->spotService->syncOrdersAndTrades($connection, $start, $end),
                'wallet' => $this->walletService->sync($connection, $start, $end),
                'balances' => $this->spotService->syncBalances($connection),
                default => throw new BinanceApiException("Módulo de sincronización desconocido: {$module}"),
            };

            $liveExternalIds = array_values(array_unique(array_filter(
                is_array($stats['external_ids'] ?? null) ? $stats['external_ids'] : []
            )));

            $connection->forceFill([
                'connection_status' => BinanceConnection::STATUS_CONNECTED,
                'last_connection_at' => now(),
                'last_error' => null,
            ])->save();

            $syncLog->update([
                'finished_at' => now(),
                'status' => SyncLog::STATUS_SUCCESS,
                'records_found' => $stats['found'] ?? 0,
                'records_inserted' => $stats['inserted'] ?? 0,
                'records_updated' => $stats['updated'] ?? 0,
                'records_skipped' => $stats['skipped'] ?? 0,
            ]);

            if ($module === 'pay') {
                if ($targetOrderId !== null) {
                    $this->orderVerificationService->verifyPendingForOrder(
                        $targetOrderId,
                        $liveExternalIds,
                        $connection->id,
                        'GET /sapi/v1/pay/transactions'
                    );
                } else {
                    $this->orderVerificationService->verifyPendingRequests(
                        $liveExternalIds,
                        $connection->id,
                        'GET /sapi/v1/pay/transactions'
                    );
                }
            }
        } catch (\Throwable $e) {
            $syncLog->update([
                'finished_at' => now(),
                'status' => SyncLog::STATUS_FAILED,
                'error_message' => mb_substr($e->getMessage(), 0, 2000),
            ]);

            $connection->forceFill([
                'last_error' => mb_substr($e->getMessage(), 0, 1000),
            ])->save();
        } finally {
            $lock->release();
        }

        $fresh = $syncLog->fresh();
        $fresh->liveExternalIds = $liveExternalIds;

        return $fresh;
    }

    /**
     * Ejecuta todos los módulos habilitados en orden seguro.
     *
     * @return array<string, SyncLog>
     */
    public function syncAllEnabled(BinanceConnection $connection, ?Carbon $start = null, ?Carbon $end = null): array
    {
        $results = [];
        $modules = ['balances'];

        foreach (['pay', 'p2p', 'spot', 'wallet'] as $module) {
            if ($connection->hasModuleEnabled($module)) {
                $modules[] = $module;
            }
        }

        foreach ($modules as $module) {
            $results[$module] = $this->syncModule($connection, $module, $start, $end);
        }

        return $results;
    }
}
