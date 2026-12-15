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
        Storage::fake('local');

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

        // Checkout SIN enviar comprobante NO debe crear ningún pedido y conserva el carrito intacto
        $resp = $this->actingAs($this->customer)->postJson(route('compras.checkout'), [
            'total_usdt' => '0.01',
            'price' => '0.01',
        ]);

        $resp->assertOk()
            ->assertJsonPath('order.id', null)
            ->assertJsonPath('order.total_usdt', '4')
            ->assertJsonPath('order.status', 'SIN REGISTRAR')
            ->assertJsonPath('order.submit_url', route('compras.checkout.verify'))
            ->assertJsonPath('payment_config.binance_pay_id', '1299657204');

        $this->assertSame(0, Order::query()->count());

        $this->actingAs($this->customer)->get(route('compras.index'))
            ->assertOk()
            ->assertSee('binancePayIdDisplay')
            ->assertDontSee('binancePayIdCopyInput');

        // Al enviar comprobante y pulsar Verificar, recién se crea el pedido (3 ítems = 4 USDT)
        $token = (string) $resp->json('order.checkout_token');
        $verifyCreateResp = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $token,
            'receipt_image' => $this->createReceiptUploadedFile('469211826325422001', '4 USDT'),
        ], ['Accept' => 'application/json'])->assertOk();

        $order = Order::query()->firstOrFail();
        $this->assertSame($order->id, $verifyCreateResp->json('order_id'));
        $this->assertSame('4.00000000', $order->total_usdt);
        $this->assertSame(3, $order->items()->count());
        $this->assertSame('No verificado', $order->paymentStatusLabel());

        // Opción B muestra el ID de Binance como texto fijo de solo lectura con botón copiar (sin <input> ni <textarea>)
        $this->actingAs($this->customer)->get(route('compras.orders.show', $order))
            ->assertOk()
            ->assertSee('<span id="detailPayId"', false)
            ->assertSee('1299657204')
            ->assertSee('btnCopyDetailPayId')
            ->assertDontSee('binancePayIdCopyInput')
            ->assertDontSee('<input type="text" id="detailPayId"', false);

        // Otro cliente NO puede ver ni verificar el pedido ajeno
        $this->actingAs($this->otherCustomer)->get(route('compras.orders.show', $order))->assertForbidden();
        $receiptFile = $this->createReceiptUploadedFile('469211826325422001', '1 USDT');
        $this->actingAs($this->otherCustomer)->post(route('compras.orders.verify', $order), [
            'receipt_image' => $receiptFile,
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

        // Pedido 1 (1 USDT) -> abre checkout (0 pedidos), luego sube comprobante 469211826325422001 (CASO C)
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $co1 = $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $this->assertSame(0, Order::query()->count());

        $resp1 = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $co1->json('order.checkout_token'),
            'receipt_image' => $this->createReceiptUploadedFile('469211826325422001', '1 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_VERIFIED)
            ->assertJsonPath('status', Order::STATUS_VERIFICADO)
            ->assertJsonPath('message', 'Pago verificado correctamente');
        $order1 = Order::query()->findOrFail($resp1->json('order_id'));

        // Pedido 2 (1 USDT) -> sube comprobante con Order ID 469211826325422099 (CASO C)
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $co2 = $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $resp2 = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $co2->json('order.checkout_token'),
            'receipt_image' => $this->createReceiptUploadedFile('469211826325422099', '1 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_VERIFIED)
            ->assertJsonPath('status', Order::STATUS_VERIFICADO);
        $order2 = Order::query()->findOrFail($resp2->json('order_id'));

        // Pedido 3 (1 USDT) -> intenta reutilizar 469211826325422001 (CASO B: El código no coincide, sin confirmar)
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $co3 = $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $resp3 = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $co3->json('order.checkout_token'),
            'receipt_image' => $this->createReceiptUploadedFile('469211826325422001', '1 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_MISMATCH)
            ->assertJsonPath('status', Order::STATUS_PENDIENTE_VERIFICACION)
            ->assertJsonPath('message', 'Verificación no exitosa. Te quedan 2 intentos.')
            ->assertJsonPath('outcome_message', 'El código no coincide');
        $order3 = Order::query()->findOrFail($resp3->json('order_id'));

        // Pedido 1 y Pedido 2 confirmados como VERIFICADO
        $this->assertSame(Order::STATUS_VERIFICADO, $order1->fresh()->status);
        $this->assertNotNull($order1->fresh()->verified_at);
        $this->assertSame(Order::STATUS_VERIFICADO, $order2->fresh()->status);

        // Pedido 3 NO puede reutilizar la transacción -> quedó PENDIENTE DE VERIFICACIÓN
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

        // Admin puede ver el listado, detalle de pedidos y comprobante privado
        $this->actingAs($this->admin)->get(route('admin.orders.index'))->assertOk()->assertSee($order1->order_number);
        $this->actingAs($this->admin)->get(route('admin.orders.show', $order1))->assertOk()->assertSee('469211826325422001')->assertSee('Ver comprobante');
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
        $co = $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $this->assertSame(0, Order::query()->count());

        $resp = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $co->json('order.checkout_token'),
            'receipt_image' => $this->createReceiptUploadedFile('469211826300000001', '1 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_NO_PAYMENTS)
            ->assertJsonPath('status', Order::STATUS_PENDIENTE_VERIFICACION)
            ->assertJsonPath('message', 'Verificación no exitosa. Te quedan 2 intentos.')
            ->assertJsonPath('outcome_message', 'No se recibió ningún pago');

        $order = Order::query()->findOrFail($resp->json('order_id'));
        $this->assertSame('No confirmado (Sin pago)', $order->fresh()->paymentStatusLabel());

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
                        'orderId' => '469211826325499991',
                        'transactionTime' => $nowMs + 10,
                        'amount' => '1',
                        'currency' => 'USDT',
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'P_WRONG_CURR',
                        'orderId' => '469211826325499992',
                        'transactionTime' => $nowMs + 20,
                        'amount' => '1',
                        'currency' => 'BNB',
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'P_WRONG_REC',
                        'orderId' => '469211826325499993',
                        'transactionTime' => $nowMs + 30,
                        'amount' => '1',
                        'currency' => 'USDT',
                        'receiverInfo' => ['binanceId' => 9999999999],
                    ],
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'P_OUTBOUND',
                        'orderId' => '469211826325499994',
                        'transactionTime' => $nowMs + 40,
                        'amount' => '-1',
                        'currency' => 'USDT',
                        'payerInfo' => ['binanceId' => 1299657204],
                        'receiverInfo' => ['binanceId' => 1108045386],
                    ],
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'P_NOT_COMPLETED',
                        'orderId' => '469211826325499995',
                        'status' => 'CANCELED',
                        'transactionTime' => $nowMs + 50,
                        'amount' => '1',
                        'currency' => 'USDT',
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                ],
            ], 200),
        ]);

        $submitOrder = function (int $qty, string $orderId, string $amountText = '1 USDT') use ($product): array {
            $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $product->id, 'quantity' => $qty]);
            $co = $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
            $resp = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
                'checkout_token' => $co->json('order.checkout_token'),
                'receipt_image' => $this->createReceiptUploadedFile($orderId, $amountText),
            ], ['Accept' => 'application/json'])->assertOk();
            $order = Order::query()->findOrFail($resp->json('order_id'));

            return [$order, $resp];
        };

        [$orderWrongCode, $wrongCodeResp] = $submitOrder(1, '469211826399999999', '1 USDT');
        [$orderWrongAmount] = $submitOrder(2, '469211826325499991', '2 USDT');
        [$orderWrongCurrency] = $submitOrder(1, '469211826325499992', '1 USDT');
        [$orderWrongReceiver] = $submitOrder(1, '469211826325499993', '1 USDT');
        [$orderOutbound] = $submitOrder(1, '469211826325499994', '1 USDT');
        [$orderNotCompleted] = $submitOrder(1, '469211826325499995', '1 USDT');

        // CASO B: existen pagos recientes pero Order ID no coincide -> únicamente "El código no coincide" sin detalles de Binance
        $wrongCodeResp
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_MISMATCH)
            ->assertJsonPath('message', 'Verificación no exitosa. Te quedan 2 intentos.')
            ->assertJsonPath('outcome_message', 'El código no coincide');
        $this->assertArrayNotHasKey('failure_reason', $wrongCodeResp->json());

        foreach ([$orderWrongCode, $orderWrongAmount, $orderWrongCurrency, $orderWrongReceiver, $orderOutbound, $orderNotCompleted] as $ord) {
            $this->assertSame(Order::STATUS_PENDIENTE_VERIFICACION, $ord->fresh()->status);
            $this->assertNull($ord->fresh()->pay_transaction_id);
        }

        // Todas las transacciones reales de Binance quedaron guardadas en MySQL aunque la verificación fallara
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

        // Cliente sube captura correcta en el MISMO pedido $orderWrongCode (2do intento) -> pasa a VERIFICADO sin duplicar pedido
        $ordersBeforeRetry = Order::query()->count();
        $this->actingAs($this->customer)->post(route('compras.orders.verify', $orderWrongCode), [
            'receipt_image' => $this->createReceiptUploadedFile('469211826325499999', '1 USDT'),
        ], ['Accept' => 'application/json'])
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
        $co = $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $this->assertSame(0, Order::query()->count());

        $respFail = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $co->json('order.checkout_token'),
            'receipt_image' => $this->createReceiptUploadedFile('469211826325422999', '1 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_API_ERROR)
            ->assertJsonPath('connection_error', true)
            ->assertJsonPath('status', Order::STATUS_PENDIENTE_VERIFICACION)
            ->assertJsonPath('message', 'Verificación no exitosa. Te quedan 2 intentos.')
            ->assertJsonPath('outcome_message', 'No se pudo consultar Binance. Inténtalo nuevamente');

        $order = Order::query()->findOrFail($respFail->json('order_id'));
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

    private function createReceiptUploadedFile(string $orderId, string $amountText = '1 USDT'): UploadedFile
    {
        $fontPath = 'C:\\Windows\\Fonts\\arial.ttf';
        $path = tempnam(sys_get_temp_dir(), 'shop_ocr_') . '.png';
        $img = imagecreatetruecolor(820, 900);
        $bg = imagecolorallocate($img, 18, 22, 28);
        $white = imagecolorallocate($img, 240, 242, 245);
        $muted = imagecolorallocate($img, 165, 173, 185);
        imagefill($img, 0, 0, $bg);

        imagettftext($img, 22, 0, 280, 120, $white, $fontPath, 'Pago completado');
        imagettftext($img, 20, 0, 320, 190, $white, $fontPath, 'TiendaAdmin');
        imagettftext($img, 18, 0, 70, 340, $muted, $fontPath, 'ID de orden');
        imagettftext($img, 18, 0, 380, 340, $white, $fontPath, $orderId);
        imagettftext($img, 18, 0, 70, 420, $muted, $fontPath, 'Método de pago');
        imagettftext($img, 18, 0, 380, 420, $white, $fontPath, 'Cuenta de Fondos');
        imagettftext($img, 18, 0, 70, 500, $muted, $fontPath, 'Pagado con');
        imagettftext($img, 18, 0, 380, 500, $white, $fontPath, $amountText);
        imagettftext($img, 18, 0, 70, 580, $muted, $fontPath, 'UID');
        imagettftext($img, 18, 0, 380, 580, $white, $fontPath, '1299657204');

        imagepng($img, $path);
        imagedestroy($img);

        return new UploadedFile($path, 'comprobante-test.png', 'image/png', null, true);
    }
}
