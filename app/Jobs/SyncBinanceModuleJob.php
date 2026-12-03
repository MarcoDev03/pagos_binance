<?php

namespace App\Jobs;

use App\Models\BinanceConnection;
use App\Services\Binance\BinanceSyncService;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncBinanceModuleJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 90, 180];

    public int $timeout = 240;

    public function __construct(
        public readonly int $connectionId,
        public readonly string $module,
        public readonly ?string $startIso = null,
        public readonly ?string $endIso = null,
    ) {}

    public function handle(BinanceSyncService $syncService): void
    {
        $connection = BinanceConnection::query()->find($this->connectionId);
        if (! $connection || ! $connection->enabled) {
            return;
        }

        $start = $this->startIso ? Carbon::parse($this->startIso) : null;
        $end = $this->endIso ? Carbon::parse($this->endIso) : null;

        $syncService->syncModule($connection, $this->module, $start, $end);
    }
}
