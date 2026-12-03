<?php

namespace App\Providers;

use App\Models\BinanceConnection;
use App\Models\Setting;
use App\Models\SyncLog;
use App\Models\User;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        Gate::before(function (User $user, string $ability) {
            return $user->hasPermission($ability) ? true : null;
        });

        View::composer('layouts.admin', function ($view): void {
            $systemName = 'Binance Ops Admin';
            $headerConnection = null;
            $headerLastSync = null;
            $headerNotifications = collect();

            try {
                if (Schema::hasTable('settings')) {
                    $systemName = Setting::getValue('system_name', 'Binance Ops Admin') ?: 'Binance Ops Admin';
                }
                if (Schema::hasTable('binance_connections')) {
                    $headerConnection = BinanceConnection::query()->where('enabled', true)->first()
                        ?? BinanceConnection::query()->first();
                }
                if (Schema::hasTable('sync_logs')) {
                    $headerLastSync = SyncLog::query()->where('status', SyncLog::STATUS_SUCCESS)->latest('finished_at')->first();
                    $headerNotifications = SyncLog::query()
                        ->with('binanceConnection:id,name')
                        ->latest('started_at')
                        ->limit(5)
                        ->get();
                }
            } catch (\Throwable) {
                // Evitar romper vistas durante migraciones iniciales
            }

            $view->with([
                'systemName' => $systemName,
                'headerConnection' => $headerConnection,
                'headerLastSync' => $headerLastSync,
                'headerNotifications' => $headerNotifications,
            ]);
        });
    }
}
