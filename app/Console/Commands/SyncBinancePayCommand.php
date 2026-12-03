<?php

namespace App\Console\Commands;

class SyncBinancePayCommand extends BaseBinanceSyncCommand
{
    protected $signature = 'binance:sync-pay {--connection= : ID de la conexión} {--from= : Fecha inicial YYYY-MM-DD} {--to= : Fecha final YYYY-MM-DD}';

    protected $description = 'Sincroniza historial y órdenes de Binance Pay';

    protected function moduleName(): string
    {
        return 'pay';
    }
}
