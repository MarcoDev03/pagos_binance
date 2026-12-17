<?php

namespace Tests\Feature;

use App\Models\BinanceConnection;
use App\Models\Order;
use App\Models\PaymentSetting;
use App\Models\PaymentVerificationRequest;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\LiveUpdates\AdminLiveStateService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SecondAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LiveUpdatesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin1;
    private User $admin2;
    private User $customer;
    private BinanceConnection $conn1;
    private BinanceConnection $conn2;
    private Product $product1;
    private Product $product2;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Storage::fake('public');
        Storage::fake('local');

        $this->seed(RolePermissionSeeder::class);
        $superAdminRole = Role::query()->where('name', 'super_admin')->firstOrFail();
        $customerRole = Role::query()->where('name', 'customer')->firstOrFail();

        $this->admin1 = User::query()->create([
            'name' => 'Admin Live 1',
            'email' => 'live-admin1@example.com',
            'password' => Hash::make('SecretPass123'),
            'role_id' => $superAdminRole->id,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->conn1 = BinanceConnection::query()->create([
            'user_id' => $this->admin1->id,
            'name' => 'Conexión Live 1',
            'api_key' => 'LIVE_KEY_ADMIN_ONE_111',
            'api_secret_encrypted' => 'LIVE_SECRET_ADMIN_ONE_111',
            'environment' => BinanceConnection::ENV_PRODUCTION,
            'enabled_modules' => ['pay', 'binance_internal'],
            'enabled' => true,
            'connection_status' => BinanceConnection::STATUS_CONNECTED,
        ]);

        PaymentSetting::query()->create([
            'user_id' => $this->admin1->id,
            'binance_pay_id' => '1299657204',
            'binance_uid' => '1299657204',
            'is_active' => true,
            'updated_by' => $this->admin1->id,
        ]);

        $this->seed(SecondAdminSeeder::class);
        $this->admin2 = User::query()->where('email', 'usuario2@gmail.com')->firstOrFail();
        $this->admin2->update(['must_change_password' => false]);

        $this->conn2 = BinanceConnection::query()->where('user_id', $this->admin2->id)->firstOrFail();
        $this->conn2->update([
            'api_key' => 'LIVE_KEY_ADMIN_TWO_222',
            'api_secret_encrypted' => 'LIVE_SECRET_ADMIN_TWO_222',
            'enabled_modules' => ['pay', 'binance_internal'],
            'enabled' => true,
            'connection_status' => BinanceConnection::STATUS_CONNECTED,
        ]);

        PaymentSetting::query()->updateOrCreate(
            ['user_id' => $this->admin2->id],
            [
                'binance_pay_id' => '1301664858',
                'binance_uid' => '1301664858',
                'is_active' => true,
                'updated_by' => $this->admin2->id,
            ]
        );

        $this->customer = User::query()->create([
            'name' => 'Cliente Live',
            'email' => 'live-buyer@example.com',
            'password' => Hash::make('BuyerPass123'),
            'role_id' => $customerRole->id,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->product1 = Product::query()->create([
            'user_id' => $this->admin1->id,
            'name' => 'Producto Admin Uno',
            'slug' => 'prod-admin-uno-live',
            'price_usdt' => '5.00000000',
            'currency' => 'USDT',
            'is_active' => true,
            'is_available' => true,
        ]);

        $this->product2 = Product::query()->create([
            'user_id' => $this->admin2->id,
            'name' => 'Producto Admin Dos',
            'slug' => 'prod-admin-dos-live',
            'price_usdt' => '8.00000000',
            'currency' => 'USDT',
            'is_active' => true,
            'is_available' => true,
        ]);
    }

    public function test_live_updates_for_orders_verification_cancellation_detail_notifications_and_isolation(): void
    {
        $nowMs = now()->getTimestampMs();

        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => $nowMs], 200),
            'https://api.binance.com/sapi/v1/pay/transactions*' => Http::response([
                'code' => '000000',
                'message' => 'success',
                'data' => [
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'TX_LIVE_MATCH_001',
                        'orderId' => '501000000000000001',
                        'transactionTime' => $nowMs,
                        'amount' => '5',
                        'currency' => 'USDT',
                        'orderStatus' => 'PAID',
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                ],
            ], 200),
        ]);

        /** @var AdminLiveStateService $liveState */
        $liveState = app(AdminLiveStateService::class);

        // Admin 1 y Admin 2 abren la lista de pedidos
        $this->actingAs($this->admin1)->get(route('admin.orders.index'))->assertOk()->assertSee('data-live-channel="orders_index"', false);
        $this->actingAs($this->admin2)->get(route('admin.orders.index'))->assertOk()->assertSee('data-live-channel="orders_index"', false);

        $vAdmin1Orders0 = $liveState->versionForChannel($this->admin1, AdminLiveStateService::CHANNEL_ORDERS_INDEX);
        $vAdmin2Orders0 = $liveState->versionForChannel($this->admin2, AdminLiveStateService::CHANNEL_ORDERS_INDEX);

        // Sin cambios, la consulta periódica ligera responde changed=false
        $this->actingAs($this->admin1)
            ->getJson(route('admin.live-updates.snapshot', [
                'channel' => AdminLiveStateService::CHANNEL_ORDERS_INDEX,
                'since_version' => $vAdmin1Orders0,
            ]))
            ->assertOk()
            ->assertJsonPath('changed', false)
            ->assertJsonPath('version', $vAdmin1Orders0);

        // Escenario 3 & 1: Cliente crea nuevo pedido de Admin 1 y lo falla en intento 1 -> aparece en snapshot de Admin 1 sin duplicados
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $this->product1->id, 'quantity' => 1]);
        $co1 = $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $resNew = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $co1->json('order.checkout_token'),
            'receipt_image' => $this->makeReceiptPng('501000000000000999', '5 USDT'),
        ], ['Accept' => 'application/json'])->assertOk();

        $order1 = Order::query()->findOrFail($resNew->json('order_id'));

        $snapAdmin1New = $this->actingAs($this->admin1)
            ->getJson(route('admin.live-updates.snapshot', [
                'channel' => AdminLiveStateService::CHANNEL_ORDERS_INDEX,
                'since_version' => $vAdmin1Orders0,
            ]))
            ->assertOk()
            ->assertJsonPath('changed', true)
            ->assertJsonPath('counts.total', '1')
            ->assertJsonPath('counts.pending_verification', '1');

        $rowsHtml1 = (string) $snapAdmin1New->json('rows_html');
        $this->assertSame(1, substr_count($rowsHtml1, "data-order-id=\"{$order1->id}\""));
        $this->assertStringContainsString($order1->order_number, $rowsHtml1);
        $this->assertStringContainsString('1 / 3', $rowsHtml1);

        // Escenario 8: Admin 2 NO recibió cambio de versión ni puede ver el pedido de Admin 1
        $this->actingAs($this->admin2)
            ->getJson(route('admin.live-updates.snapshot', [
                'channel' => AdminLiveStateService::CHANNEL_ORDERS_INDEX,
                'since_version' => $vAdmin2Orders0,
            ]))
            ->assertOk()
            ->assertJsonPath('changed', false);

        $this->actingAs($this->admin2)
            ->getJson(route('admin.live-updates.snapshot', [
                'channel' => AdminLiveStateService::CHANNEL_ORDER_SHOW,
                'order_id' => $order1->id,
                'since_version' => '0',
            ]))
            ->assertForbidden();

        // Escenario 4: Admin 1 abre el detalle del pedido #1 y obtiene versión actual
        $this->actingAs($this->admin1)
            ->get(route('admin.orders.show', $order1))
            ->assertOk()
            ->assertSee('data-live-channel="order_show"', false);

        $vDetail0 = $liveState->versionForChannel($this->admin1, AdminLiveStateService::CHANNEL_ORDER_SHOW, $order1->id);

        // Cliente verifica correctamente el pedido #1 en intento #2
        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order1), [
            'receipt_image' => $this->makeReceiptPng('501000000000000001', '5 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', true);

        // Snapshot del detalle muestra VERIFICADO + 2/3 intentos + botones Ver comprobante / Ver información OCR
        $snapDetailVerified = $this->actingAs($this->admin1)
            ->getJson(route('admin.live-updates.snapshot', [
                'channel' => AdminLiveStateService::CHANNEL_ORDER_SHOW,
                'order_id' => $order1->id,
                'since_version' => $vDetail0,
            ]))
            ->assertOk()
            ->assertJsonPath('changed', true)
            ->assertJsonPath('order_status', Order::STATUS_VERIFICADO)
            ->assertJsonPath('is_paid', true)
            ->assertJsonPath('attempts_used', 2);

        $this->assertStringContainsString('Pago verificado correctamente.', (string) $snapDetailVerified->json('history_html'));
        $this->assertStringContainsString('Ver comprobante', (string) $snapDetailVerified->json('history_html'));
        $this->assertStringContainsString('Ver información OCR', (string) $snapDetailVerified->json('history_html'));
        $this->assertStringContainsString('TX_LIVE_MATCH_001', (string) $snapDetailVerified->json('official_tx_html'));

        // Escenario 10: Filtro por estado y búsqueda se conservan en el snapshot
        $vOrdersAfterVerify = (string) $snapAdmin1New->json('version');
        $snapFiltered = $this->actingAs($this->admin1)
            ->getJson(route('admin.live-updates.snapshot', [
                'channel' => AdminLiveStateService::CHANNEL_ORDERS_INDEX,
                'since_version' => $vOrdersAfterVerify,
                'status' => Order::STATUS_PENDIENTE_VERIFICACION,
            ]))
            ->assertOk()
            ->assertJsonPath('changed', true)
            ->assertJsonPath('counts.paid', '1');
        $this->assertStringNotContainsString($order1->order_number, (string) $snapFiltered->json('rows_html'));

        // Escenario 2 & 7: Otro pedido falla 3 veces => se cancela automáticamente, aparece CANCELADO en snapshot y genera notificación de cancelación
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $this->product1->id, 'quantity' => 1]);
        $co2 = $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $resFail1 = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $co2->json('order.checkout_token'),
            'receipt_image' => $this->makeReceiptPng('501000000000000881', '5 USDT'),
        ], ['Accept' => 'application/json'])->assertOk();
        $orderCancelled = Order::query()->findOrFail($resFail1->json('order_id'));

        $this->actingAs($this->customer)->post(route('compras.orders.verify', $orderCancelled), [
            'receipt_image' => $this->makeReceiptPng('501000000000000882', '5 USDT'),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->actingAs($this->customer)->post(route('compras.orders.verify', $orderCancelled), [
            'receipt_image' => $this->makeReceiptPng('501000000000000883', '5 USDT'),
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('status', Order::STATUS_CANCELADO);

        $snapCancelledList = $this->actingAs($this->admin1)
            ->getJson(route('admin.live-updates.snapshot', [
                'channel' => AdminLiveStateService::CHANNEL_ORDERS_INDEX,
                'since_version' => (string) $snapFiltered->json('version'),
            ]))
            ->assertOk()
            ->assertJsonPath('changed', true);

        $this->assertStringContainsString($orderCancelled->order_number, (string) $snapCancelledList->json('rows_html'));
        $this->assertStringContainsString('CANCELADO', (string) $snapCancelledList->json('rows_html'));

        $snapCancelledDetail = $this->actingAs($this->admin1)
            ->getJson(route('admin.live-updates.snapshot', [
                'channel' => AdminLiveStateService::CHANNEL_ORDER_SHOW,
                'order_id' => $orderCancelled->id,
                'since_version' => '0',
            ]))
            ->assertOk()
            ->assertJsonPath('is_cancelled', true)
            ->assertJsonPath('attempts_used', 3);

        $this->assertStringContainsString('INTENTO 1', (string) $snapCancelledDetail->json('history_html'));
        $this->assertStringContainsString('INTENTO 2', (string) $snapCancelledDetail->json('history_html'));
        $this->assertStringContainsString('INTENTO 3', (string) $snapCancelledDetail->json('history_html'));

        // Notificaciones en vivo incluyen el evento "Pedido cancelado" para Admin 1 y NO para Admin 2
        $notifsAdmin1 = $this->actingAs($this->admin1)
            ->getJson(route('admin.orders.notifications', ['is_orders_view' => 1]))
            ->assertOk();
        $this->assertTrue(
            collect($notifsAdmin1->json('toasts'))->contains(fn ($t) => str_contains((string) ($t['title'] ?? ''), 'Pedido cancelado'))
        );

        $notifsAdmin2 = $this->actingAs($this->admin2)
            ->getJson(route('admin.orders.notifications', ['is_orders_view' => 1]))
            ->assertOk();
        $this->assertEmpty($notifsAdmin2->json('toasts'));
        $this->assertEmpty($notifsAdmin2->json('modals'));
    }

    public function test_binance_sync_updates_pay_internal_sync_and_dashboard_live_only_for_authorized_admin(): void
    {
        $nowMs = now()->getTimestampMs();

        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => $nowMs], 200),
            'https://api.binance.com/sapi/v1/pay/transactions*' => Http::response([
                'code' => '000000',
                'message' => 'success',
                'data' => [
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'TX_SYNC_LIVE_PAY_01',
                        'orderId' => '509000000000000001',
                        'transactionTime' => $nowMs,
                        'amount' => '15.5',
                        'currency' => 'USDT',
                        'orderStatus' => 'PAID',
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                ],
            ], 200),
            'https://api.binance.com/sapi/v1/capital/deposit/hisrec*' => Http::response([
                [
                    'id' => 'DEP_LIVE_INTERNAL_01',
                    'amount' => '7.25',
                    'coin' => 'USDT',
                    'network' => 'BSC',
                    'status' => 1,
                    'address' => '',
                    'txId' => 'Off-chain transfer',
                    'insertTime' => $nowMs,
                    'completeTime' => $nowMs,
                    'transferType' => 1,
                ],
            ], 200),
        ]);

        /** @var AdminLiveStateService $liveState */
        $liveState = app(AdminLiveStateService::class);

        $vPay1 = $liveState->versionForChannel($this->admin1, AdminLiveStateService::CHANNEL_PAY_INDEX);
        $vInternal1 = $liveState->versionForChannel($this->admin1, AdminLiveStateService::CHANNEL_BINANCE_INTERNAL_INDEX);
        $vSync1 = $liveState->versionForChannel($this->admin1, AdminLiveStateService::CHANNEL_SYNCHRONIZATION_INDEX);
        $vDash1 = $liveState->versionForChannel($this->admin1, AdminLiveStateService::CHANNEL_DASHBOARD);

        $vPay2 = $liveState->versionForChannel($this->admin2, AdminLiveStateService::CHANNEL_PAY_INDEX);
        $vInternal2 = $liveState->versionForChannel($this->admin2, AdminLiveStateService::CHANNEL_BINANCE_INTERNAL_INDEX);

        // Admin 1 ejecuta sincronización de Pay + Transferencias internas
        $this->actingAs($this->admin1)->post(route('admin.pay.sync'))->assertRedirect();
        $this->actingAs($this->admin1)->post(route('admin.binance.internal.sync'), ['coin' => 'USDT'])->assertRedirect();

        // Escenarios 5 & 6: Snapshots de Binance Pay, Transferencias internas, Sync y Dashboard reflejan nuevos movimientos y última sync
        $snapPay1 = $this->actingAs($this->admin1)
            ->getJson(route('admin.live-updates.snapshot', [
                'channel' => AdminLiveStateService::CHANNEL_PAY_INDEX,
                'since_version' => $vPay1,
            ]))
            ->assertOk()
            ->assertJsonPath('changed', true)
            ->assertJsonPath('summary.total_count', '1')
            ->assertJsonPath('summary.in_count', '1')
            ->assertJsonPath('summary.last_sync_status', 'SUCCESS');
        $this->assertStringContainsString('TX_SYNC_LIVE_PAY_01', (string) $snapPay1->json('rows_html'));
        $this->assertNotSame('Sin ejecuciones', (string) $snapPay1->json('header.last_sync_text'));

        $snapInternal1 = $this->actingAs($this->admin1)
            ->getJson(route('admin.live-updates.snapshot', [
                'channel' => AdminLiveStateService::CHANNEL_BINANCE_INTERNAL_INDEX,
                'since_version' => $vInternal1,
            ]))
            ->assertOk()
            ->assertJsonPath('changed', true)
            ->assertJsonPath('summary.total_count', '1')
            ->assertJsonPath('summary.total_received_label', '7.25 USDT')
            ->assertJsonPath('summary.last_sync_status', 'SUCCESS');
        $this->assertStringContainsString('DEP_LIVE_INTERNAL_01', (string) $snapInternal1->json('rows_html'));

        $snapSync1 = $this->actingAs($this->admin1)
            ->getJson(route('admin.live-updates.snapshot', [
                'channel' => AdminLiveStateService::CHANNEL_SYNCHRONIZATION_INDEX,
                'since_version' => $vSync1,
            ]))
            ->assertOk()
            ->assertJsonPath('changed', true);
        $this->assertStringContainsString('>pay<', (string) $snapSync1->json('rows_html'));
        $this->assertStringContainsString('>binance_internal<', (string) $snapSync1->json('rows_html'));

        $this->actingAs($this->admin1)
            ->getJson(route('admin.live-updates.snapshot', [
                'channel' => AdminLiveStateService::CHANNEL_DASHBOARD,
                'since_version' => $vDash1,
            ]))
            ->assertOk()
            ->assertJsonPath('changed', true)
            ->assertJsonPath('kpis.pm_pay_total', '15.50 USDT')
            ->assertJsonPath('kpis.pm_internal_total', '7.25 USDT');

        // Escenario 8: Admin 2 NO recibió cambios ni datos privados de la conexión de Admin 1
        $this->actingAs($this->admin2)
            ->getJson(route('admin.live-updates.snapshot', [
                'channel' => AdminLiveStateService::CHANNEL_PAY_INDEX,
                'since_version' => $vPay2,
            ]))
            ->assertOk()
            ->assertJsonPath('changed', false);

        $this->actingAs($this->admin2)
            ->getJson(route('admin.live-updates.snapshot', [
                'channel' => AdminLiveStateService::CHANNEL_BINANCE_INTERNAL_INDEX,
                'since_version' => $vInternal2,
            ]))
            ->assertOk()
            ->assertJsonPath('changed', false);
    }

    public function test_pagination_links_preserve_base_route_and_filters_and_rollback_does_not_bump_version(): void
    {
        /** @var AdminLiveStateService $liveState */
        $liveState = app(AdminLiveStateService::class);
        $vBefore = $liveState->versionForChannel($this->admin1, AdminLiveStateService::CHANNEL_ORDERS_INDEX);

        // Transacción revertida (nested rollback) NO debe incrementar la versión de live updates
        try {
            DB::transaction(function (): void {
                Order::query()->create([
                    'order_number' => 'ORD-ROLLBACK-001',
                    'user_id' => $this->customer->id,
                    'seller_id' => $this->admin1->id,
                    'binance_connection_id' => $this->conn1->id,
                    'total_usdt' => '5.00000000',
                    'currency' => 'USDT',
                    'status' => Order::STATUS_PENDIENTE_VERIFICACION,
                ]);
                throw new \RuntimeException('Simulated rollback');
            });
        } catch (\RuntimeException) {
        }

        $vAfterRollback = $liveState->versionForChannel($this->admin1, AdminLiveStateService::CHANNEL_ORDERS_INDEX);
        $this->assertSame($vBefore, $vAfterRollback);

        // Crear 22 pedidos para probar página 2 con filtros en snapshot
        for ($i = 1; $i <= 22; $i++) {
            Order::query()->create([
                'order_number' => sprintf('ORD-PAG-%03d', $i),
                'user_id' => $this->customer->id,
                'seller_id' => $this->admin1->id,
                'binance_connection_id' => $this->conn1->id,
                'total_usdt' => '5.00000000',
                'currency' => 'USDT',
                'status' => Order::STATUS_PENDIENTE_VERIFICACION,
            ]);
        }

        $snapPage2 = $this->actingAs($this->admin1)
            ->getJson(route('admin.live-updates.snapshot', [
                'channel' => AdminLiveStateService::CHANNEL_ORDERS_INDEX,
                'since_version' => '0',
                'search' => 'ORD-PAG',
                'page' => 2,
            ]))
            ->assertOk()
            ->assertJsonPath('changed', true);

        $paginationHtml = (string) $snapPage2->json('pagination_html');
        $this->assertStringContainsString('/admin/orders', $paginationHtml);
        $this->assertStringNotContainsString('/live-updates/snapshot', $paginationHtml);
    }

    private function makeReceiptPng(string $orderId, string $paidWith): UploadedFile
    {
        $fontPath = 'C:\\Windows\\Fonts\\arial.ttf';
        if (! is_file($fontPath) || ! extension_loaded('gd')) {
            $this->markTestSkipped('Fuente Arial o extensión GD no disponible.');
        }

        $path = tempnam(sys_get_temp_dir(), 'live_rcpt_') . '.png';
        $img = imagecreatetruecolor(820, 760);
        $bg = imagecolorallocate($img, 18, 22, 28);
        $white = imagecolorallocate($img, 240, 242, 245);
        $muted = imagecolorallocate($img, 165, 173, 185);
        imagefill($img, 0, 0, $bg);

        imagettftext($img, 22, 0, 280, 110, $white, $fontPath, 'Pago exitoso');
        imagettftext($img, 28, 0, 310, 180, $white, $fontPath, $paidWith);
        imagettftext($img, 18, 0, 300, 240, $white, $fontPath, 'Admin Live 1');
        imagettftext($img, 18, 0, 70, 340, $muted, $fontPath, 'UID');
        imagettftext($img, 18, 0, 400, 340, $white, $fontPath, '1299657204');
        imagettftext($img, 18, 0, 70, 420, $muted, $fontPath, 'ID de orden');
        imagettftext($img, 18, 0, 400, 420, $white, $fontPath, $orderId);
        imagettftext($img, 18, 0, 70, 480, $muted, $fontPath, 'Método de pago');
        imagettftext($img, 18, 0, 400, 480, $white, $fontPath, 'Cuenta de Fondos');
        imagettftext($img, 18, 0, 70, 540, $muted, $fontPath, 'Pagado con');
        imagettftext($img, 18, 0, 400, 540, $white, $fontPath, $paidWith);

        imagepng($img, $path);
        imagedestroy($img);

        return new UploadedFile($path, 'receipt.png', 'image/png', null, true);
    }
}
