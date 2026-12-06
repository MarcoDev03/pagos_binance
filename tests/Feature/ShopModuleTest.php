<?php

namespace Tests\Feature;

use App\Models\BinanceConnection;
use App\Models\Order;
use App\Models\PaymentSetting;
use App\Models\PaymentVerificationRequest;
use App\Models\PayOrder;
use App\Models\Product;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ShopSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShopModuleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private User $otherCustomer;
    private BinanceConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Storage::fake('public');

        $this->seed(RolePermissionSeeder::class);
        $this->seed(ShopSeeder::class);

        $superAdminRole = Role::query()->where('name', 'super_admin')->firstOrFail();
        $customerRole = Role::query()->where('name', 'customer')->firstOrFail();

        $this->admin = User::query()->create([
            'name' => 'Admin Principal',
            'email' => 'admin-shop-test@example.com',
            'password' => Hash::make('AdminPass123'),
            'role_id' => $superAdminRole->id,
            'is_active' => true,
        ]);

        $this->customer = User::query()->where('email', 'usuario@gmail.com')->firstOrFail();

        $this->otherCustomer = User::query()->create([
            'name' => 'Otro Comprador',
            'email' => 'otro@gmail.com',
            'password' => Hash::make('OtroPass123'),
            'role_id' => $customerRole->id,
            'is_active' => true,
        ]);

        $this->connection = BinanceConnection::query()->create([
            'name' => 'Conexión Test Binance',
            'api_key' => 'test_api_key_1234567890',
            'api_secret_encrypted' => 'test_api_secret_1234567890',
            'environment' => 'production',
            'enabled_modules' => ['pay'],
            'enabled' => true,
            'connection_status' => BinanceConnection::STATUS_CONNECTED,
        ]);
    }

    public function test_admin_and_customer_login_redirects_and_role_restrictions(): void
    {
        // Admin login -> /admin/dashboard
        $this->post('/login', [
            'email' => 'admin-shop-test@example.com',
            'password' => 'AdminPass123',
        ])->assertRedirect(route('admin.dashboard'));

        $this->post('/logout');

        // Customer login (usuario@gmail.com / usuario123) -> /compras
        $this->post('/login', [
            'email' => 'usuario@gmail.com',
            'password' => 'usuario123',
        ])->assertRedirect(route('compras.index'));

        // Customer puede ver tienda y sus pedidos
        $this->actingAs($this->customer)->get(route('compras.index'))->assertOk();
        $this->actingAs($this->customer)->get(route('compras.orders.index'))->assertOk();

        // Customer NO tiene acceso a rutas administrativas (autorización en servidor 403)
        $forbiddenRoutes = [
            '/admin/dashboard',
            '/admin/settings',
            '/admin/binance/configuration',
            '/admin/synchronization',
            '/admin/products',
            '/admin/orders',
            '/admin/orders/notifications',
            '/admin/users',
            '/admin/roles',
            '/admin/transactions',
            '/admin/pay',
            '/admin/logs',
        ];

        foreach ($forbiddenRoutes as $uri) {
            $this->actingAs($this->customer)->get($uri)->assertForbidden();
        }

        $this->actingAs($this->customer)->post(route('admin.pay.sync'))->assertForbidden();

        // Tienda usa object-fit: contain para mostrar imágenes completas sin recortar
        $this->actingAs($this->customer)->get(route('compras.index'))
            ->assertOk()
            ->assertSee('shop-product-media')
            ->assertSee('object-fit: contain');

        // Login como invitado muestra icono de ojo para alternar visibilidad de contraseña
        $this->post('/logout');
        $this->get('/login')
            ->assertOk()
            ->assertSee('togglePasswordBtn')
            ->assertSee('bi-eye');
    }

    public function test_admin_can_manage_products_and_configure_binance_pay_qr_and_id(): void
    {
        $qrFile = UploadedFile::fake()->image('qr_binance.png', 300, 300);

        $this->actingAs($this->admin)
            ->put(route('admin.settings.binance-pay.update'), [
                'binance_pay_id' => '1299657204',
                'qr_image' => $qrFile,
                'instructions' => 'Envía exactamente en USDT.',
            ])
            ->assertRedirect(route('admin.settings.index'));

        $setting = PaymentSetting::current();
        $this->assertSame('1299657204', $setting->binance_pay_id);
        $this->assertTrue(Storage::disk('public')->exists($setting->qr_image_path));

        // La ruta del QR responde 200 tanto para admin como para customer
        $this->actingAs($this->customer)->get(route('compras.qr-image'))->assertOk();

        // Crear, editar y toggle de producto
        $prodImg = UploadedFile::fake()->image('prod.jpg', 400, 300);
        $this->actingAs($this->admin)->post(route('admin.products.store'), [
            'name' => 'Producto Especial',
            'description' => 'Descripción test',
            'price_usdt' => '1',
            'image' => $prodImg,
            'is_active' => '1',
        ])->assertRedirect(route('admin.products.index'));

        $product = Product::query()->where('name', 'Producto Especial')->firstOrFail();
        $this->assertTrue($product->is_active);
        $this->actingAs($this->customer)->get(route('compras.products.image', $product))->assertOk();

        // Desactivar producto
        $this->actingAs($this->admin)->patch(route('admin.products.toggle', $product))->assertRedirect();
        $this->assertFalse($product->fresh()->is_active);

        // Eliminar QR
        $this->actingAs($this->admin)->delete(route('admin.settings.binance-pay.qr.delete'))->assertRedirect();
        $this->assertNull($setting->fresh()->qr_image_path);
    }

    public function test_cart_calculates_server_total_checkout_and_enforces_user_order_isolation(): void
    {
        $products = Product::query()->active()->orderBy('id')->take(3)->get();
        $this->assertCount(3, $products);

        // Producto A x1, Producto B x2, Producto C x1 => 4 USDT
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $products[0]->id, 'quantity' => 1]);
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $products[1]->id, 'quantity' => 2]);
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $products[2]->id, 'quantity' => 1]);

        PaymentSetting::current()->update(['binance_pay_id' => '1299657204']);

        // Checkout ignorando cualquier campo de precio/total manipulado desde cliente
        $resp = $this->actingAs($this->customer)->postJson(route('compras.checkout'), [
            'total_usdt' => '0.01',
            'price' => '0.01',
        ]);

        $resp->assertOk()
            ->assertJsonPath('order.total_usdt', '4')
            ->assertJsonPath('order.status', Order::STATUS_PENDIENTE_PAGO)
            ->assertJsonPath('payment_config.binance_pay_id', '1299657204');

        $order = Order::query()->firstOrFail();
        $this->assertSame('4.00000000', $order->total_usdt);
        $this->assertSame(3, $order->items()->count());

        // Otro cliente NO puede ver ni verificar el pedido ajeno
        $this->actingAs($this->otherCustomer)->get(route('compras.orders.show', $order))->assertForbidden();
        $this->actingAs($this->otherCustomer)->post(route('compras.orders.verify', $order), [
            'transaction_code' => 'P_TEST_CODE',
        ])->assertForbidden();
    }

    public function test_auto_sync_verification_confirms_valid_payment_and_blocks_reuse(): void
    {
        PaymentSetting::current()->update(['binance_pay_id' => '1299657204']);
        $product = Product::query()->active()->firstOrFail(); // 1 USDT
        $nowMs = now()->getTimestampMs();

        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => $nowMs], 200),
            'https://api.binance.com/sapi/v1/pay/transactions*' => Http::response([
                'code' => '000000',
                'message' => 'success',
                'data' => [
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'P_VALID_TX_001',
                        'orderId' => '469211826325422001',
                        'transactionTime' => $nowMs,
                        'amount' => '1',
                        'currency' => 'USDT',
                        'walletType' => 1,
                        'payerInfo' => ['name' => 'Monik7', 'binanceId' => 1108045386],
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'P_VALID_TX_002',
                        'orderId' => '469211826325422099',
                        'transactionTime' => $nowMs + 1000,
                        'amount' => '1',
                        'currency' => 'USDT',
                        'walletType' => 1,
                        'payerInfo' => ['name' => 'Cliente2', 'binanceId' => 1108045999],
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                ],
            ], 200),
        ]);

        // Pedido 1 (1 USDT) -> envía transactionId P_VALID_TX_001: se sincroniza y verifica automáticamente (CASO C)
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $order1 = Order::query()->latest('id')->firstOrFail();

        $this->actingAs($this->customer)->postJson(route('compras.orders.verify', $order1), [
            'transaction_code' => 'P_VALID_TX_001',
        ])
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_VERIFIED)
            ->assertJsonPath('status', Order::STATUS_VERIFICADO);

        // Pedido 2 (1 USDT) -> envía Order ID 469211826325422099: se verifica automáticamente (CASO C)
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $order2 = Order::query()->latest('id')->firstOrFail();

        $this->actingAs($this->customer)->postJson(route('compras.orders.verify', $order2), [
            'transaction_code' => '469211826325422099',
        ])
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_VERIFIED)
            ->assertJsonPath('status', Order::STATUS_VERIFICADO);

        // Pedido 3 (1 USDT) -> intenta reutilizar P_VALID_TX_001 (CASO B: Error en la verificación, sin confirmar)
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $order3 = Order::query()->latest('id')->firstOrFail();

        $this->actingAs($this->customer)->postJson(route('compras.orders.verify', $order3), [
            'transaction_code' => 'P_VALID_TX_001',
        ])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_MISMATCH)
            ->assertJsonPath('status', Order::STATUS_PENDIENTE_VERIFICACION)
            ->assertJsonPath('message', 'Error en la verificación');

        // Pedido 1 (por transactionId) y Pedido 2 (por Order ID) confirmados como VERIFICADO
        $this->assertSame(Order::STATUS_VERIFICADO, $order1->fresh()->status);
        $this->assertNotNull($order1->fresh()->verified_at);
        $this->assertSame(Order::STATUS_VERIFICADO, $order2->fresh()->status);

        // Pedido 3 NO puede reutilizar P_VALID_TX_001 -> quedó PENDIENTE DE VERIFICACIÓN
        $this->assertSame(Order::STATUS_PENDIENTE_VERIFICACION, $order3->fresh()->status);
        $this->assertNull($order3->fresh()->pay_transaction_id);
        $this->assertStringContainsString(
            'ya fue utilizada',
            (string) $order3->fresh()->verification_notes
        );

        // PayOrder quedó bloqueada para Pedido 1 y no se duplicaron registros en Binance Pay
        $payOrder1 = PayOrder::query()->where('transaction_id_external', 'P_VALID_TX_001')->firstOrFail();
        $this->assertSame($order1->id, $payOrder1->used_for_order_id);
        $this->assertSame(2, PayOrder::query()->count());

        // Endpoint de estado devuelve información consistente para el cliente propietario
        $this->actingAs($this->customer)
            ->getJson(route('compras.orders.status', $order1))
            ->assertOk()
            ->assertJsonPath('status', Order::STATUS_VERIFICADO)
            ->assertJsonPath('is_paid', true);

        // No debe haberse generado ninguna notificación "No hay transacciones recientes" porque hubo pagos recientes
        $adminNotifs = $this->actingAs($this->admin)
            ->getJson(route('admin.orders.notifications', ['is_orders_view' => 1]))
            ->assertOk();
        $this->assertEmpty($adminNotifs->json('toasts'));

        // Admin puede ver el listado y detalle de pedidos
        $this->actingAs($this->admin)->get(route('admin.orders.index'))->assertOk()->assertSee($order1->order_number);
        $this->actingAs($this->admin)->get(route('admin.orders.show', $order1))->assertOk()->assertSee('P_VALID_TX_001');
    }

    public function test_case_a_no_new_payments_shows_user_message_updates_last_sync_ignores_old_tx_and_notifies_admin(): void
    {
        PaymentSetting::current()->update(['binance_pay_id' => '1299657204']);
        $product = Product::query()->active()->firstOrFail();
        $nowMs = now()->getTimestampMs();
        $oldMs = now()->subHours(5)->getTimestampMs();

        // Aunque Binance (o BD) tenga una transacción antigua previa al pedido, NO puede confirmar una compra nueva
        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => $nowMs], 200),
            'https://api.binance.com/sapi/v1/pay/transactions*' => Http::response([
                'code' => '000000',
                'message' => 'success',
                'data' => [
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'P_OLD_PRE_ORDER',
                        'orderId' => '469211826300000001',
                        'transactionTime' => $oldMs,
                        'amount' => '1',
                        'currency' => 'USDT',
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $order = Order::query()->latest('id')->firstOrFail();

        $resp = $this->actingAs($this->customer)->postJson(route('compras.orders.verify', $order), [
            'transaction_code' => 'P_OLD_PRE_ORDER',
        ])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_NO_PAYMENTS)
            ->assertJsonPath('status', Order::STATUS_PENDIENTE_VERIFICACION)
            ->assertJsonPath('message', 'No se recibió ningún pago');

        $this->assertArrayNotHasKey('failure_reason', $resp->json());
        $this->assertSame(Order::STATUS_PENDIENTE_VERIFICACION, $order->fresh()->status);

        // Últ. sync quedó registrada como exitosa aunque no hubo pagos nuevos
        $this->assertDatabaseHas('sync_logs', [
            'module' => 'pay',
            'status' => 'success',
        ]);

        // El administrador recibe la notificación "No hay transacciones recientes" tanto en vista de Pedidos como fuera de ella
        $notifOrders = $this->actingAs($this->admin)
            ->getJson(route('admin.orders.notifications', ['is_orders_view' => 1]))
            ->assertOk();
        $this->assertSame('No hay transacciones recientes', $notifOrders->json('toasts.0.title'));
        $this->assertNotEmpty($notifOrders->json('last_sync_text'));
        $this->assertNotSame('Sin ejecuciones', $notifOrders->json('last_sync_text'));

        // ACK evita duplicados de la notificación
        $toastId = (int) $notifOrders->json('toasts.0.id');
        $this->actingAs($this->admin)->postJson(route('admin.orders.notifications.ack'), [
            'type' => 'toast',
            'ids' => [$toastId],
        ])->assertOk();

        $this->actingAs($this->admin)
            ->getJson(route('admin.orders.notifications', ['is_orders_view' => 0]))
            ->assertOk()
            ->assertJsonCount(0, 'toasts');
    }

    public function test_case_b_recent_tx_exists_with_wrong_order_id_returns_error_without_exposing_tx_and_allows_retry(): void
    {
        PaymentSetting::current()->update(['binance_pay_id' => '1299657204']);
        $product = Product::query()->active()->firstOrFail(); // 1 USDT
        $nowMs = now()->getTimestampMs();

        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => $nowMs], 200),
            'https://api.binance.com/sapi/v1/pay/transactions*' => Http::response([
                'code' => '000000',
                'message' => 'success',
                'data' => [
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'P_REAL_RETRY_TX',
                        'orderId' => '469211826325499999',
                        'transactionTime' => $nowMs,
                        'amount' => '1',
                        'currency' => 'USDT',
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'P_WRONG_AMOUNT',
                        'transactionTime' => $nowMs + 10,
                        'amount' => '1',
                        'currency' => 'USDT',
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'P_WRONG_CURR',
                        'transactionTime' => $nowMs + 20,
                        'amount' => '1',
                        'currency' => 'BNB',
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'P_WRONG_REC',
                        'transactionTime' => $nowMs + 30,
                        'amount' => '1',
                        'currency' => 'USDT',
                        'receiverInfo' => ['binanceId' => 9999999999],
                    ],
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'P_OUTBOUND',
                        'transactionTime' => $nowMs + 40,
                        'amount' => '-1',
                        'currency' => 'USDT',
                        'payerInfo' => ['binanceId' => 1299657204],
                        'receiverInfo' => ['binanceId' => 1108045386],
                    ],
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'P_NOT_COMPLETED',
                        'status' => 'CANCELED',
                        'transactionTime' => $nowMs + 50,
                        'amount' => '1',
                        'currency' => 'USDT',
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                ],
            ], 200),
        ]);

        $submitOrder = function (int $qty, string $code) use ($product): array {
            $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $product->id, 'quantity' => $qty]);
            $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
            $order = Order::query()->latest('id')->firstOrFail();
            $resp = $this->actingAs($this->customer)->postJson(route('compras.orders.verify', $order), ['transaction_code' => $code])->assertOk();

            return [$order, $resp];
        };

        [$orderWrongCode, $wrongCodeResp] = $submitOrder(1, 'P_NO_EXISTE');
        [$orderWrongAmount] = $submitOrder(2, 'P_WRONG_AMOUNT');
        [$orderWrongCurrency] = $submitOrder(1, 'P_WRONG_CURR');
        [$orderWrongReceiver] = $submitOrder(1, 'P_WRONG_REC');
        [$orderOutbound] = $submitOrder(1, 'P_OUTBOUND');
        [$orderNotCompleted] = $submitOrder(1, 'P_NOT_COMPLETED');

        // CASO B: existen pagos recientes pero código no coincide -> únicamente "Error en la verificación" sin detalles de Binance
        $wrongCodeResp
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_MISMATCH)
            ->assertJsonPath('message', 'Error en la verificación');
        $this->assertArrayNotHasKey('failure_reason', $wrongCodeResp->json());

        foreach ([$orderWrongCode, $orderWrongAmount, $orderWrongCurrency, $orderWrongReceiver, $orderOutbound, $orderNotCompleted] as $ord) {
            $this->assertSame(Order::STATUS_PENDIENTE_VERIFICACION, $ord->fresh()->status);
            $this->assertNull($ord->fresh()->pay_transaction_id);
        }

        // Todas las transacciones reales de Binance quedaron guardadas en MySQL aunque el código fallara
        $this->assertSame(6, PayOrder::query()->count());
        $this->assertDatabaseHas('pay_orders', ['transaction_id_external' => 'P_REAL_RETRY_TX']);

        // En CASO B NO debe dispararse notificación "No hay transacciones recientes"
        $modalResp = $this->actingAs($this->admin)
            ->getJson(route('admin.orders.notifications', ['is_orders_view' => 1]))
            ->assertOk();
        $this->assertEmpty($modalResp->json('toasts'));

        $firstModalId = $modalResp->json('modals.0.id');
        $this->assertNotNull($firstModalId);
        $this->assertSame('Error en la verificación', $modalResp->json('modals.0.title'));

        $this->actingAs($this->admin)->postJson(route('admin.orders.notifications.ack'), [
            'type' => 'modal',
            'ids' => [(int) $firstModalId],
        ])->assertOk();

        // Cliente corrige su código en el MISMO pedido $orderWrongCode (2do intento) -> pasa a VERIFICADO sin duplicar pedido
        $ordersBeforeRetry = Order::query()->count();
        $this->actingAs($this->customer)->postJson(route('compras.orders.verify', $orderWrongCode), [
            'transaction_code' => 'P_REAL_RETRY_TX',
        ])
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_VERIFIED)
            ->assertJsonPath('status', Order::STATUS_VERIFICADO);

        $this->assertSame($ordersBeforeRetry, Order::query()->count());
        $this->assertSame(Order::STATUS_VERIFICADO, $orderWrongCode->fresh()->status);
        $this->assertSame(2, $orderWrongCode->verificationRequests()->count());
        $this->assertSame(6, PayOrder::query()->count());

        // En el 2do intento, el modal de administrador NO vuelve a mostrarse para ese pedido (admin_result_modal_shown = true)
        $modalsAfterRetry = $this->actingAs($this->admin)
            ->getJson(route('admin.orders.notifications', ['is_orders_view' => 1]))
            ->assertOk()
            ->json('modals');
        $this->assertFalse(
            collect($modalsAfterRetry)->contains(fn ($m) => (int) $m['order_id'] === $orderWrongCode->id)
        );
    }

    public function test_case_d_binance_api_failure_keeps_order_pending_without_no_payments_notification(): void
    {
        PaymentSetting::current()->update(['binance_pay_id' => '1299657204']);
        $product = Product::query()->active()->firstOrFail();

        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => now()->getTimestampMs()], 200),
            'https://api.binance.com/sapi/v1/pay/transactions*' => Http::response(['code' => -1001, 'msg' => 'Temporary outage'], 500),
        ]);

        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $order = Order::query()->latest('id')->firstOrFail();

        $this->actingAs($this->customer)->postJson(route('compras.orders.verify', $order), [
            'transaction_code' => 'P_TEMP_FAIL_TX',
        ])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_API_ERROR)
            ->assertJsonPath('connection_error', true)
            ->assertJsonPath('status', Order::STATUS_PENDIENTE_VERIFICACION)
            ->assertJsonPath('message', 'No fue posible verificar el pago');

        $this->assertSame(Order::STATUS_PENDIENTE_VERIFICACION, $order->fresh()->status);

        // El fallo se registra en sync_logs como failed, nunca como success
        $this->assertDatabaseHas('sync_logs', ['module' => 'pay', 'status' => 'failed']);
        $this->assertDatabaseMissing('sync_logs', ['module' => 'pay', 'status' => 'success']);

        // No confundir fallo de API con "No hay transacciones recientes"
        $notifs = $this->actingAs($this->admin)
            ->getJson(route('admin.orders.notifications', ['is_orders_view' => 1]))
            ->assertOk();
        $this->assertEmpty($notifs->json('toasts'));
        $this->assertSame('Sin ejecuciones', $notifs->json('last_sync_text'));
    }
}
