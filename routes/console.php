<?php

use App\Models\Setting;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

$autoSyncEnabled = static function (): bool {
    try {
        return Schema::hasTable('settings') && Setting::getValue('auto_sync_enabled', '1') === '1';
    } catch (\Throwable) {
        return false;
    }
};

Schedule::command('binance:sync-balances')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->when($autoSyncEnabled);

Schedule::command('binance:sync-pay')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->when($autoSyncEnabled);

Schedule::command('binance:sync-p2p')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->when($autoSyncEnabled);

Schedule::command('binance:sync-spot')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->when($autoSyncEnabled);

Schedule::command('binance:sync-wallet')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->when($autoSyncEnabled);
