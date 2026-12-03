<?php

namespace App\Console\Commands;

class SyncBinanceBalancesCommand extends BaseBinanceSyncCommand
{
    protected $signature = 'binance:sync-balances {--connection= : ID de la conexión} {--from= : Fecha inicial YYYY-MM-DD} {--to= : Fecha final YYYY-MM-DD}';

    protected $description = 'Sincroniza instantáneas de balances de activos desde Binance Spot Account';

    protected function moduleName(): string
    {
        return 'balances';
    }
}
