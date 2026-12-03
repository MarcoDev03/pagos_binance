<?php

namespace App\Console\Commands;

class SyncBinanceSpotCommand extends BaseBinanceSyncCommand
{
    protected $signature = 'binance:sync-spot {--connection= : ID de la conexión} {--from= : Fecha inicial YYYY-MM-DD} {--to= : Fecha final YYYY-MM-DD}';

    protected $description = 'Sincroniza órdenes y trades de Trading Spot desde Binance API';

    protected function moduleName(): string
    {
        return 'spot';
    }
}
