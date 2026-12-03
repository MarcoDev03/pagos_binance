<?php

namespace App\Console\Commands;

class SyncBinanceWalletCommand extends BaseBinanceSyncCommand
{
    protected $signature = 'binance:sync-wallet {--connection= : ID de la conexión} {--from= : Fecha inicial YYYY-MM-DD} {--to= : Fecha final YYYY-MM-DD}';

    protected $description = 'Sincroniza depósitos, retiros y transferencias universales desde Binance Wallet API';

    protected function moduleName(): string
    {
        return 'wallet';
    }
}
