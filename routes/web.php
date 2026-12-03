<?php

use App\Http\Controllers\Admin\BalanceController;
use App\Http\Controllers\Admin\BinanceConnectionController;
use App\Http\Controllers\Admin\BinancePayController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DepositController;
use App\Http\Controllers\Admin\P2PController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SpotController;
use App\Http\Controllers\Admin\StatisticsController;
use App\Http\Controllers\Admin\SynchronizationController;
use App\Http\Controllers\Admin\SystemLogController;
use App\Http\Controllers\Admin\TransactionController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WalletController;
use App\Http\Controllers\Admin\WithdrawalController;
use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Sistema estrictamente privado: sin página pública ni landing page
Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('admin.dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1')->name('login.attempt');
});

Route::post('/logout', [LoginController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'active', 'throttle:120,1'])
    ->group(function (): void {
        Route::get('/dashboard', [DashboardController::class, 'index'])
            ->middleware('permission:dashboard.view')
            ->name('dashboard');

        // Configuración API de Binance
        Route::prefix('binance')->name('binance.')->group(function (): void {
            Route::get('/configuration', [BinanceConnectionController::class, 'index'])
                ->middleware('permission:binance.configure')
                ->name('configuration');

            Route::put('/connections/{connection}', [BinanceConnectionController::class, 'update'])
                ->middleware('permission:binance.configure')
                ->name('update');

            Route::post('/test-connection/{connection}', [BinanceConnectionController::class, 'testConnection'])
                ->middleware(['permission:binance.test', 'throttle:10,1'])
                ->name('test');
        });

        // Binance Pay
        Route::prefix('pay')->name('pay.')->middleware('permission:pay.view')->group(function (): void {
            Route::get('/', [BinancePayController::class, 'index'])->name('index');
            Route::post('/query-order', [BinancePayController::class, 'queryOrder'])->middleware('throttle:20,1')->name('query');
            Route::get('/export/csv', [BinancePayController::class, 'exportCsv'])->name('export.csv');
        });

        // Binance P2P / C2C
        Route::prefix('p2p')->name('p2p.')->middleware('permission:p2p.view')->group(function (): void {
            Route::get('/', [P2PController::class, 'index'])->name('index');
            Route::get('/export/csv', [P2PController::class, 'exportCsv'])->name('export.csv');
        });

        // Trading Spot
        Route::prefix('spot')->name('spot.')->middleware('permission:spot.view')->group(function (): void {
            Route::get('/', [SpotController::class, 'index'])->name('index');
            Route::get('/export/csv', [SpotController::class, 'exportCsv'])->name('export.csv');
        });

        // Billetera, Depósitos, Retiros y Transferencias
        Route::prefix('wallet')->name('wallet.')->middleware('permission:wallet.view')->group(function (): void {
            Route::get('/', [WalletController::class, 'index'])->name('index');
            Route::get('/export/csv', [WalletController::class, 'exportCsv'])->name('export.csv');
        });

        Route::get('/transfers', [WalletController::class, 'transfers'])
            ->middleware('permission:wallet.view')
            ->name('transfers.index');

        Route::prefix('deposits')->name('deposits.')->middleware('permission:wallet.view')->group(function (): void {
            Route::get('/', [DepositController::class, 'index'])->name('index');
            Route::get('/export/csv', [DepositController::class, 'exportCsv'])->name('export.csv');
        });

        Route::prefix('withdrawals')->name('withdrawals.')->middleware('permission:wallet.view')->group(function (): void {
            Route::get('/', [WithdrawalController::class, 'index'])->name('index');
            Route::get('/export/csv', [WithdrawalController::class, 'exportCsv'])->name('export.csv');
        });

        // Historial unificado de transacciones
        Route::prefix('transactions')->name('transactions.')->middleware('permission:transactions.view')->group(function (): void {
            Route::get('/', [TransactionController::class, 'index'])->name('index');
            Route::get('/export/csv', [TransactionController::class, 'exportCsv'])
                ->middleware('permission:transactions.export')
                ->name('export.csv');
            Route::get('/export/excel', [TransactionController::class, 'exportExcel'])
                ->middleware('permission:transactions.export')
                ->name('export.excel');
            Route::get('/{transaction}', [TransactionController::class, 'show'])->name('show');
        });

        // Balances de activos
        Route::prefix('balances')->name('balances.')->middleware('permission:balances.view')->group(function (): void {
            Route::get('/', [BalanceController::class, 'index'])->name('index');
            Route::get('/export/csv', [BalanceController::class, 'exportCsv'])->name('export.csv');
        });

        // Estadísticas y Reportes
        Route::get('/statistics', [StatisticsController::class, 'index'])
            ->middleware('permission:statistics.view')
            ->name('statistics.index');

        Route::prefix('reports')->name('reports.')->middleware('permission:reports.view')->group(function (): void {
            Route::get('/', [ReportController::class, 'index'])->name('index');
            Route::get('/export/csv', [ReportController::class, 'exportCsv'])
                ->middleware('permission:reports.export')
                ->name('export.csv');
            Route::get('/export/excel', [ReportController::class, 'exportExcel'])
                ->middleware('permission:reports.export')
                ->name('export.excel');
        });

        // Sincronización
        Route::prefix('synchronization')->name('synchronization.')->middleware('permission:sync.view')->group(function (): void {
            Route::get('/', [SynchronizationController::class, 'index'])->name('index');
            Route::get('/status', [SynchronizationController::class, 'status'])->name('status');
            Route::post('/run', [SynchronizationController::class, 'run'])
                ->middleware(['permission:sync.run', 'throttle:10,1'])
                ->name('run');
        });

        // Usuarios, Roles, Configuración general y Logs
        Route::prefix('users')->name('users.')->middleware('permission:users.manage')->group(function (): void {
            Route::get('/', [UserController::class, 'index'])->name('index');
            Route::post('/', [UserController::class, 'store'])->name('store');
            Route::put('/{user}', [UserController::class, 'update'])->name('update');
            Route::delete('/{user}', [UserController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('roles')->name('roles.')->middleware('permission:roles.manage')->group(function (): void {
            Route::get('/', [RoleController::class, 'index'])->name('index');
            Route::put('/{role}', [RoleController::class, 'update'])->name('update');
        });

        Route::prefix('settings')->name('settings.')->middleware('permission:settings.manage')->group(function (): void {
            Route::get('/', [SettingController::class, 'index'])->name('index');
            Route::put('/', [SettingController::class, 'update'])->name('update');
        });

        Route::get('/logs', [SystemLogController::class, 'index'])
            ->middleware('permission:logs.view')
            ->name('logs.index');
    });
