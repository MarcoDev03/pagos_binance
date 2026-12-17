<?php

use App\Http\Controllers\Admin\AdminLiveUpdateController;
use App\Http\Controllers\Admin\AdminOrderController;
use App\Http\Controllers\Admin\AdminSalesController;
use App\Http\Controllers\Admin\BalanceController;
use App\Http\Controllers\Admin\BinanceConnectionController;
use App\Http\Controllers\Admin\BinanceInternalTransferController;
use App\Http\Controllers\Admin\BinancePayController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DepositController;
use App\Http\Controllers\Admin\OcrTestController;
use App\Http\Controllers\Admin\P2PController;
use App\Http\Controllers\Admin\ProductController;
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
use App\Http\Controllers\Auth\PasswordChangeController;
use App\Http\Controllers\Shop\ShopController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Sistema estrictamente privado: sin página pública ni landing page
Route::get('/', function () {
    if (! Auth::check()) {
        return redirect()->route('login');
    }

    return Auth::user()->hasPermission('dashboard.view')
        ? redirect()->route('admin.dashboard')
        : redirect()->route('compras.index');
})->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1')->name('login.attempt');
});

Route::post('/logout', [LoginController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::get('/cambiar-contrasena', [PasswordChangeController::class, 'showForm'])->name('password.change.form');
    Route::post('/cambiar-contrasena', [PasswordChangeController::class, 'update'])->name('password.change.update');
});

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'active', 'password.changed', 'throttle:admin-panel'])
    ->group(function (): void {
        Route::get('/dashboard', [DashboardController::class, 'index'])
            ->middleware('permission:dashboard.view')
            ->name('dashboard');

        Route::get('/live-updates/snapshot', [AdminLiveUpdateController::class, 'snapshot'])
            ->withoutMiddleware('throttle:admin-panel')
            ->middleware('throttle:live-poll')
            ->name('live-updates.snapshot');

        // Configuración API de Binance y módulo Binance — Transferencias internas
        Route::prefix('binance')->name('binance.')->group(function (): void {
            Route::get('/', [BinanceInternalTransferController::class, 'index'])
                ->middleware('permission:binance.internal.view')
                ->name('internal.index');

            Route::post('/sync', [BinanceInternalTransferController::class, 'syncNow'])
                ->middleware(['permission:binance.internal.view', 'permission:sync.run', 'throttle:sync-actions'])
                ->name('internal.sync');

            Route::get('/export/csv', [BinanceInternalTransferController::class, 'exportCsv'])
                ->middleware('permission:binance.internal.view')
                ->name('internal.export.csv');

            Route::get('/configuration', [BinanceConnectionController::class, 'index'])
                ->middleware('permission:binance.configure')
                ->name('configuration');

            Route::put('/connections/{connection}', [BinanceConnectionController::class, 'update'])
                ->middleware('permission:binance.configure')
                ->name('update');

            Route::post('/test-connection/{connection}', [BinanceConnectionController::class, 'testConnection'])
                ->middleware(['permission:binance.test', 'throttle:sync-actions'])
                ->name('test');

            Route::post('/disconnect/{connection}', [BinanceConnectionController::class, 'disconnect'])
                ->middleware('permission:binance.configure')
                ->name('disconnect');
        });

        // Binance Pay
        Route::prefix('pay')->name('pay.')->middleware('permission:pay.view')->group(function (): void {
            Route::get('/', [BinancePayController::class, 'index'])->name('index');
            Route::post('/sync', [BinancePayController::class, 'syncNow'])
                ->middleware(['permission:sync.run', 'throttle:sync-actions'])
                ->name('sync');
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
            Route::post('/sync', [BalanceController::class, 'syncNow'])
                ->middleware(['permission:sync.run', 'throttle:sync-actions'])
                ->name('sync');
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
                ->middleware(['permission:sync.run', 'throttle:sync-actions'])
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
            Route::put('/binance-pay', [SettingController::class, 'updateBinancePay'])->name('binance-pay.update');
            Route::get('/binance-pay/qr', [SettingController::class, 'showMyQrImage'])->name('binance-pay.qr');
            Route::delete('/binance-pay/qr', [SettingController::class, 'deleteBinancePayQr'])->name('binance-pay.qr.delete');
        });

        Route::get('/payment-settings', [SettingController::class, 'paymentSettings'])
            ->middleware('permission:settings.manage')
            ->name('payment-settings.index');

        // Gestión administrativa de Productos, Pedidos y Ventas
        Route::prefix('products')->name('products.')->middleware('permission:products.manage')->group(function (): void {
            Route::get('/', [ProductController::class, 'index'])->name('index');
            Route::post('/', [ProductController::class, 'store'])->name('store');
            Route::put('/{product}', [ProductController::class, 'update'])->name('update');
            Route::patch('/{product}/toggle', [ProductController::class, 'toggleStatus'])->name('toggle');
            Route::delete('/{product}', [ProductController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('sales')->name('sales.')->middleware('permission:orders.manage')->group(function (): void {
            Route::get('/', [AdminSalesController::class, 'index'])->name('index');
            Route::get('/export/csv', [AdminSalesController::class, 'exportCsv'])->name('export.csv');
        });

        Route::prefix('orders')->name('orders.')->middleware('permission:orders.manage')->group(function (): void {
            Route::get('/', [AdminOrderController::class, 'index'])->name('index');
            Route::get('/notifications', [AdminOrderController::class, 'notifications'])
                ->withoutMiddleware('throttle:admin-panel')
                ->middleware('throttle:live-poll')
                ->name('notifications');
            Route::post('/notifications/ack', [AdminOrderController::class, 'ackNotifications'])->name('notifications.ack');
            Route::get('/{order}', [AdminOrderController::class, 'show'])->name('show');
            Route::get('/{order}/comprobante/{verificationRequest}', [AdminOrderController::class, 'receiptImage'])->name('receipt');
            Route::post('/{order}/retry-verification', [AdminOrderController::class, 'retryVerification'])->name('retry');
            Route::post('/{order}/complete', [AdminOrderController::class, 'complete'])->name('complete');
            Route::post('/{order}/cancel', [AdminOrderController::class, 'cancel'])->name('cancel');
            Route::post('/{order}/reject', [AdminOrderController::class, 'reject'])->name('reject');
            Route::delete('/{order}', [AdminOrderController::class, 'destroy'])->name('destroy');
        });

        Route::get('/logs', [SystemLogController::class, 'index'])
            ->middleware('permission:logs.view')
            ->name('logs.index');

        // Herramienta independiente de pruebas OCR (Tesseract)
        Route::prefix('ocr-test')
            ->name('ocr-test.')
            ->middleware('permission:dashboard.view|pay.view|binance.internal.view|orders.manage|products.manage|settings.manage')
            ->group(function (): void {
                Route::get('/', [OcrTestController::class, 'index'])->name('index');
                Route::post('/analyze', [OcrTestController::class, 'analyze'])
                    ->middleware('throttle:sync-actions')
                    ->name('analyze');
            });
    });

// Módulo de Compras (accesible para Usuario de Compras y Superusuario)
Route::prefix('compras')
    ->name('compras.')
    ->middleware(['auth', 'active', 'password.changed', 'throttle:shop-panel'])
    ->group(function (): void {
        Route::middleware('permission:shop.view')->group(function (): void {
            Route::get('/', [ShopController::class, 'index'])->name('index');
            Route::post('/carrito/agregar', [ShopController::class, 'addToCart'])->name('cart.add');
            Route::patch('/carrito/{product}', [ShopController::class, 'updateCart'])->name('cart.update');
            Route::delete('/carrito/{product}', [ShopController::class, 'removeFromCart'])->name('cart.remove');
            Route::post('/carrito/vaciar', [ShopController::class, 'clearCart'])->name('cart.clear');
            Route::post('/checkout', [ShopController::class, 'checkout'])->middleware('throttle:shop-actions')->name('checkout');
            Route::get('/productos/{product}/imagen', [ShopController::class, 'productImage'])->name('products.image');
            Route::get('/qr-binance-pay', [ShopController::class, 'payQrImage'])->name('qr-image');
            Route::get('/live-updates/snapshot', [ShopController::class, 'liveSnapshot'])
                ->withoutMiddleware('throttle:shop-panel')
                ->middleware('throttle:live-poll')
                ->name('live-updates.snapshot');
        });

        Route::middleware('permission:shop.orders.own')->group(function (): void {
            Route::post('/verificar', [ShopController::class, 'verifyCheckoutReceipt'])
                ->middleware('throttle:shop-actions')
                ->name('checkout.verify');
            Route::get('/mis-pedidos', [ShopController::class, 'myOrders'])->name('orders.index');
            Route::get('/mis-pedidos/{order}', [ShopController::class, 'showMyOrder'])->name('orders.show');
            Route::get('/mis-pedidos/{order}/estado', [ShopController::class, 'orderStatus'])->name('orders.status');
            Route::post('/mis-pedidos/{order}/verificar', [ShopController::class, 'submitVerification'])
                ->middleware('throttle:shop-actions')
                ->name('orders.verify');
        });
    });
