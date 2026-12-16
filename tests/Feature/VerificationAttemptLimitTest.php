<?php

namespace Tests\Feature;

use App\Http\Controllers\Shop\ShopController;
use App\Http\Requests\Shop\SubmitPaymentCodeRequest;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VerificationAttemptLimitTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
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
            'name' => 'Admin Seller',
            'email' => 'admin-attempts@example.com',
            'password' => Hash::make('SecretPass123'),
            'role_id' => $superAdminRole->id,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->connection = BinanceConnection::query()->create([
            'user_id' => $this->admin->id,
            'name' => 'Binance Attempts Conn',
            'api_key' => 'ATTEMPTS_API_KEY_12345',
            'api_secret_encrypted' => 'ATTEMPTS_SECRET_12345',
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
            'name' => 'Comprador Límites',
            'email' => 'buyer-attempts@example.com',
            'password' => Hash::make('BuyerPass123'),
            'role_id' => $customerRole->id,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->product = Product::query()->create([
            'user_id' => $this->admin->id,
            'name' => 'Producto Test Límites',
            'slug' => 'producto-test-limites',
            'price_usdt' => '5.00000000',
            'currency' => 'USDT',
            'is_active' => true,
            'is_available' => true,
        ]);
    }

    public function test_three_attempt_limit_progression_reload_relogin_new_order_and_admin_visibility(): void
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
                        'transactionId' => 'TX_LIMIT_REAL_001',
                        'orderId' => '480000000000000999',
                        'transactionTime' => $nowMs,
                        'amount' => '5',
                        'currency' => 'USDT',
                        'orderStatus' => 'PAID',
                        'receiverInfo' => ['binanceId' => 1299657204],
                    ],
                ],
            ], 200),
        ]);

        // Agregar producto y abrir modal varias veces NO debe crear pedidos ni consumir intentos
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $this->product->id, 'quantity' => 1]);
        $co1 = $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $checkoutToken = (string) $co1->json('order.checkout_token');
        $this->assertSame(0, Order::query()->count());

        // Escenario 1: Primer intento fallido (OCR en blanco / sin ID legible -> igual consume 1 intento) => quedan 2
        $res1 = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $checkoutToken,
            'receipt_image' => $this->makeBlankReceipt(),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_UNIDENTIFIED)
            ->assertJsonPath('attempts_used', 1)
            ->assertJsonPath('max_attempts', 3)
            ->assertJsonPath('attempts_remaining', 2)
            ->assertJsonPath('attempts_exhausted', false)
            ->assertJsonPath('message', 'Verificación no exitosa. Te quedan 2 intentos.');

        $order1 = Order::query()->findOrFail($res1->json('order_id'));
        $this->assertSame(1, $order1->fresh()->verificationAttemptsUsed());
        $this->assertSame(2, $order1->fresh()->remainingVerificationAttempts());

        // Visitar la página detalle sin subir captura NO consume intentos
        $this->actingAs($this->customer)
            ->get(route('compras.orders.show', $order1))
            ->assertOk()
            ->assertSee('id="orderVerifyForm"', false);
        $this->assertSame(1, $order1->fresh()->verificationAttemptsUsed());

        // Escenario 2: Segundo intento fallido (código incorrecto contra Binance) => queda 1
        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order1), [
            'receipt_image' => $this->makeReceiptPng('480000000000000111', '5 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_MISMATCH)
            ->assertJsonPath('attempts_used', 2)
            ->assertJsonPath('attempts_remaining', 1)
            ->assertJsonPath('attempts_exhausted', false)
            ->assertJsonPath('message', 'Verificación no exitosa. Te queda 1 intento.');

        $this->assertSame(2, $order1->fresh()->verificationAttemptsUsed());
        $this->assertSame(1, $order1->fresh()->remainingVerificationAttempts());

        // Escenario 3: Tercer intento fallido => quedan 0, agota intentos y cancela automáticamente el pedido
        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order1), [
            'receipt_image' => $this->makeReceiptPng('480000000000000222', '5 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_MISMATCH)
            ->assertJsonPath('status', Order::STATUS_CANCELADO)
            ->assertJsonPath('is_cancelled', true)
            ->assertJsonPath('attempts_used', 3)
            ->assertJsonPath('attempts_remaining', 0)
            ->assertJsonPath('attempts_exhausted', true)
            ->assertJsonPath('message', 'Has agotado los 3 intentos de verificación disponibles para este pedido. Ya no puedes enviar más comprobantes.');

        $freshCancelled = $order1->fresh();
        $this->assertSame(Order::STATUS_CANCELADO, $freshCancelled->status);
        $this->assertNotNull($freshCancelled->cancelled_at);
        $this->assertSame(3, $freshCancelled->verificationAttemptsUsed());
        $this->assertSame(0, $freshCancelled->remainingVerificationAttempts());
        $this->assertTrue($freshCancelled->hasExhaustedVerificationAttempts());
        $this->assertFalse($freshCancelled->canSubmitVerification());
        $this->assertSame(3, $order1->verificationRequests()->count());

        // Escenario 4: Cuarto intento (tanto por ruta del pedido como manipulando checkout_token) => rechazado 422 sin incrementar contador ni llamar Binance
        $sentBeforeFourth = count(Http::recorded());

        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order1), [
            'receipt_image' => $this->makeReceiptPng('480000000000000999', '5 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('verified', false)
            ->assertJsonPath('attempts_used', 3)
            ->assertJsonPath('attempts_remaining', 0)
            ->assertJsonPath('attempts_exhausted', true)
            ->assertJsonPath('message', 'Has agotado los 3 intentos de verificación disponibles para este pedido. Ya no puedes enviar más comprobantes.');

        $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $checkoutToken,
            'receipt_image' => $this->makeReceiptPng('480000000000000999', '5 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('attempts_exhausted', true)
            ->assertJsonPath('attempts_used', 3);

        $this->assertCount($sentBeforeFourth, Http::recorded());
        $this->assertSame(3, $order1->fresh()->verificationAttemptsUsed());
        $this->assertSame(3, $order1->verificationRequests()->count());

        // Escenario 5: Recargar la página conserva el contador, estado CANCELADO y bloquea el formulario en UI
        $this->actingAs($this->customer)
            ->get(route('compras.orders.show', $order1))
            ->assertOk()
            ->assertSee('Pedido cancelado')
            ->assertSee('Has agotado los 3 intentos disponibles para verificar tu pago. Por este motivo, tu pedido ha sido cancelado automáticamente.')
            ->assertSee('Si consideras que hubo un error o deseas realizar un reclamo, comunícate con un administrador.')
            ->assertDontSee('id="orderVerifyForm"', false);

        // La vista de tienda incluye el modal de notificación de cancelación sin datos de contacto ficticios
        $this->actingAs($this->customer)
            ->get(route('compras.index'))
            ->assertOk()
            ->assertSee('id="orderCancelledNotificationModal"', false)
            ->assertSee('Pedido cancelado')
            ->assertSee('Has agotado los 3 intentos disponibles para verificar tu pago. Por este motivo, tu pedido ha sido cancelado automáticamente.')
            ->assertSee('Si consideras que hubo un error o deseas realizar un reclamo, comunícate con un administrador.')
            ->assertDontSee('whatsapp', false);

        // Escenario 6: Cerrar sesión y volver a entrar conserva el contador, estado CANCELADO y el bloqueo en servidor
        $this->actingAs($this->customer)->post(route('logout'))->assertRedirect();
        $this->assertGuest();

        $this->actingAs($this->customer)
            ->get(route('compras.orders.show', $order1))
            ->assertOk()
            ->assertSee('Pedido cancelado')
            ->assertSee('Has agotado los 3 intentos disponibles para verificar tu pago. Por este motivo, tu pedido ha sido cancelado automáticamente.')
            ->assertDontSee('id="orderVerifyForm"', false);

        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order1), [
            'receipt_image' => $this->makeReceiptPng('480000000000000999', '5 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('is_cancelled', true)
            ->assertJsonPath('attempts_exhausted', true);

        // El administrador no puede reintentar verificación sobre un pedido cancelado, pero conserva todo su historial y fecha cancelación
        $this->actingAs($this->admin)->post(route('admin.orders.retry', $order1))
            ->assertRedirect(route('admin.orders.show', $order1));
        $this->assertSame(Order::STATUS_CANCELADO, $order1->fresh()->status);
        $this->assertSame(3, $order1->verificationRequests()->count());

        // Escenario 7: Un pedido nuevo comienza con sus propios 3 intentos
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $this->product->id, 'quantity' => 1]);
        $co2 = $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $resNew = $this->actingAs($this->customer)->post(route('compras.checkout.verify'), [
            'checkout_token' => $co2->json('order.checkout_token'),
            'receipt_image' => $this->makeReceiptPng('480000000000000555', '5 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('attempts_used', 1)
            ->assertJsonPath('attempts_remaining', 2)
            ->assertJsonPath('message', 'Verificación no exitosa. Te quedan 2 intentos.');

        $order2 = Order::query()->findOrFail($resNew->json('order_id'));
        $this->assertNotSame($order1->id, $order2->id);
        $this->assertSame(1, $order2->fresh()->verificationAttemptsUsed());
        $this->assertSame(2, $order2->fresh()->remainingVerificationAttempts());

        // Escenario 8: Verificación exitosa en intento #2 confirma el pedido #2, conserva intentos (2) y rechaza verificaciones extras
        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order2), [
            'receipt_image' => $this->makeReceiptPng('480000000000000999', '5 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('status', Order::STATUS_VERIFICADO)
            ->assertJsonPath('attempts_used', 2)
            ->assertJsonPath('attempts_remaining', 1)
            ->assertJsonPath('message', 'Pago verificado correctamente');

        $this->assertSame(Order::STATUS_VERIFICADO, $order2->fresh()->status);
        $this->assertSame(2, $order2->fresh()->verificationAttemptsUsed());

        // Intentar re-verificar pedido ya pagado -> rechazado 422 sin consumir intento adicional ni alterar confirmación
        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order2), [
            'receipt_image' => $this->makeReceiptPng('480000000000000999', '5 USDT'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('verified', true);

        $this->assertSame(Order::STATUS_VERIFICADO, $order2->fresh()->status);
        $this->assertSame(2, $order2->fresh()->verificationAttemptsUsed());

        // Administración: el administrador consulta intentos utilizados, restantes, estado y pedido
        $this->actingAs($this->admin)->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee($order1->order_number)
            ->assertSee('3 / 3')
            ->assertSee('Restantes: 0')
            ->assertSee('Agotado');

        $this->actingAs($this->admin)->get(route('admin.orders.show', $order1))
            ->assertOk()
            ->assertSee('Fecha cancelación')
            ->assertSee($freshCancelled->cancelled_at->format('Y-m-d H:i:s'))
            ->assertSee('Intentos utilizados')
            ->assertSee('3 / 3')
            ->assertSee('Intentos restantes')
            ->assertSee('Agotados');
    }

    public function test_concurrent_or_raced_verification_requests_never_exceed_three_attempts(): void
    {
        $nowMs = now()->getTimestampMs();

        Http::fake([
            'https://api.binance.com/api/v3/time' => Http::response(['serverTime' => $nowMs], 200),
            'https://api.binance.com/sapi/v1/pay/transactions*' => Http::response([
                'code' => '000000',
                'message' => 'success',
                'data' => [],
            ], 200),
        ]);

        // Crear pedido con 2 intentos ya consumidos (queda 1 solo cupo disponible)
        $order = Order::query()->create([
            'order_number' => 'ORD-CONC-' . now()->format('His'),
            'user_id' => $this->customer->id,
            'seller_id' => $this->admin->id,
            'binance_connection_id' => $this->connection->id,
            'total_usdt' => '5.00000000',
            'currency' => 'USDT',
            'status' => Order::STATUS_PENDIENTE_VERIFICACION,
            'verification_attempts' => 2,
            'max_verification_attempts' => 3,
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'unit_price_usdt' => '5.00000000',
            'quantity' => 1,
            'subtotal_usdt' => '5.00000000',
        ]);

        // Simular bloqueo de Cache activo (solicitud simultánea rechazada 409 sin contar intento)
        $activeLock = Cache::lock("order_verify_{$order->id}", 45);
        $this->assertTrue($activeLock->get());
        try {
            $this->actingAs($this->customer)->post(route('compras.orders.verify', $order), [
                'receipt_image' => $this->makeBlankReceipt(),
            ], ['Accept' => 'application/json'])
                ->assertStatus(409)
                ->assertJsonPath('busy', true);
            $this->assertSame(2, $order->fresh()->verificationAttemptsUsed());
        } finally {
            $activeLock->release();
        }

        // Simular dos invocaciones internas consecutivas/concurrentes saltándose Cache::lock:
        // solo la primera reserva el intento #3; la segunda es bloqueada por el row lock en BD sin superar 3.
        $controller = app(ShopController::class);
        $reflection = new \ReflectionMethod($controller, 'processReceiptVerificationForOrder');
        $reflection->setAccessible(true);

        $buildReq = function () use ($order): SubmitPaymentCodeRequest {
            $file = $this->makeBlankReceipt();
            $req = SubmitPaymentCodeRequest::create(
                route('compras.orders.verify', $order),
                'POST',
                [],
                [],
                ['receipt_image' => $file],
                ['HTTP_ACCEPT' => 'application/json']
            );
            $req->setUserResolver(fn () => $this->customer);
            return $req;
        };

        $respA = $reflection->invoke($controller, $buildReq(), $order);
        $respB = $reflection->invoke($controller, $buildReq(), $order);

        $this->assertSame(200, $respA->getStatusCode());
        $this->assertSame(422, $respB->getStatusCode());
        $this->assertSame(Order::STATUS_CANCELADO, $order->fresh()->status);
        $this->assertNotNull($order->fresh()->cancelled_at);
        $this->assertSame(3, $order->fresh()->verificationAttemptsUsed());
        $this->assertSame(0, $order->fresh()->remainingVerificationAttempts());
        $this->assertSame(1, $order->verificationRequests()->count());
        $this->assertSame(
            'Has agotado los 3 intentos de verificación disponibles para este pedido. Ya no puedes enviar más comprobantes.',
            json_decode((string) $respB->getContent(), true)['message'] ?? null
        );
    }

    private function makeBlankReceipt(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'blank_lim_') . '.png';
        $img = imagecreatetruecolor(400, 300);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagepng($img, $path);
        imagedestroy($img);

        return new UploadedFile($path, 'ilegible.png', 'image/png', null, true);
    }

    private function makeReceiptPng(string $orderId, string $paidWith): UploadedFile
    {
        $fontPath = 'C:\\Windows\\Fonts\\arial.ttf';
        if (! is_file($fontPath) || ! extension_loaded('gd')) {
            $this->markTestSkipped('Fuente Arial o extensión GD no disponible.');
        }

        $path = tempnam(sys_get_temp_dir(), 'lim_rcpt_') . '.png';
        $img = imagecreatetruecolor(820, 760);
        $bg = imagecolorallocate($img, 18, 22, 28);
        $white = imagecolorallocate($img, 240, 242, 245);
        $muted = imagecolorallocate($img, 165, 173, 185);
        imagefill($img, 0, 0, $bg);

        imagettftext($img, 22, 0, 280, 110, $white, $fontPath, 'Pago exitoso');
        imagettftext($img, 28, 0, 310, 180, $white, $fontPath, $paidWith);
        imagettftext($img, 18, 0, 300, 240, $white, $fontPath, 'Admin Seller');
        imagettftext($img, 18, 0, 70, 340, $muted, $fontPath, 'UID');
        imagettftext($img, 18, 0, 400, 340, $white, $fontPath, '1299657204');
        imagettftext($img, 18, 0, 70, 420, $muted, $fontPath, 'ID de orden');
        imagettftext($img, 18, 0, 400, 420, $white, $fontPath, $orderId);
        imagettftext($img, 18, 0, 70, 500, $muted, $fontPath, 'Pagado con');
        imagettftext($img, 18, 0, 400, 500, $white, $fontPath, $paidWith);

        imagepng($img, $path);
        imagedestroy($img);

        return new UploadedFile($path, 'receipt.png', 'image/png', null, true);
    }
}
