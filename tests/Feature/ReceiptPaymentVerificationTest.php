<?php

namespace Tests\Feature;

use App\Models\BinanceConnection;
use App\Models\Order;
use App\Models\PaymentSetting;
use App\Models\PaymentVerificationRequest;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SecondAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReceiptPaymentVerificationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin1;
    private User $admin2;
    private User $customer;
    private BinanceConnection $conn1;
    private BinanceConnection $conn2;
    private Product $productAdmin1;
    private Product $productAdmin2;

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
            'name' => 'Admin Vendedor 1',
            'email' => 'seller1@example.com',
            'password' => Hash::make('SecretPass123'),
            'role_id' => $superAdminRole->id,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->conn1 = BinanceConnection::query()->create([
            'user_id' => $this->admin1->id,
            'name' => 'Conexión Admin 1',
            'api_key' => 'SELLER_ONE_KEY_111111',
            'api_secret_encrypted' => 'SELLER_ONE_SECRET_111111',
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
            'api_key' => 'SELLER_TWO_KEY_222222',
            'api_secret_encrypted' => 'SELLER_TWO_SECRET_222222',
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
            'name' => 'Comprador Real',
            'email' => 'comprador-ocr@example.com',
            'password' => Hash::make('ClientePass123'),
            'role_id' => $customerRole->id,
            'is_active' => true,
        ]);

        $this->productAdmin1 = Product::query()->create([
            'user_id' => $this->admin1->id,
            'name' => 'Producto Admin 1',
            'slug' => 'producto-admin-1',
            'description' => 'Vendido por Admin 1',
            'price_usdt' => '2.00000000',
            'currency' => 'USDT',
            'is_active' => true,
            'is_available' => true,
        ]);

        $this->productAdmin2 = Product::query()->create([
            'user_id' => $this->admin2->id,
            'name' => 'Producto Admin 2',
            'slug' => 'producto-admin-2',
            'description' => 'Vendido por Admin 2',
            'price_usdt' => '2.00000000',
            'currency' => 'USDT',
            'is_active' => true,
            'is_available' => true,
        ]);
    }

    public function test_1_to_3_and_8_ocr_extracts_order_id_queries_correct_seller_api_approves_and_isolates_receipt(): void
    {
        $nowMs = now()->getTimestampMs();
        $capturedApiKeys = [];

        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => $nowMs], 200),
            'https://api.binance.com/sapi/v1/pay/transactions*' => function (HttpClientRequest $request) use (&$capturedApiKeys, $nowMs) {
                $key = $request->header('X-MBX-APIKEY')[0] ?? '';
                $capturedApiKeys[] = $key;

                if ($key === 'SELLER_TWO_KEY_222222') {
                    return Http::response([
                        'code' => '000000',
                        'message' => 'success',
                        'data' => [[
                            'uid' => 1301664858,
                            'orderType' => 'C2C',
                            'transactionId' => 'P_A266QZC5J4W71114',
                            'orderId' => '470507506486591488',
                            'transactionTime' => $nowMs,
                            'amount' => '2',
                            'currency' => 'USDT',
                            'walletType' => 1,
                            'payerInfo' => ['name' => 'RONALD177', 'binanceId' => 475741547],
                            'receiverInfo' => ['binanceId' => 1301664858],
                        ]],
                    ], 200);
                }

                return Http::response(['code' => '000000', 'message' => 'success', 'data' => []], 200);
            },
        ]);

        // Comprador agrega producto de Admin 2 y abre modal Pagar (NO debe crear pedido todavía)
        $this->actingAs($this->customer)->post(route('compras.cart.add'), [
            'product_id' => $this->productAdmin2->id,
            'quantity' => 1,
        ])->assertRedirect(route('compras.index'));

        $co = $this->actingAs($this->customer)->postJson(route('compras.checkout'))
            ->assertOk()
            ->assertJsonPath('order.id', null)
            ->assertJsonPath('payment_config.binance_pay_id', '1301664858');

        $this->assertSame(0, Order::query()->count());

        // Cliente sube captura formato "Id. de orden" y pulsa Verificar; aquí recién se crea el pedido
        $receiptFile = $this->renderBinanceReceiptPng([
            'status' => 'Pago completado',
            'alias' => 'RONALD177',
            'order_label' => 'Id. de orden',
            'order_id' => '470507506486591488',
            'method' => 'Cuenta de spot',
            'paid_with' => '2 USDT',
            'uid' => '1301664858',
        ]);

        $verifyResp = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $co->json('order.checkout_token'),
            'receipt_image' => $receiptFile,
        ], ['Accept' => 'application/json']);

        $verifyResp->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_VERIFIED)
            ->assertJsonPath('status', Order::STATUS_VERIFICADO)
            ->assertJsonPath('message', 'Pago verificado correctamente');

        $order = Order::query()->findOrFail($verifyResp->json('order_id'));
        $this->assertSame($this->admin2->id, $order->seller_id);
        $this->assertSame($this->conn2->id, $order->binance_connection_id);
        $this->assertSame('Verificado', $order->paymentStatusLabel());

        // Verificar que la consulta API utilizó únicamente la API Key del Admin 2 y nunca la del Admin 1
        $this->assertContains('SELLER_TWO_KEY_222222', $capturedApiKeys);
        $this->assertNotContains('SELLER_ONE_KEY_111111', $capturedApiKeys);

        // Verificar que no se exponen datos OCR ni credenciales Binance en respuesta al cliente
        $this->assertArrayNotHasKey('ocr_raw_text', $verifyResp->json());
        $this->assertArrayNotHasKey('failure_reason', $verifyResp->json());

        // Verificar almacenamiento en disco PRIVADO (no en public) y metadatos completos
        $vr = $order->fresh()->latestVerificationRequest;
        $this->assertNotNull($vr);
        $this->assertSame('470507506486591488', $vr->ocr_order_id);
        $this->assertSame('match', $vr->ocr_comparison_result);
        $this->assertSame('GET /sapi/v1/pay/transactions', $vr->binance_source);
        $this->assertSame('P_A266QZC5J4W71114', $vr->binance_transaction_id);
        $this->assertTrue(Storage::disk('local')->exists($vr->receipt_image_path));
        $this->assertFalse(Storage::disk('public')->exists($vr->receipt_image_path));

        // Admin 2 (vendedor propietario) puede ver el pedido, modal OCR y descargar la imagen privada
        $this->actingAs($this->admin2)->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Ver comprobante')
            ->assertSee('470507506486591488')
            ->assertSee('Cuenta de spot')
            ->assertSee('Texto original reconocido por OCR');

        $this->actingAs($this->admin2)->get(route('admin.orders.receipt', [$order, $vr]))->assertOk();

        // Aislamiento estricto: Admin 1 NO puede ver el pedido ni la imagen privada del comprobante de Admin 2 (403)
        $this->actingAs($this->admin1)->get(route('admin.orders.show', $order))->assertForbidden();
        $this->actingAs($this->admin1)->get(route('admin.orders.receipt', [$order, $vr]))->assertForbidden();
    }

    public function test_4_and_7_rejects_mismatch_and_blocks_order_id_reuse(): void
    {
        $nowMs = now()->getTimestampMs();

        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => $nowMs], 200),
            'https://api.binance.com/sapi/v1/pay/transactions*' => Http::response([
                'code' => '000000',
                'message' => 'success',
                'data' => [[
                    'orderType' => 'C2C',
                    'transactionId' => 'P_TX_ADMIN1_001',
                    'orderId' => '469211826325422080',
                    'transactionTime' => $nowMs,
                    'amount' => '2',
                    'currency' => 'USDT',
                    'receiverInfo' => ['binanceId' => 1299657204],
                ]],
            ], 200),
        ]);

        // Pedido 1 (Admin 1, 2 USDT) con comprobante cuyo Order ID NO coincide con Binance
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $this->productAdmin1->id, 'quantity' => 1]);
        $co1 = $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $this->assertSame(0, Order::query()->count());

        $respMismatch = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $co1->json('order.checkout_token'),
            'receipt_image' => $this->renderBinanceReceiptPng([
                'order_label' => 'Order ID',
                'order_id' => '999999999999999999',
                'paid_with' => '2 USDT',
                'uid' => '1299657204',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_MISMATCH)
            ->assertJsonPath('message', 'Verificación no exitosa. Te quedan 2 intentos.')
            ->assertJsonPath('outcome_message', 'El código no coincide');

        $orderMismatch = Order::query()->findOrFail($respMismatch->json('order_id'));
        $this->assertSame(Order::STATUS_PENDIENTE_VERIFICACION, $orderMismatch->fresh()->status);
        $this->assertSame('No verificado', $orderMismatch->fresh()->paymentStatusLabel());

        // Ahora el cliente sube el comprobante real con Order ID 469211826325422080 en el Pedido 1 -> VERIFICADO sin duplicar pedido
        $this->actingAs($this->customer)->post(route('compras.orders.verify', $orderMismatch), [
            'receipt_image' => $this->renderBinanceReceiptPng([
                'order_label' => 'ID de orden',
                'order_id' => '469211826325422080',
                'paid_with' => '2 USDT',
                'uid' => '1299657204',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('status', Order::STATUS_VERIFICADO);

        $this->assertSame(1, Order::query()->count());

        // Pedido 2 intenta reutilizar la misma captura / Order ID 469211826325422080 -> rechazado por bloqueo atómico anti-duplicados
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $this->productAdmin1->id, 'quantity' => 1]);
        $co2 = $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();

        $respDup = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $co2->json('order.checkout_token'),
            'receipt_image' => $this->renderBinanceReceiptPng([
                'order_label' => 'ID de orden',
                'order_id' => '469211826325422080',
                'paid_with' => '2 USDT',
                'uid' => '1299657204',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('message', 'Verificación no exitosa. Te quedan 2 intentos.')
            ->assertJsonPath('outcome_message', 'El código no coincide');

        $orderDuplicate = Order::query()->findOrFail($respDup->json('order_id'));
        $this->assertSame(Order::STATUS_PENDIENTE_VERIFICACION, $orderDuplicate->fresh()->status);
        $this->assertSame('duplicate', $orderDuplicate->fresh()->latestVerificationRequest->ocr_comparison_result);
    }

    public function test_5_no_payments_on_binance_returns_clear_message(): void
    {
        $nowMs = now()->getTimestampMs();

        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => $nowMs], 200),
            'https://api.binance.com/sapi/v1/pay/transactions*' => Http::response(['code' => '000000', 'data' => []], 200),
            'https://api.binance.com/sapi/v1/capital/deposit/hisrec*' => Http::response([], 200),
        ]);

        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $this->productAdmin1->id, 'quantity' => 1]);
        $co = $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $this->assertSame(0, Order::query()->count());

        $respNoPay = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $co->json('order.checkout_token'),
            'receipt_image' => $this->renderBinanceReceiptPng([
                'order_label' => 'ID de orden',
                'order_id' => '469211826325422888',
                'paid_with' => '2 USDT',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_NO_PAYMENTS)
            ->assertJsonPath('message', 'Verificación no exitosa. Te quedan 2 intentos.')
            ->assertJsonPath('outcome_message', 'No se recibió ningún pago');

        $order = Order::query()->findOrFail($respNoPay->json('order_id'));
        $this->assertSame('No confirmado (Sin pago)', $order->fresh()->paymentStatusLabel());

        $this->assertSame(
            'No se encontraron transferencias al sincronizar con Binance.',
            $order->fresh()->latestVerificationRequest->result_message
        );
        $this->assertNull($order->fresh()->latestVerificationRequest->receipt_image_path);
        $this->assertNull($order->fresh()->latestVerificationRequest->ocr_raw_text);
        $this->assertNull($order->fresh()->latestVerificationRequest->ocr_extracted_data);
    }

    public function test_6_illegible_or_invalid_receipt_stops_without_binance_query(): void
    {
        Http::fake(); // Si llamara a Binance fallaría o podríamos verificar que no hizo requests

        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $this->productAdmin1->id, 'quantity' => 1]);
        $co = $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $token = (string) $co->json('order.checkout_token');

        // Archivo falso con extensión .jpg pero bytes no válidos -> rechazado 422 sin crear pedido ni ejecutar OCR
        $fakePdf = UploadedFile::fake()->create('comprobante.jpg', 20, 'application/pdf');
        $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $token,
            'receipt_image' => $fakePdf,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('receipt_image');
        $this->assertSame(0, Order::query()->count());

        // Imagen en blanco / ilegible -> se registra el intento fallido SIN guardar imagen ni datos OCR
        $blankPath = tempnam(sys_get_temp_dir(), 'blank_') . '.png';
        $blankImg = imagecreatetruecolor(400, 300);
        imagefill($blankImg, 0, 0, imagecolorallocate($blankImg, 255, 255, 255));
        imagepng($blankImg, $blankPath);
        imagedestroy($blankImg);

        $blankFile = new UploadedFile($blankPath, 'ilegible.png', 'image/png', null, true);

        $respBlank = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $token,
            'receipt_image' => $blankFile,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_UNIDENTIFIED)
            ->assertJsonPath('message', 'Verificación no exitosa. Te quedan 2 intentos.')
            ->assertJsonPath('outcome_message', 'No se pudo identificar el código. Sube otra captura');

        Http::assertNothingSent();
        $this->assertSame(1, Order::query()->count());
        $order = Order::query()->findOrFail($respBlank->json('order_id'));
        $this->assertSame(Order::STATUS_PENDIENTE_VERIFICACION, $order->status);
        $this->assertSame('No verificado', $order->paymentStatusLabel());
        $failedVr = $order->latestVerificationRequest;
        $this->assertSame('No se pudo leer correctamente el comprobante.', $failedVr->result_message);
        $this->assertNull($failedVr->receipt_image_path);
        $this->assertNull($failedVr->ocr_raw_text);
        $this->assertNull($failedVr->ocr_extracted_data);
        $this->assertEmpty(Storage::disk('local')->allFiles('ocr-temp'));
    }

    public function test_multi_product_exact_total_rejects_partial_overpaid_and_precision_mismatches_and_approves_exact_3_usdt(): void
    {
        // Tres productos distintos de 1 USDT del Admin 1 => total real del pedido: 3 USDT
        $p1 = Product::query()->create([
            'user_id' => $this->admin1->id,
            'name' => 'Producto 1 USDT',
            'slug' => 'prod-1-usdt',
            'price_usdt' => '1.00000000',
            'currency' => 'USDT',
            'is_active' => true,
            'is_available' => true,
        ]);
        $p2 = Product::query()->create([
            'user_id' => $this->admin1->id,
            'name' => 'Producto 2 USDT',
            'slug' => 'prod-2-usdt',
            'price_usdt' => '1.00000000',
            'currency' => 'USDT',
            'is_active' => true,
            'is_available' => true,
        ]);
        $p3 = Product::query()->create([
            'user_id' => $this->admin1->id,
            'name' => 'Producto 3 USDT',
            'slug' => 'prod-3-usdt',
            'price_usdt' => '1.00000000',
            'currency' => 'USDT',
            'is_active' => true,
            'is_available' => true,
        ]);

        $nowMs = now()->getTimestampMs();

        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => $nowMs], 200),
            'https://api.binance.com/sapi/v1/pay/transactions*' => Http::response([
                'code' => '000000',
                'message' => 'success',
                'data' => [
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'P_TX_PARTIAL_1',
                        'orderId' => '471100000000000001',
                        'transactionTime' => $nowMs,
                        'amount' => '1',
                        'currency' => 'USDT',
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'P_TX_PARTIAL_2',
                        'orderId' => '471100000000000002',
                        'transactionTime' => $nowMs + 100,
                        'amount' => '2',
                        'currency' => 'USDT',
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'P_TX_OVERPAY_4',
                        'orderId' => '471100000000000004',
                        'transactionTime' => $nowMs + 200,
                        'amount' => '4',
                        'currency' => 'USDT',
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'P_TX_TINY_DIFF',
                        'orderId' => '471100000000000005',
                        'transactionTime' => $nowMs + 250,
                        'amount' => '3.00000001',
                        'currency' => 'USDT',
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'P_TX_EXACT_3',
                        'orderId' => '471100000000000003',
                        'transactionTime' => $nowMs + 300,
                        'amount' => '3',
                        'currency' => 'USDT',
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                ],
            ], 200),
        ]);

        // Agregar los 3 productos de 1 USDT al carrito y abrir modal de pago (NO debe crear pedido todavía)
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $p1->id, 'quantity' => 1]);
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $p2->id, 'quantity' => 1]);
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $p3->id, 'quantity' => 1]);
        $co3Usdt = $this->actingAs($this->customer)->postJson(route('compras.checkout'))
            ->assertOk()
            ->assertJsonPath('order.id', null)
            ->assertJsonPath('order.total_usdt', '3');
        $this->assertSame(0, Order::query()->count());

        // Caso 1: Order ID coincide, Binance tiene 1 USDT (pago parcial), OCR dice 3 USDT -> crea 1 pedido rechazado
        $respCase1 = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $co3Usdt->json('order.checkout_token'),
            'receipt_image' => $this->renderBinanceReceiptPng([
                'order_label' => 'ID de orden',
                'order_id' => '471100000000000001',
                'paid_with' => '3 USDT',
                'uid' => '1299657204',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_AMOUNT_MISMATCH)
            ->assertJsonPath('status', Order::STATUS_PENDIENTE_VERIFICACION)
            ->assertJsonPath('message', 'Verificación no exitosa. Te quedan 2 intentos.')
            ->assertJsonPath('outcome_message', 'El importe recibido no coincide con el total de la compra');

        $order3Usdt = Order::query()->findOrFail($respCase1->json('order_id'));
        $this->assertSame('3.00000000', $order3Usdt->total_usdt);
        $this->assertSame(3, $order3Usdt->items()->count());
        $this->assertSame(1, Order::query()->count());

        // Repetición idempotente con el mismo checkout_token (ej. doble clic, intento #2) NO debe crear un 2do pedido
        $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $co3Usdt->json('order.checkout_token'),
            'receipt_image' => $this->renderBinanceReceiptPng([
                'order_label' => 'ID de orden',
                'order_id' => '471100000000000002',
                'paid_with' => '2 USDT',
                'uid' => '1299657204',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('order_id', $order3Usdt->id)
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_AMOUNT_MISMATCH)
            ->assertJsonPath('attempts_remaining', 1)
            ->assertJsonPath('message', 'Verificación no exitosa. Te queda 1 intento.')
            ->assertJsonPath('outcome_message', 'El importe recibido no coincide con el total de la compra');
        $this->assertSame(1, Order::query()->count());

        // Caso 3 (intento #3): Binance tiene 4 USDT (importe superior) -> tampoco debe aprobarse y agota los 3 intentos
        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order3Usdt), [
            'receipt_image' => $this->renderBinanceReceiptPng([
                'order_label' => 'ID de orden',
                'order_id' => '471100000000000004',
                'paid_with' => '4 USDT',
                'uid' => '1299657204',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_AMOUNT_MISMATCH)
            ->assertJsonPath('attempts_remaining', 0)
            ->assertJsonPath('attempts_exhausted', true)
            ->assertJsonPath('message', 'Has agotado los 3 intentos de verificación disponibles para este pedido. Ya no puedes enviar más comprobantes.')
            ->assertJsonPath('outcome_message', 'El importe recibido no coincide con el total de la compra');

        // Los 3 intentos fallidos registran únicamente su resultado breve sin conservar imágenes ni datos OCR
        $this->assertSame(3, $order3Usdt->verificationRequests()->count());
        $failedAttempts = $order3Usdt->verificationRequests()->reorder('id', 'asc')->get();
        $failedAttempt1 = $failedAttempts->first();
        $failedAttempt3 = $failedAttempts->last();
        $this->assertSame('amount_mismatch', $failedAttempt1->ocr_comparison_result);
        $this->assertSame('El monto del pago no coincide.', $failedAttempt1->result_message);
        $this->assertSame('El monto del pago no coincide.', $failedAttempt3->result_message);
        $this->assertNull($failedAttempt1->receipt_image_path);
        $this->assertNull($failedAttempt1->ocr_raw_text);
        $this->assertNull($failedAttempt1->ocr_extracted_data);
        $this->assertNull($failedAttempt1->verification_payload);
        $this->assertEmpty(Storage::disk('local')->allFiles("order-receipts/order-{$order3Usdt->id}"));
        $this->assertSame(Order::STATUS_CANCELADO, $order3Usdt->fresh()->status);
        $this->assertNotNull($order3Usdt->fresh()->cancelled_at);

        // Nuevo pedido de 3 USDT para validar diferencia decimal mínima, discrepancia OCR vs Binance y aprobación exacta
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $p1->id, 'quantity' => 1]);
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $p2->id, 'quantity' => 1]);
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $p3->id, 'quantity' => 1]);
        $co3UsdtB = $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();

        // Caso 4 (intento #1): Diferencia decimal mínima (3.00000001 USDT vs 3.00000000 USDT) -> comparación bcmath exacta rechaza
        $respCase4 = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $co3UsdtB->json('order.checkout_token'),
            'receipt_image' => $this->renderBinanceReceiptPng([
                'order_label' => 'ID de orden',
                'order_id' => '471100000000000005',
                'paid_with' => '3.00000001 USDT',
                'uid' => '1299657204',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_AMOUNT_MISMATCH)
            ->assertJsonPath('message', 'Verificación no exitosa. Te quedan 2 intentos.')
            ->assertJsonPath('outcome_message', 'El importe recibido no coincide con el total de la compra');

        $order3UsdtB = Order::query()->findOrFail($respCase4->json('order_id'));

        // Caso 4B (intento #2): Pedido 3 USDT y Binance 3 USDT coinciden, pero OCR de la captura dice 2 USDT -> rechazado igualmente
        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order3UsdtB), [
            'receipt_image' => $this->renderBinanceReceiptPng([
                'order_label' => 'ID de orden',
                'order_id' => '471100000000000003',
                'paid_with' => '2 USDT',
                'uid' => '1299657204',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_AMOUNT_MISMATCH)
            ->assertJsonPath('message', 'Verificación no exitosa. Te queda 1 intento.')
            ->assertJsonPath('outcome_message', 'El importe recibido no coincide con el total de la compra');

        $this->actingAs($this->admin1)->get(route('admin.orders.show', $order3UsdtB))
            ->assertOk()
            ->assertSee('Historial de verificaciones')
            ->assertSee('El monto del pago no coincide.')
            ->assertDontSee('Ver comprobante')
            ->assertDontSee('Ver información OCR');

        // Caso 5 (intento #3): OCR 3 USDT + Binance 3 USDT + Pedido 3 USDT -> los tres coinciden exactamente en USDT => APROBADO
        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order3UsdtB), [
            'receipt_image' => $this->renderBinanceReceiptPng([
                'order_label' => 'ID de orden',
                'order_id' => '471100000000000003',
                'paid_with' => '3 USDT',
                'uid' => '1299657204',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_VERIFIED)
            ->assertJsonPath('status', Order::STATUS_VERIFICADO)
            ->assertJsonPath('message', 'Pago verificado correctamente');

        $approvedOrder = $order3UsdtB->fresh();
        $this->actingAs($this->admin1)->get(route('admin.orders.show', $approvedOrder))
            ->assertOk()
            ->assertSee('Pago verificado correctamente.')
            ->assertSee('Ver comprobante')
            ->assertSee('Ver información OCR')
            ->assertSee('Importe OCR (comprobante)')
            ->assertSee('Importe Binance (API)')
            ->assertSee('Importe Pedido (Laravel)');
        $this->assertSame(Order::STATUS_VERIFICADO, $approvedOrder->status);
        $this->assertSame(3, $approvedOrder->verificationAttemptsUsed());
        $this->assertTrue(data_get($approvedOrder->latestVerificationRequest->verification_payload, 'cross_amount_validation.all_three_match'));
        $this->assertSame('match', data_get($approvedOrder->latestVerificationRequest->verification_payload, 'cross_amount_validation.result'));
    }

    public function test_abandoning_payment_modal_creates_zero_orders_and_payment_made_during_modal_session_verifies(): void
    {
        $paid15MinAgoMs = now()->subMinutes(15)->getTimestampMs();

        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => now()->getTimestampMs()], 200),
            'https://api.binance.com/sapi/v1/pay/transactions*' => Http::response([
                'code' => '000000',
                'message' => 'success',
                'data' => [[
                    'orderType' => 'C2C',
                    'transactionId' => 'P_TX_MODAL_WINDOW_15M',
                    'orderId' => '472200000000000015',
                    'transactionTime' => $paid15MinAgoMs,
                    'amount' => '2',
                    'currency' => 'USDT',
                    'receiverInfo' => ['binanceId' => 1299657204],
                ]],
            ], 200),
        ]);

        // 1. Cliente agrega producto y abre varias veces Pagar / Ya pagué sin subir comprobante
        $this->actingAs($this->customer)->post(route('compras.cart.add'), [
            'product_id' => $this->productAdmin1->id,
            'quantity' => 1,
        ])->assertRedirect(route('compras.index'));

        $co = $this->actingAs($this->customer)->postJson(route('compras.checkout'))
            ->assertOk()
            ->assertJsonPath('order.id', null);

        // Enviar Verificar sin imagen -> 422 sin crear pedidos
        $this->actingAs($this->customer)->postJson(route('compras.checkout.verify'), [
            'checkout_token' => $co->json('order.checkout_token'),
        ])->assertStatus(422);

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, PaymentVerificationRequest::query()->count());

        // Carrito sigue intacto si el cliente cerró el modal y volvió luego
        $this->actingAs($this->customer)->get(route('compras.index'))
            ->assertOk()
            ->assertSee($this->productAdmin1->name)
            ->assertSee('Total a pagar');

        // 2. Cliente finalmente sube el comprobante de un pago hecho 15 min atrás mientras miraba el modal -> crea 1 pedido y lo verifica
        $resp = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $co->json('order.checkout_token'),
            'receipt_image' => $this->renderBinanceReceiptPng([
                'order_label' => 'ID de orden',
                'order_id' => '472200000000000015',
                'paid_with' => '2 USDT',
                'uid' => '1299657204',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('status', Order::STATUS_VERIFICADO);

        $this->assertSame(1, Order::query()->count());
        $order = Order::query()->findOrFail($resp->json('order_id'));
        $this->assertSame('Verificado', $order->paymentStatusLabel());

        // Admin Pedidos muestra columnas claras Estado pedido / Estado pago
        $this->actingAs($this->admin1)->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee('VERIFICADO');
    }

    public function test_admin_can_delete_own_order_with_cleanup_while_enforcing_isolation(): void
    {
        $nowMs = now()->getTimestampMs();

        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => $nowMs], 200),
            'https://api.binance.com/sapi/v1/pay/transactions*' => Http::response([
                'code' => '000000',
                'message' => 'success',
                'data' => [[
                    'orderType' => 'C2C',
                    'transactionId' => 'P_TX_DEL_001',
                    'orderId' => '473300000000000001',
                    'transactionTime' => $nowMs,
                    'amount' => '2',
                    'currency' => 'USDT',
                    'receiverInfo' => ['binanceId' => 1299657204],
                ]],
            ], 200),
        ]);

        // Pedido 1 (Admin 1, verificado con comprobante privado)
        $this->actingAs($this->customer)->post(route('compras.cart.add'), [
            'product_id' => $this->productAdmin1->id,
            'quantity' => 1,
        ]);
        $co1 = $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $resp1 = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $co1->json('order.checkout_token'),
            'receipt_image' => $this->renderBinanceReceiptPng([
                'order_label' => 'ID de orden',
                'order_id' => '473300000000000001',
                'paid_with' => '2 USDT',
                'uid' => '1299657204',
            ]),
        ], ['Accept' => 'application/json'])->assertOk();

        $order1 = Order::query()->findOrFail($resp1->json('order_id'));
        $receipt1Path = $order1->latestVerificationRequest->receipt_image_path;
        $this->assertTrue(Storage::disk('local')->exists($receipt1Path));

        // Pedido 2 (Admin 2, debe permanecer intacto)
        $this->actingAs($this->customer)->post(route('compras.cart.add'), [
            'product_id' => $this->productAdmin2->id,
            'quantity' => 1,
        ]);
        $co2 = $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $resp2 = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $co2->json('order.checkout_token'),
            'receipt_image' => $this->renderBinanceReceiptPng([
                'order_label' => 'ID de orden',
                'order_id' => '473300000000000999',
                'paid_with' => '2 USDT',
                'uid' => '1301664858',
            ]),
        ], ['Accept' => 'application/json'])->assertOk();
        $order2 = Order::query()->findOrFail($resp2->json('order_id'));

        // La vista de pedidos muestra el icono de eliminar y el modal de confirmación
        $this->actingAs($this->admin1)->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('btn-delete-order')
            ->assertSee('¿Eliminar este pedido?')
            ->assertSee('Esta acción no se puede deshacer.')
            ->assertSee('Cancelar')
            ->assertSee('Eliminar');

        // Cliente y Admin ajeno reciben 403 al intentar eliminar pedido de Admin 1
        $this->actingAs($this->customer)->delete(route('admin.orders.destroy', $order1))->assertForbidden();
        $this->actingAs($this->admin2)->delete(route('admin.orders.destroy', $order1))->assertForbidden();
        $this->assertDatabaseHas('orders', ['id' => $order1->id]);

        // Admin 1 confirma la eliminación de su propio pedido
        $this->actingAs($this->admin1)->delete(route('admin.orders.destroy', $order1))
            ->assertRedirect(route('admin.orders.index'))
            ->assertSessionHas('success');

        // Pedido 1, sus ítems, solicitudes y archivo privado fueron eliminados sin dejar huérfanos
        $this->assertDatabaseMissing('orders', ['id' => $order1->id]);
        $this->assertDatabaseMissing('order_items', ['order_id' => $order1->id]);
        $this->assertDatabaseMissing('payment_verification_requests', ['order_id' => $order1->id]);
        $this->assertFalse(Storage::disk('local')->exists($receipt1Path));
        $this->assertDatabaseHas('pay_orders', [
            'transaction_id_external' => 'P_TX_DEL_001',
            'used_for_order_id' => null,
            'used_at' => null,
        ]);

        // Pedido 2 (ajeno) permanece completamente intacto con su intento fallido registrado
        $this->assertDatabaseHas('orders', ['id' => $order2->id]);
        $this->assertDatabaseHas('payment_verification_requests', [
            'id' => $order2->latestVerificationRequest->id,
            'order_id' => $order2->id,
        ]);
        $this->assertNull($order2->latestVerificationRequest->receipt_image_path);
    }

    /**
     * @param  array<string, string>  $data
     */
    private function renderBinanceReceiptPng(array $data): UploadedFile
    {
        $fontPath = 'C:\\Windows\\Fonts\\arial.ttf';
        $path = tempnam(sys_get_temp_dir(), 'bn_test_rcpt_') . '.png';
        $img = imagecreatetruecolor(820, 960);
        $bg = imagecolorallocate($img, 18, 22, 28);
        $white = imagecolorallocate($img, 240, 242, 245);
        $muted = imagecolorallocate($img, 165, 173, 185);
        imagefill($img, 0, 0, $bg);

        imagettftext($img, 22, 0, 280, 110, $white, $fontPath, $data['status'] ?? 'Pago exitoso');
        imagettftext($img, 20, 0, 320, 180, $white, $fontPath, $data['alias'] ?? 'User-bcfd183f');
        imagettftext($img, 18, 0, 70, 320, $muted, $fontPath, $data['order_label'] ?? 'ID de orden');
        imagettftext($img, 18, 0, 380, 320, $white, $fontPath, $data['order_id']);
        imagettftext($img, 18, 0, 70, 400, $muted, $fontPath, 'Método de pago');
        imagettftext($img, 18, 0, 380, 400, $white, $fontPath, $data['method'] ?? 'Cuenta de Fondos');
        imagettftext($img, 18, 0, 70, 480, $muted, $fontPath, 'Pagado con');
        imagettftext($img, 18, 0, 380, 480, $white, $fontPath, $data['paid_with'] ?? '2 USDT');

        if (! empty($data['uid'])) {
            imagettftext($img, 18, 0, 70, 560, $muted, $fontPath, 'UID');
            imagettftext($img, 18, 0, 380, 560, $white, $fontPath, $data['uid']);
        }

        imagepng($img, $path);
        imagedestroy($img);

        return new UploadedFile($path, 'comprobante-binance.png', 'image/png', null, true);
    }
}
