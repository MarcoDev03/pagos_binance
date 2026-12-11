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

        // Comprador agrega producto de Admin 2 y hace checkout (cliente nunca elige conexión ni vendedor)
        $this->actingAs($this->customer)->post(route('compras.cart.add'), [
            'product_id' => $this->productAdmin2->id,
            'quantity' => 1,
        ])->assertRedirect(route('compras.index'));

        $this->actingAs($this->customer)->postJson(route('compras.checkout'))
            ->assertOk()
            ->assertJsonPath('payment_config.binance_pay_id', '1301664858');

        $order = Order::query()->latest('id')->firstOrFail();
        $this->assertSame($this->admin2->id, $order->seller_id);
        $this->assertSame($this->conn2->id, $order->binance_connection_id);

        // Cliente sube captura formato "Id. de orden" sin escribir código manual; OCR lee 470507506486591488 (sin confundir UID 1301664858)
        $receiptFile = $this->renderBinanceReceiptPng([
            'status' => 'Pago completado',
            'alias' => 'RONALD177',
            'order_label' => 'Id. de orden',
            'order_id' => '470507506486591488',
            'method' => 'Cuenta de spot',
            'paid_with' => '2 USDT',
            'uid' => '1301664858',
        ]);

        $verifyResp = $this->actingAs($this->customer)->post(route('compras.orders.verify', $order), [
            'receipt_image' => $receiptFile,
        ], ['Accept' => 'application/json']);

        $verifyResp->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_VERIFIED)
            ->assertJsonPath('status', Order::STATUS_VERIFICADO)
            ->assertJsonPath('message', 'Pago verificado correctamente');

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
        $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $orderMismatch = Order::query()->latest('id')->firstOrFail();

        $this->actingAs($this->customer)->post(route('compras.orders.verify', $orderMismatch), [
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
            ->assertJsonPath('message', 'El código no coincide');

        $this->assertSame(Order::STATUS_PENDIENTE_VERIFICACION, $orderMismatch->fresh()->status);

        // Ahora el cliente sube el comprobante real con Order ID 469211826325422080 en el Pedido 1 -> VERIFICADO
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

        // Pedido 2 intenta reutilizar la misma captura / Order ID 469211826325422080 -> rechazado por bloqueo atómico anti-duplicados
        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $this->productAdmin1->id, 'quantity' => 1]);
        $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $orderDuplicate = Order::query()->latest('id')->firstOrFail();

        $this->actingAs($this->customer)->post(route('compras.orders.verify', $orderDuplicate), [
            'receipt_image' => $this->renderBinanceReceiptPng([
                'order_label' => 'ID de orden',
                'order_id' => '469211826325422080',
                'paid_with' => '2 USDT',
                'uid' => '1299657204',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('message', 'El código no coincide');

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
        $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $order = Order::query()->latest('id')->firstOrFail();

        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order), [
            'receipt_image' => $this->renderBinanceReceiptPng([
                'order_label' => 'ID de orden',
                'order_id' => '469211826325422888',
                'paid_with' => '2 USDT',
            ]),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_NO_PAYMENTS)
            ->assertJsonPath('message', 'No se recibió ningún pago');

        $this->assertSame(
            'GET /sapi/v1/pay/transactions + GET /sapi/v1/capital/deposit/hisrec',
            $order->fresh()->latestVerificationRequest->binance_source
        );
    }

    public function test_6_illegible_or_invalid_receipt_stops_without_binance_query(): void
    {
        Http::fake(); // Si llamara a Binance fallaría o podríamos verificar que no hizo requests

        $this->actingAs($this->customer)->post(route('compras.cart.add'), ['product_id' => $this->productAdmin1->id, 'quantity' => 1]);
        $this->actingAs($this->customer)->postJson(route('compras.checkout'))->assertOk();
        $order = Order::query()->latest('id')->firstOrFail();

        // Imagen en blanco / ilegible sin Order ID
        $blankPath = tempnam(sys_get_temp_dir(), 'blank_') . '.png';
        $blankImg = imagecreatetruecolor(400, 300);
        imagefill($blankImg, 0, 0, imagecolorallocate($blankImg, 255, 255, 255));
        imagepng($blankImg, $blankPath);
        imagedestroy($blankImg);

        $blankFile = new UploadedFile($blankPath, 'ilegible.png', 'image/png', null, true);

        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order), [
            'receipt_image' => $blankFile,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('outcome', PaymentVerificationRequest::OUTCOME_UNIDENTIFIED)
            ->assertJsonPath('message', 'No se pudo identificar el código. Sube otra captura');

        Http::assertNothingSent();
        $this->assertSame(Order::STATUS_PENDIENTE_VERIFICACION, $order->fresh()->status);

        // Archivo falso con extensión .jpg pero bytes no válidos -> rechazado 422 sin ejecutar OCR
        $fakePdf = UploadedFile::fake()->create('comprobante.jpg', 20, 'application/pdf');
        $this->actingAs($this->customer)->post(route('compras.orders.verify', $order), [
            'receipt_image' => $fakePdf,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('receipt_image');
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
