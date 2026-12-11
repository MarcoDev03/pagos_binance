<?php

namespace Tests\Feature;

use App\Models\BinanceConnection;
use App\Models\BinanceInternalTransfer;
use App\Models\PaymentSetting;
use App\Models\Role;
use App\Models\SyncLog;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SecondAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MultiAdminBinanceIsolationTest extends TestCase
{
    use RefreshDatabase;

    private User $primaryAdmin;
    private User $secondAdmin;
    private BinanceConnection $primaryConnection;
    private BinanceConnection $secondConnection;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seed(RolePermissionSeeder::class);

        $adminRole = Role::query()->where('name', 'super_admin')->firstOrFail();

        $this->primaryAdmin = User::query()->create([
            'name' => 'Administrador Principal',
            'email' => 'admin@binanceadmin.local',
            'password' => Hash::make('PrimarySecret123'),
            'role_id' => $adminRole->id,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->primaryConnection = BinanceConnection::query()->create([
            'user_id' => $this->primaryAdmin->id,
            'name' => 'Conexión Principal Binance',
            'api_key' => 'PRIMARY_ADMIN_API_KEY_123456',
            'api_secret_encrypted' => 'PRIMARY_ADMIN_SECRET_KEY_123456',
            'environment' => BinanceConnection::ENV_PRODUCTION,
            'enabled_modules' => ['pay', 'p2p', 'spot', 'wallet'],
            'enabled' => true,
            'connection_status' => BinanceConnection::STATUS_CONNECTED,
        ]);

        $this->seed(SecondAdminSeeder::class);

        $this->secondAdmin = User::query()->where('email', 'usuario2@gmail.com')->firstOrFail();
        $this->secondConnection = BinanceConnection::query()->where('user_id', $this->secondAdmin->id)->firstOrFail();
    }

    public function test_second_admin_is_seeded_hashed_must_change_password_and_can_update_password(): void
    {
        $this->assertTrue($this->secondAdmin->is_active);
        $this->assertTrue($this->secondAdmin->must_change_password);
        $this->assertSame('super_admin', $this->secondAdmin->role?->name);
        $this->assertNotSame('usuario2123', $this->secondAdmin->getAuthPassword());
        $this->assertTrue(Hash::check('usuario2123', $this->secondAdmin->getAuthPassword()));

        // Login con clave temporal redirige a cambio obligatorio de contraseña
        $this->post('/login', [
            'email' => 'usuario2@gmail.com',
            'password' => 'usuario2123',
        ])->assertRedirect(route('password.change.form'));

        // Mientras no cambie contraseña, acceso al panel redirige al formulario de cambio
        $this->actingAs($this->secondAdmin)
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('password.change.form'));

        // Cambiar contraseña con validaciones
        $this->actingAs($this->secondAdmin)
            ->post(route('password.change.update'), [
                'current_password' => 'usuario2123',
                'password' => 'NuevaClaveSegura987',
                'password_confirmation' => 'NuevaClaveSegura987',
            ])
            ->assertRedirect(route('admin.dashboard'));

        $this->secondAdmin->refresh();
        $this->assertFalse($this->secondAdmin->must_change_password);
        $this->assertTrue(Hash::check('NuevaClaveSegura987', $this->secondAdmin->getAuthPassword()));

        // Administrador principal sigue intacto
        $this->assertSame('PRIMARY_ADMIN_API_KEY_123456', $this->primaryConnection->fresh()->api_key);
    }

    public function test_second_admin_can_configure_test_replace_and_disconnect_own_binance_connection(): void
    {
        $this->secondAdmin->update(['must_change_password' => false]);

        $this->actingAs($this->secondAdmin)
            ->get(route('admin.binance.configuration'))
            ->assertOk()
            ->assertSee('usuario2@gmail.com')
            ->assertDontSee('PRIMARY_ADMIN_API_KEY_123456')
            ->assertDontSee('PRIMARY_ADMIN_SECRET_KEY_123456');

        // Guardar credenciales propias
        $this->actingAs($this->secondAdmin)
            ->put(route('admin.binance.update', $this->secondConnection), [
                'name' => 'Binance Admin Dos',
                'environment' => 'production',
                'api_key' => 'SECOND_ADMIN_API_KEY_999999',
                'api_secret' => 'SECOND_ADMIN_SECRET_KEY_999999',
                'enabled' => '1',
                'enabled_modules' => ['pay', 'spot'],
            ])
            ->assertRedirect(route('admin.binance.configuration'));

        $rawSecond = DB::table('binance_connections')->where('id', $this->secondConnection->id)->first();
        $this->assertNotSame('SECOND_ADMIN_API_KEY_999999', $rawSecond->api_key);
        $this->assertNotSame('SECOND_ADMIN_SECRET_KEY_999999', $rawSecond->api_secret_encrypted);
        $this->assertSame('SECOND_ADMIN_API_KEY_999999', $this->secondConnection->fresh()->api_key);

        // Secret nunca se expone en HTML ni siquiera al propio propietario
        $this->actingAs($this->secondAdmin)
            ->get(route('admin.binance.configuration'))
            ->assertOk()
            ->assertDontSee('SECOND_ADMIN_SECRET_KEY_999999')
            ->assertDontSee('SECOND_ADMIN_API_KEY_999999');

        // Probar autenticación usando su propia API Key
        Http::fake([
            'https://api.binance.com/api/v3/ping' => Http::response([], 200),
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => now()->getTimestampMs()], 200),
            'https://api.binance.com/api/v3/account*' => function (HttpClientRequest $req) {
                $this->assertSame('SECOND_ADMIN_API_KEY_999999', $req->header('X-MBX-APIKEY')[0] ?? null);

                return Http::response([
                    'accountType' => 'SPOT',
                    'canTrade' => false,
                    'canWithdraw' => false,
                    'permissions' => ['SPOT'],
                    'balances' => [['asset' => 'USDT', 'free' => '5.00', 'locked' => '0.00']],
                ], 200);
            },
        ]);

        $this->actingAs($this->secondAdmin)
            ->post(route('admin.binance.test', $this->secondConnection))
            ->assertRedirect(route('admin.binance.configuration'))
            ->assertSessionHas('success');

        $this->assertSame(BinanceConnection::STATUS_CONNECTED, $this->secondConnection->fresh()->connection_status);
        // Administrador principal sigue intacto
        $this->assertSame('PRIMARY_ADMIN_API_KEY_123456', $this->primaryConnection->fresh()->api_key);

        // Desconectar cuenta Binance limpia credenciales y desactiva conexión
        $this->actingAs($this->secondAdmin)
            ->post(route('admin.binance.disconnect', $this->secondConnection))
            ->assertRedirect(route('admin.binance.configuration'));

        $freshSecond = $this->secondConnection->fresh();
        $this->assertFalse($freshSecond->enabled);
        $this->assertFalse($freshSecond->hasCredentials());
        $this->assertSame(BinanceConnection::STATUS_UNCONFIGURED, $freshSecond->connection_status);
        $this->assertTrue($this->primaryConnection->fresh()->hasCredentials());
    }

    public function test_syncs_and_views_are_completely_isolated_between_admins_and_cross_access_returns_403(): void
    {
        $this->secondAdmin->update(['must_change_password' => false]);
        $this->secondConnection->update([
            'api_key' => 'SECOND_ADMIN_API_KEY_888888',
            'api_secret_encrypted' => 'SECOND_ADMIN_SECRET_KEY_888888',
            'enabled' => true,
            'connection_status' => BinanceConnection::STATUS_CONNECTED,
        ]);

        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => now()->getTimestampMs()], 200),
            'https://api.binance.com/sapi/v1/pay/transactions*' => function (HttpClientRequest $req) {
                $key = $req->header('X-MBX-APIKEY')[0] ?? '';
                if ($key === 'PRIMARY_ADMIN_API_KEY_123456') {
                    return Http::response([
                        'code' => '000000',
                        'message' => 'success',
                        'data' => [[
                            'orderType' => 'C2C',
                            'transactionId' => 'PAY_PRIMARY_101',
                            'orderId' => 'ORD_PRIMARY_101',
                            'transactionTime' => now()->subMinutes(20)->getTimestampMs(),
                            'amount' => '15.00',
                            'currency' => 'USDT',
                            'payerInfo' => ['name' => 'ClienteUno', 'binanceId' => '11111111'],
                            'receiverInfo' => ['binanceId' => '90000001'],
                        ]],
                    ], 200);
                }

                return Http::response([
                    'code' => '000000',
                    'message' => 'success',
                    'data' => [[
                        'orderType' => 'C2C',
                        'transactionId' => 'PAY_SECOND_202',
                        'orderId' => 'ORD_SECOND_202',
                        'transactionTime' => now()->subMinutes(10)->getTimestampMs(),
                        'amount' => '77.00',
                        'currency' => 'USDT',
                        'payerInfo' => ['name' => 'ClienteDos', 'binanceId' => '22222222'],
                        'receiverInfo' => ['binanceId' => '90000002'],
                    ]],
                ], 200);
            },
            'https://api.binance.com/sapi/v1/capital/deposit/hisrec*' => function (HttpClientRequest $req) {
                $key = $req->header('X-MBX-APIKEY')[0] ?? '';
                if ($key === 'PRIMARY_ADMIN_API_KEY_123456') {
                    return Http::response([[
                        'id' => 'INT_PRIMARY_901',
                        'amount' => '25.00',
                        'coin' => 'USDT',
                        'status' => 1,
                        'address' => 'Off-chain transfer',
                        'txId' => 'Off-chain transfer',
                        'insertTime' => now()->subMinutes(15)->getTimestampMs(),
                        'transferType' => 1,
                    ]], 200);
                }

                return Http::response([[
                    'id' => 'INT_SECOND_902',
                    'amount' => '88.00',
                    'coin' => 'USDT',
                    'status' => 1,
                    'address' => 'Off-chain transfer',
                    'txId' => 'Off-chain transfer',
                    'insertTime' => now()->subMinutes(5)->getTimestampMs(),
                    'transferType' => 1,
                ]], 200);
            },
        ]);

        // Sincronizar ambos métodos para el Admin Principal y el Segundo Admin
        $this->actingAs($this->primaryAdmin)->post(route('admin.pay.sync'))->assertRedirect(route('admin.pay.index'));
        $this->actingAs($this->primaryAdmin)->post(route('admin.binance.internal.sync'))->assertRedirect(route('admin.binance.internal.index'));

        $this->actingAs($this->secondAdmin)->post(route('admin.pay.sync'))->assertRedirect(route('admin.pay.index'));
        $this->actingAs($this->secondAdmin)->post(route('admin.binance.internal.sync'))->assertRedirect(route('admin.binance.internal.index'));

        // Verificar aislamiento estricto en vistas Binance Pay, Binance, Sincronización y Dashboard
        $this->actingAs($this->primaryAdmin)
            ->get(route('admin.pay.index'))
            ->assertOk()
            ->assertSee('PAY_PRIMARY_101')
            ->assertDontSee('PAY_SECOND_202');

        $this->actingAs($this->secondAdmin)
            ->get(route('admin.pay.index'))
            ->assertOk()
            ->assertSee('PAY_SECOND_202')
            ->assertDontSee('PAY_PRIMARY_101');

        $this->actingAs($this->primaryAdmin)
            ->get(route('admin.binance.internal.index'))
            ->assertOk()
            ->assertSee('INT_PRIMARY_901')
            ->assertDontSee('INT_SECOND_902');

        $this->actingAs($this->secondAdmin)
            ->get(route('admin.binance.internal.index'))
            ->assertOk()
            ->assertSee('INT_SECOND_902')
            ->assertDontSee('INT_PRIMARY_901');

        $this->actingAs($this->secondAdmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('77.00 USDT')
            ->assertSee('88.00 USDT')
            ->assertDontSee('Conexión Principal Binance');

        $this->assertSame(1, BinanceInternalTransfer::query()->where('binance_connection_id', $this->primaryConnection->id)->count());
        $this->assertSame(1, BinanceInternalTransfer::query()->where('binance_connection_id', $this->secondConnection->id)->count());
        $this->assertTrue(SyncLog::query()->where('binance_connection_id', $this->secondConnection->id)->exists());

        // Bloqueo HTTP 403 al intentar manipular URL o peticiones hacia la conexión/transacciones del otro admin
        $this->actingAs($this->secondAdmin)
            ->put(route('admin.binance.update', $this->primaryConnection), [
                'name' => 'Hack',
                'environment' => 'production',
            ])
            ->assertForbidden();

        $this->actingAs($this->secondAdmin)
            ->post(route('admin.binance.test', $this->primaryConnection))
            ->assertForbidden();

        $this->actingAs($this->secondAdmin)
            ->post(route('admin.binance.disconnect', $this->primaryConnection))
            ->assertForbidden();

        $this->actingAs($this->secondAdmin)
            ->post(route('admin.synchronization.run'), [
                'connection_id' => $this->primaryConnection->id,
                'modules' => ['pay'],
                'execution_mode' => 'sync',
            ])
            ->assertForbidden();

        $primaryTx = Transaction::query()->where('binance_connection_id', $this->primaryConnection->id)->firstOrFail();
        $this->actingAs($this->secondAdmin)
            ->get(route('admin.transactions.show', $primaryTx))
            ->assertForbidden();
    }

    public function test_each_admin_has_independent_uid_and_qr_across_logins_without_altering_connections(): void
    {
        Storage::fake('public');
        $this->secondAdmin->update(['must_change_password' => false]);
        $this->secondConnection->update([
            'api_key' => 'SECOND_ADMIN_API_KEY_777777',
            'api_secret_encrypted' => 'SECOND_ADMIN_SECRET_KEY_777777',
            'enabled' => true,
            'connection_status' => BinanceConnection::STATUS_CONNECTED,
        ]);

        // Admin 1 sube su propio QR y registra su Binance UID
        $qr1 = UploadedFile::fake()->image('qr_admin1.png', 240, 240);
        $this->actingAs($this->primaryAdmin)
            ->put(route('admin.settings.binance-pay.update'), [
                'binance_pay_id' => '111222333',
                'qr_image' => $qr1,
                'instructions' => 'Instrucciones Admin 1',
            ])
            ->assertRedirect(route('admin.settings.index'));

        // Admin 2 sube un QR diferente y registra su propio Binance UID sin afectar a Admin 1
        $qr2 = UploadedFile::fake()->image('qr_admin2.png', 240, 240);
        $this->actingAs($this->secondAdmin)
            ->put(route('admin.settings.binance-pay.update'), [
                '_redirect_to' => 'payment_settings',
                'has_active_toggle' => '1',
                'is_active' => '1',
                'binance_pay_id' => '444555666',
                'qr_image' => $qr2,
                'instructions' => 'Instrucciones Admin 2',
            ])
            ->assertRedirect(route('admin.payment-settings.index'));

        $setting1 = PaymentSetting::forUser($this->primaryAdmin);
        $setting2 = PaymentSetting::forUser($this->secondAdmin);

        $this->assertNotNull($setting1);
        $this->assertNotNull($setting2);
        $this->assertNotSame($setting1->id, $setting2->id);
        $this->assertSame('111222333', $setting1->binance_pay_id);
        $this->assertSame('444555666', $setting2->binance_pay_id);
        $this->assertNotSame($setting1->qr_image_path, $setting2->qr_image_path);
        $this->assertTrue(Storage::disk('public')->exists($setting1->qr_image_path));
        $this->assertTrue(Storage::disk('public')->exists($setting2->qr_image_path));

        // Cerrar sesión y volver a entrar: cada administrador ve únicamente su UID, su QR y su estado de conexión
        $this->actingAs($this->primaryAdmin)->post('/logout');

        $this->post('/login', [
            'email' => 'admin@binanceadmin.local',
            'password' => 'PrimarySecret123',
        ])->assertRedirect(route('admin.dashboard'));

        $this->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('111222333')
            ->assertSee('Conexión Principal Binance')
            ->assertDontSee('444555666');
        $this->get(route('admin.settings.binance-pay.qr'))->assertOk();

        $this->post('/logout');

        $this->post('/login', [
            'email' => 'usuario2@gmail.com',
            'password' => 'usuario2123',
        ])->assertRedirect(route('admin.dashboard'));

        $this->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('444555666')
            ->assertSee('Conexión Binance — Segundo Administrador')
            ->assertDontSee('111222333');
        $this->get(route('admin.payment-settings.index'))
            ->assertOk()
            ->assertSee('444555666')
            ->assertDontSee('111222333');
        $this->get(route('admin.settings.binance-pay.qr'))->assertOk();

        // Eliminar el QR de Admin 2 NO afecta el QR ni UID de Admin 1, y ambas conexiones API siguen intactas
        $this->delete(route('admin.settings.binance-pay.qr.delete', ['_redirect_to' => 'payment_settings']))
            ->assertRedirect(route('admin.payment-settings.index'));

        $this->get(route('admin.settings.binance-pay.qr'))->assertNotFound();

        $this->assertTrue(Storage::disk('public')->exists($setting1->fresh()->qr_image_path));
        $this->assertSame('111222333', $setting1->fresh()->binance_pay_id);
        $this->assertSame('PRIMARY_ADMIN_API_KEY_123456', $this->primaryConnection->fresh()->api_key);
        $this->assertSame('SECOND_ADMIN_API_KEY_777777', $this->secondConnection->fresh()->api_key);

        // Ambas conexiones API continúan pudiendo autenticar y sincronizar después del ajuste
        Http::fake([
            'https://api.binance.com/api/v3/ping' => Http::response([], 200),
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => now()->getTimestampMs()], 200),
            'https://api.binance.com/api/v3/account*' => Http::response([
                'accountType' => 'SPOT',
                'canTrade' => false,
                'canWithdraw' => false,
                'permissions' => ['SPOT'],
                'balances' => [['asset' => 'USDT', 'free' => '10.00', 'locked' => '0.00']],
            ], 200),
            'https://api.binance.com/sapi/v1/pay/transactions*' => Http::response(['code' => '000000', 'data' => []], 200),
        ]);

        $this->actingAs($this->primaryAdmin)->post(route('admin.binance.test', $this->primaryConnection))->assertSessionHas('success');
        $this->actingAs($this->secondAdmin)->post(route('admin.binance.test', $this->secondConnection))->assertSessionHas('success');
        $this->actingAs($this->primaryAdmin)->post(route('admin.pay.sync'))->assertRedirect(route('admin.pay.index'));
        $this->actingAs($this->secondAdmin)->post(route('admin.pay.sync'))->assertRedirect(route('admin.pay.index'));
    }
}
