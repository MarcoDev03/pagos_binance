<?php

namespace Tests\Feature;

use App\Models\BinanceConnection;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Binance\BinanceApiService;
use App\Services\Binance\BinancePayService;
use App\Services\Binance\BinanceSyncService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BinanceAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $auditor;
    private BinanceConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $adminRole = Role::query()->where('name', 'super_admin')->firstOrFail();
        $auditorRole = Role::query()->where('name', 'auditor')->firstOrFail();

        $this->admin = User::query()->create([
            'name' => 'Admin Test',
            'email' => 'admin-test@example.com',
            'password' => Hash::make('SecretPass123'),
            'role_id' => $adminRole->id,
            'is_active' => true,
        ]);

        $this->auditor = User::query()->create([
            'name' => 'Auditor Test',
            'email' => 'auditor-test@example.com',
            'password' => Hash::make('SecretPass123'),
            'role_id' => $auditorRole->id,
            'is_active' => true,
        ]);

        $this->connection = BinanceConnection::query()->create([
            'name' => 'Test Connection',
            'api_key' => 'my_binance_api_key_123456',
            'api_secret_encrypted' => 'my_binance_secret_123456',
            'pay_api_key' => 'pay_cert_sn_123456',
            'pay_api_secret_encrypted' => 'pay_secret_123456',
            'environment' => 'production',
            'enabled_modules' => ['pay', 'p2p', 'spot', 'wallet'],
            'enabled' => true,
            'connection_status' => BinanceConnection::STATUS_CONNECTED,
        ]);
    }

    public function test_unauthenticated_users_cannot_access_admin_routes(): void
    {
        $this->get('/admin/dashboard')->assertRedirect('/login');
        $this->get('/admin/binance/configuration')->assertRedirect('/login');
        $this->get('/admin/transactions')->assertRedirect('/login');
    }

    public function test_role_permissions_restrict_auditor_from_configuration_and_users(): void
    {
        $this->actingAs($this->auditor)
            ->get('/admin/dashboard')
            ->assertOk();

        $this->actingAs($this->auditor)
            ->get('/admin/binance/configuration')
            ->assertForbidden();

        $this->actingAs($this->auditor)
            ->get('/admin/users')
            ->assertForbidden();
    }

    public function test_credentials_are_encrypted_in_database_and_not_exposed_in_configuration_view(): void
    {
        $rawRow = DB::table('binance_connections')->where('id', $this->connection->id)->first();
        $this->assertNotSame('my_binance_secret_123456', $rawRow->api_secret_encrypted);
        $this->assertNotSame('my_binance_api_key_123456', $rawRow->api_key);

        $response = $this->actingAs($this->admin)->get('/admin/binance/configuration');
        $response->assertOk();
        $response->assertDontSee('my_binance_secret_123456');
        $response->assertDontSee('my_binance_api_key_123456');
        $response->assertDontSee('pay_secret_123456');
    }

    public function test_sync_all_modules_stores_normalized_records_without_duplicates(): void
    {
        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => now()->getTimestampMs()], 200),
            'https://api.binance.com/api/v3/account*' => Http::response([
                'accountType' => 'SPOT',
                'canTrade' => false,
                'canWithdraw' => false,
                'permissions' => ['SPOT'],
                'balances' => [
                    ['asset' => 'USDT', 'free' => '1500.50000000', 'locked' => '100.00000000'],
                    ['asset' => 'BTC', 'free' => '0.25000000', 'locked' => '0.00000000'],
                ],
            ], 200),
            'https://api.binance.com/sapi/v1/pay/transactions*' => Http::response([
                'code' => '000000',
                'message' => 'success',
                'data' => [[
                    'orderType' => 'PAY',
                    'transactionId' => 'PAY_TX_1001',
                    'orderId' => 'ORD_PAY_1001',
                    'transactionTime' => now()->subHour()->getTimestampMs(),
                    'amount' => '125.50',
                    'currency' => 'USDT',
                    'note' => 'Suscripción mensual',
                ]],
            ], 200),
            'https://api.binance.com/sapi/v1/c2c/orderMatch/listUserOrderHistory*' => Http::response([
                'code' => '000000',
                'message' => 'success',
                'data' => [[
                    'orderNumber' => '20593847192837',
                    'tradeType' => 'BUY',
                    'asset' => 'USDT',
                    'fiat' => 'USD',
                    'amount' => '500.00',
                    'unitPrice' => '1.01',
                    'totalPrice' => '505.00',
                    'payMethodName' => 'Bank Transfer',
                    'counterPartNickName' => 'MerchantOne',
                    'orderStatus' => 'COMPLETED',
                    'createTime' => now()->subHours(2)->getTimestampMs(),
                    'updateTime' => now()->subHour()->getTimestampMs(),
                ]],
            ], 200),
            'https://api.binance.com/api/v3/allOrders*' => Http::response([[
                'symbol' => 'BTCUSDT',
                'orderId' => 987654321,
                'price' => '95000.00',
                'origQty' => '0.01000000',
                'executedQty' => '0.01000000',
                'cummulativeQuoteQty' => '950.00',
                'status' => 'FILLED',
                'type' => 'LIMIT',
                'side' => 'BUY',
                'time' => now()->subHours(3)->getTimestampMs(),
                'updateTime' => now()->subHours(3)->getTimestampMs(),
            ]], 200),
            'https://api.binance.com/api/v3/myTrades*' => Http::response([[
                'id' => 112233,
                'orderId' => 987654321,
                'commission' => '0.00001000',
                'commissionAsset' => 'BTC',
            ]], 200),
            'https://api.binance.com/sapi/v1/capital/deposit/hisrec*' => Http::response([[
                'id' => 'DEP_9001',
                'amount' => '300.00',
                'coin' => 'USDT',
                'network' => 'TRX',
                'status' => 1,
                'address' => 'TXYZ123456789',
                'txId' => '0xabc123deposit',
                'insertTime' => now()->subDays(1)->getTimestampMs(),
            ]], 200),
            'https://api.binance.com/sapi/v1/capital/withdraw/history*' => Http::response([[
                'id' => 'WDR_8001',
                'amount' => '50.00',
                'transactionFee' => '1.00',
                'coin' => 'USDT',
                'status' => 6,
                'address' => 'TXYZ987654321',
                'txId' => '0xdef456withdraw',
                'network' => 'TRX',
                'applyTime' => now()->subDays(1)->format('Y-m-d H:i:s'),
                'completeTime' => now()->subDays(1)->format('Y-m-d H:i:s'),
            ]], 200),
            'https://api.binance.com/sapi/v1/asset/transfer*' => Http::response([
                'total' => 1,
                'rows' => [[
                    'asset' => 'USDT',
                    'amount' => '200.00',
                    'type' => 'MAIN_FUNDING',
                    'status' => 'CONFIRMED',
                    'tranId' => 777888999,
                    'timestamp' => now()->subHours(5)->getTimestampMs(),
                ]],
            ], 200),
            'https://bpay.binanceapi.com/binancepay/openapi/v2/order/query' => Http::response([
                'status' => 'SUCCESS',
                'code' => '000000',
                'data' => [
                    'merchantTradeNo' => 'MTN_555',
                    'prepayId' => 'PREPAY_555',
                    'transactionId' => 'BPAY_555',
                    'orderAmount' => '45.00',
                    'currency' => 'USDT',
                    'status' => 'PAID',
                    'productName' => 'Servicio Premium',
                    'createTime' => now()->subMinutes(40)->getTimestampMs(),
                    'transactTime' => now()->subMinutes(39)->getTimestampMs(),
                ],
            ], 200),
        ]);

        /** @var BinanceSyncService $syncService */
        $syncService = app(BinanceSyncService::class);
        $syncService->syncAllEnabled($this->connection);

        // Segunda ejecución para verificar idempotencia (sin duplicados)
        $syncService->syncAllEnabled($this->connection);

        /** @var BinancePayService $payService */
        $payService = app(BinancePayService::class);
        $payRes = $payService->queryAndSyncMerchantOrder($this->connection, 'MTN_555');
        $this->assertTrue($payRes['synced']);

        $this->assertDatabaseHas('transactions', ['external_id' => 'PAY_TX_1001', 'module' => 'pay']);
        $this->assertDatabaseHas('transactions', ['external_id' => 'BPAY_555', 'module' => 'pay']);
        $this->assertDatabaseHas('transactions', ['external_id' => '20593847192837', 'module' => 'p2p']);
        $this->assertDatabaseHas('transactions', ['external_id' => 'BTCUSDT_987654321', 'module' => 'spot']);
        $this->assertDatabaseHas('transactions', ['external_id' => 'DEP_DEP_9001', 'module' => 'wallet']);
        $this->assertDatabaseHas('transactions', ['external_id' => 'WDR_WDR_8001', 'module' => 'wallet']);
        $this->assertDatabaseHas('transactions', ['external_id' => 'TRF_777888999', 'module' => 'wallet']);

        $this->assertSame(1, Transaction::query()->where('external_id', 'PAY_TX_1001')->count());
        $this->assertSame(1, Transaction::query()->where('external_id', '20593847192837')->count());
        $this->assertSame(1, Transaction::query()->where('external_id', 'DEP_DEP_9001')->count());

        // Verificar todas las rutas administrativas con datos reales en BD
        $routes = [
            '/admin/dashboard',
            '/admin/pay',
            '/admin/p2p',
            '/admin/spot',
            '/admin/wallet',
            '/admin/deposits',
            '/admin/withdrawals',
            '/admin/transfers',
            '/admin/transactions',
            '/admin/balances',
            '/admin/statistics',
            '/admin/reports',
            '/admin/synchronization',
            '/admin/binance/configuration',
            '/admin/users',
            '/admin/roles',
            '/admin/settings',
            '/admin/logs',
        ];

        foreach ($routes as $uri) {
            $this->actingAs($this->admin)->get($uri)->assertOk();
        }

        $firstTx = Transaction::query()->firstOrFail();
        $this->actingAs($this->admin)->get(route('admin.transactions.show', $firstTx))->assertOk();

        // Verificar exportaciones CSV y Excel
        $csvResponse = $this->actingAs($this->admin)->get(route('admin.transactions.export.csv'));
        $csvResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('content-type'));

        $xlsResponse = $this->actingAs($this->admin)->get(route('admin.reports.export.excel'));
        $xlsResponse->assertOk();
        $this->assertStringContainsString('application/vnd.ms-excel', (string) $xlsResponse->headers->get('content-type'));
    }

    public function test_test_connection_flags_security_warning_if_withdraw_permission_enabled(): void
    {
        Http::fake([
            'https://api.binance.com/api/v3/ping' => Http::response([], 200),
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => now()->getTimestampMs()], 200),
            'https://api.binance.com/api/v3/account*' => Http::response([
                'accountType' => 'SPOT',
                'canTrade' => false,
                'canWithdraw' => true,
                'permissions' => ['SPOT'],
                'balances' => [],
            ], 200),
        ]);

        /** @var BinanceApiService $api */
        $api = app(BinanceApiService::class);
        $result = $api->testConnection($this->connection);

        $this->assertTrue($result['ok']);
        $this->assertNotEmpty($result['warnings']);
    }

    public function test_login_user_crud_roles_settings_and_sync_dispatch_work_end_to_end(): void
    {
        // Login POST
        $this->post('/login', [
            'email' => 'admin-test@example.com',
            'password' => 'SecretPass123',
        ])->assertRedirect('/admin/dashboard');

        $this->assertDatabaseHas('system_logs', ['action' => 'login_success', 'module' => 'auth']);

        // Create User
        $operatorRole = Role::query()->where('name', 'operator')->firstOrFail();
        $this->actingAs($this->admin)->post('/admin/users', [
            'name' => 'Nuevo Operador',
            'email' => 'operador@example.com',
            'password' => 'Operator123',
            'password_confirmation' => 'Operator123',
            'role_id' => $operatorRole->id,
            'is_active' => '1',
        ])->assertRedirect('/admin/users');

        $created = User::query()->where('email', 'operador@example.com')->firstOrFail();
        $this->assertTrue($created->is_active);

        // Update Settings
        $this->actingAs($this->admin)->put('/admin/settings', [
            'system_name' => 'Binance Ops Prod',
            'auto_sync_enabled' => '1',
            'sync_interval_minutes' => 10,
            'sync_lookback_days' => 45,
            'spot_symbols' => 'BTCUSDT, ETHUSDT, SOLUSDT',
        ])->assertRedirect('/admin/settings');

        $this->assertDatabaseHas('settings', ['key' => 'system_name', 'value' => 'Binance Ops Prod']);

        // Update Connection Configuration
        $this->actingAs($this->admin)->put(route('admin.binance.update', $this->connection), [
            'name' => 'Conexión Principal',
            'environment' => 'production',
            'enabled_modules' => ['pay', 'p2p', 'spot', 'wallet'],
            'enabled' => '1',
        ])->assertRedirect('/admin/binance/configuration');

        // Synchronization JSON status endpoint
        $this->actingAs($this->admin)->getJson('/admin/synchronization/status')
            ->assertOk()
            ->assertJsonStructure(['pending_jobs', 'running_count', 'logs']);
    }
}
