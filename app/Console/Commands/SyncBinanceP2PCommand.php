<?php

namespace App\Console\Commands;

class SyncBinanceP2PCommand extends BaseBinanceSyncCommand
{
    protected $signature = 'binance:sync-p2p {--connection= : ID de la conexión} {--from= : Fecha inicial YYYY-MM-DD} {--to= : Fecha final YYYY-MM-DD}';

    protected $description = 'Sincroniza órdenes C2C / P2P desde Binance API';

    protected function moduleName(): string
    {
        return 'p2p';
    }
}
