<?php

namespace Tests\Feature;

use App\Models\BinanceConnection;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentSetting;
use App\Models\PaymentVerificationRequest;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VerificationHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $otherAdmin;
    private User $customer;
    private User $otherCustomer;
    private BinanceConnection $connection;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Storage::fake('public');
        Storage::fake('local');

        $this->seed(RolePermissionSeeder::class);

        $superAdminRole = Role::query()->where('name', 'super_admin')->firstOrFail();
        $customerRole = Role::query()->where('name', 'customer')->firstOrFail();

        $this->admin = User::query()->create([
            'name' => 'Vendedor Principal',
            'email' => 'seller-hist@example.com',
            'password' => Hash::make('SellerPass123'),
            'role_id' => $superAdminRole->id,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->otherAdmin = User::query()->create([
            'name' => 'Otro Vendedor',
            'email' => 'other-seller-hist@example.com',
            'password' => Hash::make('SellerPass123'),
            'role_id' => $superAdminRole->id,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->connection = BinanceConnection::query()->create([
            'user_id' => $this->admin->id,
            'name' => 'Binance Hist Conn',
            'api_key' => 'HIST_API_KEY_12345',
            'api_secret_encrypted' => 'HIST_SECRET_12345',
            'environment' => BinanceConnection::ENV_PRODUCTION,
            'enabled_modules' => ['pay'],
            'enabled' => true,
            'connection_status' => BinanceConnection::STATUS_CONNECTED,
        ]);

        PaymentSetting::query()->create([
            'user_id' => $this->admin->id,
            'binance_pay_id' => '1299657204',
            'binance_uid' => '1299657204',
            'is_active' => true,
            'updated_by' => $this->admin->id,
        ]);

        $this->customer = User::query()->create([
            'name' => 'Cliente Historial',
            'email' => 'buyer-hist@example.com',
            'password' => Hash::make('BuyerPass123'),
            'role_id' => $customerRole->id,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->otherCustomer = User::query()->create([
            'name' => 'Cliente Ajeno',
            'email' => 'other-buyer-hist@example.com',
            'password' => Hash::make('BuyerPass123'),
            'role_id' => $customerRole->id,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->product = Product::query()->create([
            'user_id' => $this->admin->id,
            'name' => 'Servicio Digital 10 USDT',
            'slug' => 'servicio-digital-10-usdt',
            'price_usdt' => '10.00000000',
            'currency' => 'USDT',
            'is_active' => true,
            'is_available' => true,
        ]);
    }

    public function test_three_attempts_history_selective_storage_admin_view_and_receipt_authorization(): void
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
                        'transactionId' => 'TX_HIST_WRONG_AMOUNT',
                        'orderId' => '490000000000000111',
                        'transactionTime' => $nowMs,
                        'amount' => '4',
                        'currency' => 'USDT',
                        'orderStatus' => 'PAID',
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                    [
                        'orderType' => 'C2C',
                        'transactionId' => 'TX_HIST_VALID_001',
                        'orderId' => '490000000000000222',
                        'transactionTime' => $nowMs,
                        'amount' => '10',
                        'currency' => 'USDT',
                        'orderStatus' => 'PAID',
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $this->product->id, 'quantity' => 1]);
        $co = $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $token = (string) $co->json('order.checkout_token');

        // Intento 1: Order ID incorrecto -> mensaje exacto + sin imagen ni OCR guardado
        $resp1 = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $token,
            'receipt_image' => $this->makeReceiptPng('490000000000000999', '10 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('attempts_used', 1);

        $order = Order::query()->findOrFail($resp1->json('order_id'));

        // Intento 2: Order ID correcto con monto incorrecto -> mensaje exacto + sin imagen ni OCR guardado
        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order), [
            'receipt_image' => $this->makeReceiptPng('490000000000000111', '10 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('attempts_used', 2);

        // Escenario 11: envío duplicado concurrente mientras el pedido está bloqueado -> 409 sin crear registro ni consumir intento
        $lock = Cache::lock("order_verify_{$order->id}", 45);
        $this->assertTrue($lock->get());
        try {
            $this->actingAs($this->customer)->post(route('compras.orders.verify', $order), [
                'receipt_image' => $this->makeReceiptPng('490000000000000222', '10 USDT'),
            ], ['Accept' => 'application/json'])
                ->assertStatus(409)
                ->assertJsonPath('busy', true);
            $this->assertSame(2, $order->verificationRequests()->count());
            $this->assertSame(2, $order->fresh()->verificationAttemptsUsed());
        } finally {
            $lock->release();
        }

        // Intento 3: Comprobante válido -> verificado correctamente, guarda imagen + OCR + datos transacción
        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order), [
            'receipt_image' => $this->makeReceiptPng('490000000000000222', '10 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('status', Order::STATUS_VERIFICADO)
            ->assertJsonPath('attempts_used', 3);

        // No quedan archivos temporales en ocr-temp
        $this->assertEmpty(Storage::disk('local')->allFiles('ocr-temp'));

        // Solo existe 1 imagen guardada para este pedido (la del intento 3 exitoso)
        $storedFiles = Storage::disk('local')->allFiles("order-receipts/order-{$order->id}");
        $this->assertCount(1, $storedFiles);

        $attempts = PaymentVerificationRequest::query()
            ->where('order_id', $order->id)
            ->orderBy('attempt_number')
            ->get();

        $this->assertSame(Order::STATUS_VERIFICADO, $order->fresh()->status);
        $this->assertNull($order->fresh()->cancelled_at);
        $this->assertCount(3, $attempts);

        // Verificar Intento 1 (fallido): sin imagen, sin OCR, mensaje exacto
        $a1 = $attempts[0];
        $this->assertSame(1, $a1->attempt_number);
        $this->assertSame(PaymentVerificationRequest::STATUS_RECHAZADA, $a1->status);
        $this->assertSame('El ID de orden no coincide.', $a1->result_message);
        $this->assertNull($a1->receipt_image_path);
        $this->assertNull($a1->ocr_raw_text);
        $this->assertNull($a1->ocr_extracted_data);
        $this->assertNull($a1->ocr_order_id);
        $this->assertNull($a1->submitted_code);
        $this->assertNull($a1->verification_payload);

        // Verificar Intento 2 (fallido): sin imagen, sin OCR, mensaje exacto
        $a2 = $attempts[1];
        $this->assertSame(2, $a2->attempt_number);
        $this->assertSame(PaymentVerificationRequest::STATUS_RECHAZADA, $a2->status);
        $this->assertSame('El monto del pago no coincide.', $a2->result_message);
        $this->assertNull($a2->receipt_image_path);
        $this->assertNull($a2->ocr_raw_text);
        $this->assertNull($a2->ocr_extracted_data);
        $this->assertNull($a2->ocr_order_id);
        $this->assertNull($a2->verification_payload);

        // Verificar Intento 3 (exitoso): conserva imagen, datos OCR, Order ID, monto, estado, método de pago y TX real
        $a3 = $attempts[2];
        $this->assertSame(3, $a3->attempt_number);
        $this->assertSame(PaymentVerificationRequest::STATUS_APROBADA, $a3->status);
        $this->assertSame('Pago verificado correctamente.', $a3->result_message);
        $this->assertNotNull($a3->receipt_image_path);
        $this->assertTrue(Storage::disk('local')->exists($a3->receipt_image_path));
        $this->assertNotEmpty($a3->ocr_raw_text);
        $this->assertSame('490000000000000222', $a3->ocr_order_id);
        $this->assertSame('10 USDT', data_get($a3->ocr_extracted_data, 'amount'));
        $this->assertSame('Pago exitoso', data_get($a3->ocr_extracted_data, 'status'));
        $this->assertSame('Cuenta de Fondos', data_get($a3->ocr_extracted_data, 'payment_method'));
        $this->assertSame('TX_HIST_VALID_001', $a3->binance_transaction_id);
        $this->assertNotNull($a3->verified_at);

        // No se permite superar 3 intentos aunque manipule petición HTTP
        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order), [
            'receipt_image' => $this->makeReceiptPng('490000000000000222', '10 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->assertSame(3, $order->verificationRequests()->count());

        // Vista administrativa: Historial de verificaciones muestra los 3 intentos y solo el exitoso tiene botones
        $adminHtml = $this->actingAs($this->admin)
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Historial de verificaciones')
            ->assertSee("PEDIDO: {$order->order_number}")
            ->assertSee('Intentos realizados: 3/3')
            ->assertSee('INTENTO 1')
            ->assertSee('El ID de orden no coincide.')
            ->assertSee('INTENTO 2')
            ->assertSee('El monto del pago no coincide.')
            ->assertSee('INTENTO 3')
            ->assertSee('Pago verificado correctamente.')
            ->assertSee('Ver comprobante')
            ->assertSee('Ver información OCR')
            ->getContent();

        $this->assertSame(1, substr_count($adminHtml, 'Ver comprobante'));
        $this->assertSame(1, substr_count($adminHtml, 'Ver información OCR'));

        // Seguridad de comprobantes:
        // - El administrador propietario puede descargar/ver la imagen del intento exitoso (200)
        $this->actingAs($this->admin)
            ->get(route('admin.orders.receipt', [$order, $a3]))
            ->assertOk();

        // - Un intento fallido no tiene comprobante accesible (404)
        $this->actingAs($this->admin)
            ->get(route('admin.orders.receipt', [$order, $a1]))
            ->assertNotFound();

        // - Otro administrador vendedor NO puede acceder al comprobante de este pedido (403)
        $this->actingAs($this->otherAdmin)
            ->get(route('admin.orders.receipt', [$order, $a3]))
            ->assertForbidden();

        // - Clientes (propietario u otro cliente) NO pueden acceder al endpoint administrativo de comprobantes (403)
        $this->actingAs($this->customer)
            ->get(route('admin.orders.receipt', [$order, $a3]))
            ->assertForbidden();
        $this->actingAs($this->otherCustomer)
            ->get(route('admin.orders.receipt', [$order, $a3]))
            ->assertForbidden();

        // - Modificar ID de pedido con otro pedido en la URL devuelve 404
        $otherOrder = Order::query()->create([
            'order_number' => 'ORD-OTHER-HIST-1',
            'user_id' => $this->customer->id,
            'seller_id' => $this->admin->id,
            'binance_connection_id' => $this->connection->id,
            'total_usdt' => '10.00000000',
            'currency' => 'USDT',
            'status' => Order::STATUS_PENDIENTE_VERIFICACION,
        ]);
        $this->actingAs($this->admin)
            ->get(route('admin.orders.receipt', [$otherOrder, $a3]))
            ->assertNotFound();

        // Si cambia el estado del pedido (VERIFICADO -> COMPLETADO), no se eliminan los registros históricos
        $this->actingAs($this->admin)
            ->post(route('admin.orders.complete', $order))
            ->assertRedirect();
        $this->assertSame(Order::STATUS_COMPLETADO, $order->fresh()->status);
        $this->assertSame(3, $order->verificationRequests()->count());
    }

    public function test_unreadable_partial_no_transfers_and_sync_failure_messages_are_distinct_and_clean(): void
    {
        $nowMs = now()->getTimestampMs();

        $order = Order::query()->create([
            'order_number' => 'ORD-CASES-HIST-1',
            'user_id' => $this->customer->id,
            'seller_id' => $this->admin->id,
            'binance_connection_id' => $this->connection->id,
            'total_usdt' => '10.00000000',
            'currency' => 'USDT',
            'status' => Order::STATUS_PENDIENTE_VERIFICACION,
            'verification_attempts' => 0,
            'max_verification_attempts' => 3,
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'unit_price_usdt' => '10.00000000',
            'quantity' => 1,
            'subtotal_usdt' => '10.00000000',
        ]);

        // Intento 1: Comprobante con texto legible pero sin Order ID -> "No se pudo identificar la información del comprobante."
        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order), [
            'receipt_image' => $this->makePartialTextWithoutOrderId(),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('attempts_used', 1);

        // Secuencia HTTP oficial: intento 2 recibe lista vacía (200), intento 3 falla sincronización (500)
        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => $nowMs], 200),
            'https://api.binance.com/sapi/v1/pay/transactions*' => Http::sequence()
                ->push([
                    'code' => '000000',
                    'message' => 'success',
                    'data' => [],
                ], 200)
                ->push([
                    'code' => -1001,
                    'msg' => 'Binance service error',
                ], 500),
        ]);

        // Intento 2: Sincronización exitosa SIN transferencias -> "No se encontraron transferencias al sincronizar con Binance."
        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order), [
            'receipt_image' => $this->makeReceiptPng('490000000000000555', '10 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('attempts_used', 2);

        // Intento 3: Sincronización fallida (error HTTP Binance) -> "No se pudo sincronizar con Binance."
        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order), [
            'receipt_image' => $this->makeReceiptPng('490000000000000555', '10 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('attempts_used', 3)
            ->assertJsonPath('attempts_exhausted', true);

        $this->assertEmpty(Storage::disk('local')->allFiles('ocr-temp'));
        $this->assertEmpty(Storage::disk('local')->allFiles("order-receipts/order-{$order->id}"));

        $this->assertSame(Order::STATUS_CANCELADO, $order->fresh()->status);
        $this->assertNotNull($order->fresh()->cancelled_at);

        $attempts = PaymentVerificationRequest::query()
            ->where('order_id', $order->id)
            ->orderBy('attempt_number')
            ->get();

        $this->assertCount(3, $attempts);
        $this->assertSame('No se pudo identificar la información del comprobante.', $attempts[0]->result_message);
        $this->assertSame('No se encontraron transferencias al sincronizar con Binance.', $attempts[1]->result_message);
        $this->assertSame('No se pudo sincronizar con Binance.', $attempts[2]->result_message);

        foreach ($attempts as $att) {
            $this->assertNull($att->receipt_image_path);
            $this->assertNull($att->ocr_raw_text);
            $this->assertNull($att->ocr_extracted_data);
            $this->assertNull($att->verification_payload);
        }

        // Vista admin no muestra botones de comprobante u OCR porque los 3 fallaron
        $this->actingAs($this->admin)
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('No se pudo identificar la información del comprobante.')
            ->assertSee('No se encontraron transferencias al sincronizar con Binance.')
            ->assertSee('No se pudo sincronizar con Binance.')
            ->assertDontSee('Ver comprobante')
            ->assertDontSee('Ver información OCR');
    }

    private function makePartialTextWithoutOrderId(): UploadedFile
    {
        $fontPath = 'C:\\Windows\\Fonts\\arial.ttf';
        if (! is_file($fontPath) || ! extension_loaded('gd')) {
            $this->markTestSkipped('Fuente Arial o extensión GD no disponible.');
        }

        $path = tempnam(sys_get_temp_dir(), 'partial_hist_') . '.png';
        $img = imagecreatetruecolor(760, 420);
        $bg = imagecolorallocate($img, 255, 255, 255);
        $fg = imagecolorallocate($img, 20, 20, 20);
        imagefill($img, 0, 0, $bg);
        imagettftext($img, 22, 0, 60, 120, $fg, $fontPath, 'Captura sin referencia');
        imagettftext($img, 18, 0, 60, 200, $fg, $fontPath, 'Cuenta personal');
        imagepng($img, $path);
        imagedestroy($img);

        return new UploadedFile($path, 'parcial.png', 'image/png', null, true);
    }

    private function makeReceiptPng(string $orderId, string $paidWith): UploadedFile
    {
        $fontPath = 'C:\\Windows\\Fonts\\arial.ttf';
        if (! is_file($fontPath) || ! extension_loaded('gd')) {
            $this->markTestSkipped('Fuente Arial o extensión GD no disponible.');
        }

        $path = tempnam(sys_get_temp_dir(), 'hist_rcpt_') . '.png';
        $img = imagecreatetruecolor(820, 760);
        $bg = imagecolorallocate($img, 18, 22, 28);
        $white = imagecolorallocate($img, 240, 242, 245);
        $muted = imagecolorallocate($img, 165, 173, 185);
        imagefill($img, 0, 0, $bg);

        imagettftext($img, 22, 0, 280, 110, $white, $fontPath, 'Pago exitoso');
        imagettftext($img, 28, 0, 310, 180, $white, $fontPath, $paidWith);
        imagettftext($img, 18, 0, 300, 240, $white, $fontPath, 'Vendedor Principal');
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
