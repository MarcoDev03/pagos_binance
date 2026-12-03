<?php

namespace App\Console\Commands;

use App\Models\BinanceConnection;
use App\Services\Binance\BinanceSyncService;
use Carbon\Carbon;
use Illuminate\Console\Command;

abstract class BaseBinanceSyncCommand extends Command
{
    abstract protected function moduleName(): string;

    public function handle(BinanceSyncService $syncService): int
    {
        $connectionId = $this->option('connection');
        $from = $this->option('from');
        $to = $this->option('to');

        $start = $from ? Carbon::parse($from)->startOfDay() : null;
        $end = $to ? Carbon::parse($to)->endOfDay() : null;

        $connections = BinanceConnection::query()
            ->when($connectionId, fn ($q) => $q->where('id', $connectionId))
            ->where('enabled', true)
            ->get();

        if ($connections->isEmpty()) {
            $this->warn('No hay conexiones Binance activas para sincronizar.');

            return self::SUCCESS;
        }

        $hasFailures = false;
        $module = $this->moduleName();

        foreach ($connections as $connection) {
            $this->info("Sincronizando [{$module}] para conexión #{$connection->id} ({$connection->name})...");
            $log = $syncService->syncModule($connection, $module, $start, $end);

            if ($log->status === 'success') {
                $this->line(
                    "  OK -> encontrados: {$log->records_found}, insertados: {$log->records_inserted}, actualizados: {$log->records_updated}, omitidos: {$log->records_skipped}"
                );
            } else {
                $hasFailures = true;
                $this->error("  ERROR -> {$log->error_message}");
            }
        }

        return $hasFailures ? self::FAILURE : self::SUCCESS;
    }
}
