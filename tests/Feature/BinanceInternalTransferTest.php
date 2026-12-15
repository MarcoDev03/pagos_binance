<?php

namespace Tests\Feature;

use App\Models\BinanceConnection;
use App\Models\BinanceInternalTransfer;
use App\Models\PayOrder;
use App\Models\Role;
use App\Models\SyncLog;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Binance\BinanceInternalTransferService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BinanceInternalTransferTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private BinanceConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seed(RolePermissionSeeder::class);

        $superAdminRole = Role::query()->where('name', 'super_admin')->firstOrFail();
        $customerRole = Role::query()->where('name', 'customer')->firstOrFail();

        $this->admin = User::query()->create([
            'name' => 'Admin Binance',
            'email' => 'admin-internal@example.com',
            'password' => Hash::make('AdminPass123'),
            'role_id' => $superAdminRole->id,
            'is_active' => true,
        ]);

        $this->customer = User::query()->create([
            'name' => 'Cliente Test',
            'email' => 'cliente-internal@example.com',
            'password' => Hash::make('ClientePass123'),
            'role_id' => $customerRole->id,
            'is_active' => true,
        ]);

        $this->connection = BinanceConnection::query()->create([
            'name' => 'Binance Main',
            'api_key' => 'test_key_internal_123',
            'api_secret_encrypted' => 'test_secret_internal_123',
            'environment' => BinanceConnection::ENV_PRODUCTION,
            'enabled_modules' => ['pay', 'spot', 'wallet'],
            'enabled' => true,
            'connection_status' => BinanceConnection::STATUS_CONNECTED,
        ]);
    }

    public function test_binance_internal_routes_permissions_and_sidebar_coexist_with_binance_pay(): void
    {
        // El cliente no tiene acceso al módulo administrativo /admin/binance
        $this->actingAs($this->customer)->get(route('admin.binance.internal.index'))->assertForbidden();
        $this->actingAs($this->customer)->post(route('admin.binance.internal.sync'))->assertForbidden();

        // /admin/pay continúa funcionando intacto
        $this->actingAs($this->admin)
            ->get(route('admin.pay.index'))
            ->assertOk()
            ->assertSee('Historial de Cuenta')
            ->assertSee('/sapi/v1/pay/transactions');

        // /admin/binance abre la nueva vista independiente y el sidebar conserva Binance Transf y Binance
        $this->actingAs($this->admin)
            ->get(route('admin.binance.internal.index'))
            ->assertOk()
            ->assertSee('Binance — Transferencias internas')
            ->assertSee('/sapi/v1/capital/deposit/hisrec')
            ->assertSee('<span>Binance Transf</span>', false)
            ->assertSee('<span>Binance</span>', false);
    }

    public function test_sync_queries_deposit_hisrec_excludes_blockchain_avoids_duplicates_and_keeps_pay_isolated(): void
    {
        $nowMs = now()->getTimestampMs();

        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => $nowMs], 200),
            'https://api.binance.com/sapi/v1/capital/deposit/hisrec*' => Http::response([
                // 1. Transferencia interna con transferType = 1 y txId con referencia específica
                [
                    'id' => 'INT_DEP_1001',
                    'amount' => '15.50000000',
                    'coin' => 'USDT',
                    'network' => 'TRX',
                    'status' => 1,
                    'address' => 'TReceiverAddress123',
                    'addressTag' => '',
                    'txId' => 'Off-chain transfer REF99887766',
                    'insertTime' => $nowMs - 60000,
                    'completeTime' => $nowMs - 55000,
                    'transferType' => 1,
                    'confirmTimes' => '1/1',
                    'unlockConfirm' => 0,
                    'walletType' => 0,
                    'sourceAddress' => 'TSenderInternalSource',
                ],
                // 2. Transferencia interna con txId genérico "Off-chain transfer" (sin referencia del remitente)
                [
                    'id' => 'INT_DEP_1002',
                    'amount' => '5.00000000',
                    'coin' => 'USDC',
                    'network' => 'BSC',
                    'status' => 6,
                    'address' => '0xReceiverAddr',
                    'addressTag' => '',
                    'txId' => 'Off-chain transfer',
                    'insertTime' => $nowMs - 30000,
                    'transferType' => 1,
                    'confirmTimes' => '1/1',
                    'walletType' => 1,
                ],
                // 3. Depósito blockchain externo (transferType = 0 con hash) -> DEBE EXCLUIRSE
                [
                    'id' => 'CHAIN_DEP_9999',
                    'amount' => '250.00000000',
                    'coin' => 'USDT',
                    'network' => 'ETH',
                    'status' => 1,
                    'address' => '0xMyWallet',
                    'addressTag' => '',
                    'txId' => '0xabcdef1234567890abcdef1234567890abcdef1234567890abcdef1234567890',
                    'insertTime' => $nowMs - 10000,
                    'transferType' => 0,
                    'confirmTimes' => '12/12',
                    'walletType' => 0,
                ],
            ], 200),
            'https://api.binance.com/sapi/v1/pay/transactions*' => Http::response([
                'code' => '000000',
                'data' => [],
            ], 200),
        ]);

        // Primera sincronización desde /admin/binance/sync
        $this->actingAs($this->admin)
            ->post(route('admin.binance.internal.sync'))
            ->assertRedirect(route('admin.binance.internal.index'))
            ->assertSessionHas('success');

        // Confirmar que SOLO consultó /sapi/v1/capital/deposit/hisrec (con coin=USDT, includeSource=true y rango <= 90 días) y NO /sapi/v1/pay/transactions
        Http::assertSent(function (HttpClientRequest $request): bool {
            return str_contains($request->url(), '/sapi/v1/capital/deposit/hisrec')
                && str_contains($request->url(), 'coin=USDT')
                && str_contains($request->url(), 'includeSource=true');
        });
        Http::assertNotSent(function (HttpClientRequest $request): bool {
            return str_contains($request->url(), '/sapi/v1/pay/transactions');
        });

        // Solo se guardaron las 2 transferencias internas en binance_internal_transfers (blockchain excluido)
        $this->assertSame(2, BinanceInternalTransfer::query()->count());
        $this->assertDatabaseMissing('binance_internal_transfers', ['binance_deposit_id' => 'CHAIN_DEP_9999']);
        $this->assertDatabaseHas('binance_internal_transfers', [
            'binance_deposit_id' => 'INT_DEP_1001',
            'verifiable_reference' => 'REF99887766',
            'source_address' => 'TSenderInternalSource',
            'status_label' => 'SUCCESS',
            'coin' => 'USDT',
        ]);
        $this->assertDatabaseHas('binance_internal_transfers', [
            'binance_deposit_id' => 'INT_DEP_1002',
            'tx_id' => 'Off-chain transfer',
            'verifiable_reference' => null,
            'status_label' => 'CREDITED_CANNOT_WITHDRAW',
            'coin' => 'USDC',
        ]);

        // No se mezclaron datos en tablas de Binance Pay
        $this->assertSame(0, Transaction::query()->where('module', Transaction::MODULE_PAY)->count());
        $this->assertSame(0, PayOrder::query()->count());

        // Segunda sincronización: actualiza sin crear duplicados
        $this->actingAs($this->admin)
            ->post(route('admin.binance.internal.sync'))
            ->assertRedirect(route('admin.binance.internal.index'))
            ->assertSessionHas('success');

        $this->assertSame(2, BinanceInternalTransfer::query()->count());

        // Estadísticas, filtros y exportación CSV funcionan sobre la nueva tabla
        $this->actingAs($this->admin)
            ->get(route('admin.binance.internal.index', ['coin' => 'USDT']))
            ->assertOk()
            ->assertSee('INT_DEP_1001')
            ->assertSee('REF99887766')
            ->assertSee('TSenderInternalSource')
            ->assertSee('15.5 USDT')
            ->assertDontSee('INT_DEP_1002');

        $this->actingAs($this->admin)
            ->get(route('admin.binance.internal.index', ['status' => 'CREDITED_CANNOT_WITHDRAW']))
            ->assertOk()
            ->assertSee('INT_DEP_1002')
            ->assertDontSee('INT_DEP_1001');

        $this->actingAs($this->admin)
            ->get(route('admin.binance.internal.export.csv'))
            ->assertOk();

        // Método preparado para futura verificación de compras exige referencia real e importe exacto
        $service = app(BinanceInternalTransferService::class);
        $validCheck = $service->findVerifiableTransferForPurchase('REF99887766', '15.5', 'USDT');
        $this->assertTrue($validCheck['verifiable']);
        $this->assertSame('INT_DEP_1001', $validCheck['transfer']?->binance_deposit_id);

        $wrongRefCheck = $service->findVerifiableTransferForPurchase('CODIGO_INEXISTENTE', '15.5', 'USDT');
        $this->assertFalse($wrongRefCheck['verifiable']);

        $wrongAmountCheck = $service->findVerifiableTransferForPurchase('REF99887766', '10', 'USDT');
        $this->assertFalse($wrongAmountCheck['verifiable']);
    }

    public function test_sync_differentiates_empty_hisrec_response_from_api_error(): void
    {
        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => now()->getTimestampMs()], 200),
            'https://api.binance.com/sapi/v1/capital/deposit/hisrec*' => Http::response([], 200),
        ]);

        // Consulta exitosa sin transferencias -> status success + info (sin simular movimientos)
        $this->actingAs($this->admin)
            ->post(route('admin.binance.internal.sync'))
            ->assertRedirect(route('admin.binance.internal.index'))
            ->assertSessionHas('info');

        $this->assertDatabaseHas('sync_logs', [
            'module' => BinanceInternalTransferService::SYNC_MODULE,
            'status' => SyncLog::STATUS_SUCCESS,
            'records_found' => 0,
        ]);
        $this->assertSame(0, BinanceInternalTransfer::query()->count());
    }

    public function test_sync_api_failure_records_failed_sync_log_and_returns_error(): void
    {
        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => now()->getTimestampMs()], 200),
            'https://api.binance.com/sapi/v1/capital/deposit/hisrec*' => Http::response(['code' => -1001, 'msg' => 'Internal error'], 500),
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.binance.internal.sync'))
            ->assertRedirect(route('admin.binance.internal.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('sync_logs', [
            'module' => BinanceInternalTransferService::SYNC_MODULE,
            'status' => SyncLog::STATUS_FAILED,
        ]);
    }

    public function test_maps_documented_statuses_including_rejected_and_handles_permission_errors(): void
    {
        $nowMs = now()->getTimestampMs();

        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => $nowMs], 200),
            'https://api.binance.com/sapi/v1/capital/deposit/hisrec*' => Http::response([
                [
                    'id' => 'INT_2USDT_OK',
                    'amount' => '2.00000000',
                    'coin' => 'USDT',
                    'network' => 'BSC',
                    'status' => 1,
                    'txId' => 'Off-chain transfer 998811',
                    'insertTime' => $nowMs - 10000,
                    'completeTime' => $nowMs - 5000,
                    'transferType' => 1,
                ],
                [
                    'id' => 'INT_REJ_02',
                    'amount' => '3.00000000',
                    'coin' => 'USDT',
                    'network' => 'TRX',
                    'status' => 2,
                    'txId' => 'Off-chain transfer',
                    'insertTime' => $nowMs - 20000,
                    'transferType' => 1,
                ],
            ], 200),
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.binance.internal.sync'))
            ->assertRedirect(route('admin.binance.internal.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('binance_internal_transfers', [
            'binance_deposit_id' => 'INT_2USDT_OK',
            'amount' => '2.00000000',
            'network' => 'BSC',
            'status_label' => BinanceInternalTransfer::STATUS_SUCCESS,
        ]);
        $this->assertDatabaseHas('binance_internal_transfers', [
            'binance_deposit_id' => 'INT_REJ_02',
            'status_label' => BinanceInternalTransfer::STATUS_REJECTED,
            'completed_at' => null,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.binance.internal.index'))
            ->assertOk()
            ->assertSee('INT_2USDT_OK')
            ->assertSee('+2')
            ->assertSee('BSC')
            ->assertSee('Exitoso (1)')
            ->assertSee('Rechazado (2)');
    }

    public function test_sync_handles_insufficient_permissions_error_cleanly(): void
    {
        $nowMs = now()->getTimestampMs();

        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => $nowMs], 200),
            'https://api.binance.com/sapi/v1/capital/deposit/hisrec*' => Http::response([
                'code' => -2015,
                'msg' => 'Invalid API-key, IP, or permissions for action',
            ], 401),
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.binance.internal.sync'))
            ->assertRedirect(route('admin.binance.internal.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('sync_logs', [
            'module' => BinanceInternalTransferService::SYNC_MODULE,
            'status' => SyncLog::STATUS_FAILED,
        ]);
    }
}
