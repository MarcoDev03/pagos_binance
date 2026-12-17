<?php

namespace App\Providers;

use App\Models\BinanceConnection;
use App\Models\Setting;
use App\Models\SyncLog;
use App\Models\User;
use App\Services\LiveUpdates\AdminLiveStateService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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

        RateLimiter::for('admin-panel', fn (Request $request) => Limit::perMinute(120)->by('admin|'.($request->user()?->id ?: $request->ip())));
        RateLimiter::for('live-poll', fn (Request $request) => Limit::perMinute(300)->by('live|'.($request->user()?->id ?: $request->ip())));
        RateLimiter::for('sync-actions', fn (Request $request) => Limit::perMinute(10)->by('sync|'.($request->user()?->id ?: $request->ip())));

        app(AdminLiveStateService::class)->registerModelHooks();
        RateLimiter::for('shop-panel', fn (Request $request) => Limit::perMinute(120)->by('shop|'.($request->user()?->id ?: $request->ip())));
        RateLimiter::for('shop-actions', fn (Request $request) => Limit::perMinute(30)->by('shop-act|'.($request->user()?->id ?: $request->ip())));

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
                $user = auth()->user();
                if ($user && Schema::hasTable('binance_connections')) {
                    $headerConnection = BinanceConnection::resolveForUser($user, false);
                    $connectionIds = BinanceConnection::ownedIdsFor($user);

                    if (Schema::hasTable('sync_logs')) {
                        $headerLastSync = SyncLog::query()
                            ->whereIn('binance_connection_id', $connectionIds)
                            ->where('status', SyncLog::STATUS_SUCCESS)
                            ->latest('id')
                            ->first();
                        $headerNotifications = SyncLog::query()
                            ->with('binanceConnection:id,name')
                            ->whereIn('binance_connection_id', $connectionIds)
                            ->latest('id')
                            ->limit(5)
                            ->get();
                    }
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
