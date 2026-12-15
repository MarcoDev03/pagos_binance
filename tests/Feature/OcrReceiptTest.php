<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Ocr\BinanceReceiptOcrService;
use App\Services\Ocr\BinanceReceiptParser;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OcrReceiptTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $adminRole = Role::query()->where('name', 'super_admin')->firstOrFail();
        $customerRole = Role::query()->where('name', 'customer')->firstOrFail();

        $this->admin = User::query()->create([
            'name' => 'Admin OCR Test',
            'email' => 'admin-ocr@example.com',
            'password' => Hash::make('AdminPass123'),
            'role_id' => $adminRole->id,
            'is_active' => true,
        ]);

        $this->customer = User::query()->create([
            'name' => 'Cliente OCR Test',
            'email' => 'cliente-ocr@example.com',
            'password' => Hash::make('ClientPass123'),
            'role_id' => $customerRole->id,
            'is_active' => true,
        ]);
    }

    public function test_ocr_view_permissions_and_ui_elements(): void
    {
        $this->actingAs($this->customer)
            ->get(route('admin.ocr-test.index'))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('admin.ocr-test.index'))
            ->assertOk()
            ->assertSee('admin-sidebar', false)
            ->assertSee('<span>Pruebas</span>', false)
            ->assertSee('Prueba de reconocimiento OCR')
            ->assertSee('ID esperado')
            ->assertSee('Segundo ID de prueba')
            ->assertSee('Verificar imagen')
            ->assertSee('Información de la transacción extraída')
            ->assertSee('Texto original reconocido por OCR');
    }

    public function test_analyze_validates_missing_image_and_invalid_mimes(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.ocr-test.analyze'), [
                'expected_id_1' => '439281749281749281599',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('receipt_image');

        $badFile = UploadedFile::fake()->create('documento.pdf', 50, 'application/pdf');
        $this->actingAs($this->admin)
            ->postJson(route('admin.ocr-test.analyze'), [
                'receipt_image' => $badFile,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('receipt_image');
    }

    public function test_parser_extracts_binance_fields_filters_noise_and_compares_strictly_as_strings(): void
    {
        $parser = new BinanceReceiptParser();

        $sampleRawText = <<<TEXT
17:45 5G 85%
Pago exitoso
2 USDT
User-bcfd183f
UID 1299657204
ID de orden 439281749281749281599
Método de pago Cuenta de Fondos
Pagado con 2 USDT
Invita a tus amigos y gana hasta 100 USDT de descuento
Listo
Enviar otro
TEXT;

        $fields = $parser->parse($sampleRawText);

        $this->assertSame('Pago exitoso', $fields['status']);
        $this->assertSame('2 USDT', $fields['amount']);
        $this->assertSame('User-bcfd183f', $fields['alias']);
        $this->assertSame('1299657204', $fields['uid']);
        $this->assertSame('439281749281749281599', $fields['order_id']);
        $this->assertSame('Cuenta de Fondos', $fields['payment_method']);
        $this->assertSame('2 USDT', $fields['paid_with']);

        // Comparación estricta sin truncar ni permitir coincidencias parciales
        $match = $parser->compareOrderId('439281749281749281599', $fields['order_id']);
        $this->assertTrue($match['matches']);
        $this->assertSame('Coincide', $match['label']);

        $mismatch = $parser->compareOrderId('439281749281749281500', $fields['order_id']);
        $this->assertFalse($mismatch['matches']);
        $this->assertSame('No coincide', $mismatch['label']);

        $partial = $parser->compareOrderId('4392817492817', $fields['order_id']);
        $this->assertFalse($partial['matches']);
        $this->assertSame('No coincide', $partial['label']);

        // No asignar números aleatorios al Order ID ni confundir UID
        $missingFields = $parser->parse("14:30\n88%\nUID 987654321\nID de orden\nMétodo de pago Spot");
        $this->assertSame('987654321', $missingFields['uid']);
        $this->assertSame('No identificado', $missingFields['order_id']);
        $this->assertSame('No identificado', $missingFields['alias']);

        $notIdentifiedComp = $parser->compareOrderId('439281749281749281599', $missingFields['order_id']);
        $this->assertSame('No identificado', $notIdentifiedComp['label']);
    }

    public function test_parser_correctly_maps_real_pago_completado_and_id_de_orden_period_format(): void
    {
        $parser = new BinanceReceiptParser();

        $realOcrText = <<<TEXT
Pago completado

RONALD177

A                                             tutvgnial@gmail.com
Añadir alias

Id. de orden                         469212588580306944
Método de pago                       Cuenta de spot
Pagado con                           119 USDT

Volver a enviar                       Volver al panel
TEXT;

        $fields = $parser->parse($realOcrText);

        $this->assertSame('Pago completado', $fields['status']);
        $this->assertSame('119 USDT', $fields['amount']);
        $this->assertSame('RONALD177', $fields['alias']);
        $this->assertSame('No identificado', $fields['uid']);
        $this->assertSame('469212588580306944', $fields['order_id']);
        $this->assertSame('Cuenta de spot', $fields['payment_method']);
        $this->assertSame('119 USDT', $fields['paid_with']);

        // Comparación posterior exacta tras finalizar la extracción
        $compMatch = $parser->compareOrderId('469212588580306944', $fields['order_id']);
        $this->assertTrue($compMatch['matches']);
        $this->assertSame('Coincide', $compMatch['label']);

        $compMismatch = $parser->compareOrderId('469212588580306945', $fields['order_id']);
        $this->assertFalse($compMismatch['matches']);
        $this->assertSame('No coincide', $compMismatch['label']);
    }

    public function test_real_tesseract_ocr_extracts_dark_binance_receipt_and_compares_ids_end_to_end(): void
    {
        /** @var BinanceReceiptOcrService $ocrService */
        $ocrService = app(BinanceReceiptOcrService::class);
        $diag = $ocrService->diagnostics();

        if (! $diag['available']) {
            $this->markTestSkipped('Tesseract OCR no está disponible en este entorno: ' . $diag['message']);
        }

        $this->assertContains('spa', $diag['languages']);
        $this->assertContains('eng', $diag['languages']);

        $fontPath = 'C:\\Windows\\Fonts\\arial.ttf';
        if (! is_file($fontPath) || ! extension_loaded('gd')) {
            $this->markTestSkipped('Fuente Arial o extensión GD no disponible para generar captura de prueba.');
        }

        $imgPath = tempnam(sys_get_temp_dir(), 'bn_ocr_') . '.png';
        $img = imagecreatetruecolor(780, 1080);
        $bgDark = imagecolorallocate($img, 11, 14, 17);
        $cardBg = imagecolorallocate($img, 24, 29, 36);
        $white = imagecolorallocate($img, 240, 242, 245);
        $yellow = imagecolorallocate($img, 252, 213, 53);
        $green = imagecolorallocate($img, 14, 203, 129);
        $muted = imagecolorallocate($img, 160, 168, 180);

        imagefill($img, 0, 0, $bgDark);
        imagefilledrectangle($img, 30, 80, 750, 920, $cardBg);

        // Barra superior teléfono (debe ignorarse en la extracción estructurada)
        imagettftext($img, 16, 0, 40, 42, $muted, $fontPath, '17:45  5G  85%');

        // Cabecera de comprobante
        imagettftext($img, 22, 0, 290, 150, $green, $fontPath, 'Pago exitoso');
        imagettftext($img, 36, 0, 295, 225, $white, $fontPath, '2 USDT');
        imagettftext($img, 20, 0, 285, 285, $yellow, $fontPath, 'User-bcfd183f');
        imagettftext($img, 18, 0, 280, 325, $muted, $fontPath, 'UID: 1299657204');

        // Bloque clave-valor de detalles
        imagettftext($img, 18, 0, 65, 430, $muted, $fontPath, 'ID de orden');
        imagettftext($img, 18, 0, 320, 430, $white, $fontPath, '439281749281749281599');

        imagettftext($img, 18, 0, 65, 510, $muted, $fontPath, 'Método de pago');
        imagettftext($img, 18, 0, 320, 510, $white, $fontPath, 'Cuenta de Fondos');

        imagettftext($img, 18, 0, 65, 590, $muted, $fontPath, 'Pagado con');
        imagettftext($img, 18, 0, 320, 590, $white, $fontPath, '2 USDT');

        // Promoción y botones móviles (deben ignorarse como ruido en campos estructurados)
        imagettftext($img, 15, 0, 80, 720, $muted, $fontPath, 'Promoción cashback 50% descuento por tiempo limitado');
        imagettftext($img, 18, 0, 140, 860, $white, $fontPath, 'Enviar otro');
        imagettftext($img, 18, 0, 520, 860, $yellow, $fontPath, 'Listo');

        imagepng($img, $imgPath);
        imagedestroy($img);

        try {
            $uploaded = new UploadedFile($imgPath, 'comprobante-binance-test.png', 'image/png', null, true);

            $response = $this->actingAs($this->admin)->post(route('admin.ocr-test.analyze'), [
                'expected_id_1' => '439281749281749281599',
                'expected_id_2' => '439281749281749281500',
                'receipt_image' => $uploaded,
            ], ['Accept' => 'application/json']);

            $response->assertOk()
                ->assertJsonPath('ok', true)
                ->assertJsonPath('fields.status', 'Pago exitoso')
                ->assertJsonPath('fields.amount', '2 USDT')
                ->assertJsonPath('fields.alias', 'User-bcfd183f')
                ->assertJsonPath('fields.uid', '1299657204')
                ->assertJsonPath('fields.order_id', '439281749281749281599')
                ->assertJsonPath('fields.payment_method', 'Cuenta de Fondos')
                ->assertJsonPath('fields.paid_with', '2 USDT')
                ->assertJsonPath('comparisons.expected_id_1.label', 'Coincide')
                ->assertJsonPath('comparisons.expected_id_1.matches', true)
                ->assertJsonPath('comparisons.expected_id_2.label', 'No coincide')
                ->assertJsonPath('comparisons.expected_id_2.matches', false);

            $this->assertStringContainsString('Pago exitoso', (string) $response->json('raw_text'));
            $this->assertStringContainsString('439281749281749281599', (string) $response->json('raw_text'));
        } finally {
            @unlink($imgPath);
        }
    }

    public function test_ocr_processes_multiple_different_receipts_dynamically_without_reusing_previous_data(): void
    {
        /** @var BinanceReceiptOcrService $ocrService */
        $ocrService = app(BinanceReceiptOcrService::class);
        $diag = $ocrService->diagnostics();

        if (! $diag['available']) {
            $this->markTestSkipped('Tesseract OCR no está disponible en este entorno: ' . $diag['message']);
        }

        $fontPath = 'C:\\Windows\\Fonts\\arial.ttf';
        if (! is_file($fontPath) || ! extension_loaded('gd')) {
            $this->markTestSkipped('Fuente Arial o extensión GD no disponible.');
        }

        // Captura 1: Comprobante en modo claro, alias personalizado MarcoDev03, 15.50 USDC, Billetera Spot
        $img1Path = tempnam(sys_get_temp_dir(), 'bn_ocr_1_') . '.png';
        $img1 = imagecreatetruecolor(820, 1020);
        $lightBg = imagecolorallocate($img1, 248, 250, 252);
        $darkText = imagecolorallocate($img1, 20, 25, 32);
        $subText = imagecolorallocate($img1, 90, 100, 115);
        $green = imagecolorallocate($img1, 10, 150, 95);
        imagefill($img1, 0, 0, $lightBg);
        imagettftext($img1, 15, 0, 40, 40, $subText, $fontPath, '09:12  LTE  92%');
        imagettftext($img1, 22, 0, 260, 130, $green, $fontPath, 'Transferencia exitosa');
        imagettftext($img1, 32, 0, 290, 200, $darkText, $fontPath, '15.50 USDC');
        imagettftext($img1, 20, 0, 305, 255, $darkText, $fontPath, 'MarcoDev03');
        imagettftext($img1, 17, 0, 285, 295, $subText, $fontPath, 'UID: 554433221');
        imagettftext($img1, 18, 0, 60, 400, $subText, $fontPath, 'ID de orden');
        imagettftext($img1, 18, 0, 340, 400, $darkText, $fontPath, '99887766554433221100');
        imagettftext($img1, 18, 0, 60, 470, $subText, $fontPath, 'Método de pago');
        imagettftext($img1, 18, 0, 340, 470, $darkText, $fontPath, 'Billetera Spot');
        imagettftext($img1, 18, 0, 60, 540, $subText, $fontPath, 'Pagado con');
        imagettftext($img1, 18, 0, 340, 540, $darkText, $fontPath, '15.50 USDC');
        imagettftext($img1, 18, 0, 340, 720, $darkText, $fontPath, 'Listo');
        imagepng($img1, $img1Path);
        imagedestroy($img1);

        // Captura 2: Comprobante parcial sin UID ni método de pago, otro importe (120 TRX) y otro Order ID
        $img2Path = tempnam(sys_get_temp_dir(), 'bn_ocr_2_') . '.png';
        $img2 = imagecreatetruecolor(820, 900);
        $bg2 = imagecolorallocate($img2, 18, 22, 28);
        $white2 = imagecolorallocate($img2, 240, 242, 245);
        $muted2 = imagecolorallocate($img2, 165, 173, 185);
        imagefill($img2, 0, 0, $bg2);
        imagettftext($img2, 22, 0, 300, 140, $white2, $fontPath, 'Completado');
        imagettftext($img2, 32, 0, 305, 210, $white2, $fontPath, '120 TRX');
        imagettftext($img2, 18, 0, 300, 270, $white2, $fontPath, 'TiendaNorte');
        imagettftext($img2, 18, 0, 60, 390, $muted2, $fontPath, 'Order ID');
        imagettftext($img2, 18, 0, 340, 390, $white2, $fontPath, '77112233445566778899');
        imagettftext($img2, 18, 0, 60, 460, $muted2, $fontPath, 'Pagado con');
        imagettftext($img2, 18, 0, 340, 460, $white2, $fontPath, '120 TRX');
        imagepng($img2, $img2Path);
        imagedestroy($img2);

        try {
            $res1 = $this->actingAs($this->admin)->post(route('admin.ocr-test.analyze'), [
                'expected_id_1' => '99887766554433221100',
                'expected_id_2' => '77112233445566778899',
                'receipt_image' => new UploadedFile($img1Path, 'captura-1.png', 'image/png', null, true),
            ], ['Accept' => 'application/json']);

            $res1->assertOk()
                ->assertJsonPath('fields.status', 'Transferencia exitosa')
                ->assertJsonPath('fields.amount', '15.50 USDC')
                ->assertJsonPath('fields.alias', 'MarcoDev03')
                ->assertJsonPath('fields.uid', '554433221')
                ->assertJsonPath('fields.order_id', '99887766554433221100')
                ->assertJsonPath('fields.payment_method', 'Billetera Spot')
                ->assertJsonPath('fields.paid_with', '15.50 USDC')
                ->assertJsonPath('comparisons.expected_id_1.label', 'Coincide')
                ->assertJsonPath('comparisons.expected_id_2.label', 'No coincide');

            // Analizar segunda captura: los campos deben cambiar dinámicamente y los ausentes mostrar "No identificado"
            $res2 = $this->actingAs($this->admin)->post(route('admin.ocr-test.analyze'), [
                'expected_id_1' => '99887766554433221100',
                'expected_id_2' => '77112233445566778899',
                'receipt_image' => new UploadedFile($img2Path, 'captura-2.png', 'image/png', null, true),
            ], ['Accept' => 'application/json']);

            $res2->assertOk()
                ->assertJsonPath('fields.status', 'Completado')
                ->assertJsonPath('fields.amount', '120 TRX')
                ->assertJsonPath('fields.alias', 'TiendaNorte')
                ->assertJsonPath('fields.uid', 'No identificado')
                ->assertJsonPath('fields.order_id', '77112233445566778899')
                ->assertJsonPath('fields.payment_method', 'No identificado')
                ->assertJsonPath('fields.paid_with', '120 TRX')
                ->assertJsonPath('comparisons.expected_id_1.label', 'No coincide')
                ->assertJsonPath('comparisons.expected_id_2.label', 'Coincide');

            // Captura 3 (real Tesseract OCR): formato exacto Pago completado / RONALD177 / Id. de orden / Cuenta de spot / 119 USDT
            $img3Path = tempnam(sys_get_temp_dir(), 'bn_ocr_3_') . '.png';
            $img3 = imagecreatetruecolor(820, 1020);
            $bg3 = imagecolorallocate($img3, 18, 22, 28);
            $white3 = imagecolorallocate($img3, 240, 242, 245);
            $muted3 = imagecolorallocate($img3, 165, 173, 185);
            imagefill($img3, 0, 0, $bg3);
            imagettftext($img3, 22, 0, 280, 120, $white3, $fontPath, 'Pago completado');
            imagettftext($img3, 20, 0, 320, 190, $white3, $fontPath, 'RONALD177');
            imagettftext($img3, 16, 0, 70, 260, $muted3, $fontPath, 'A');
            imagettftext($img3, 16, 0, 440, 260, $white3, $fontPath, 'tutvgnial@gmail.com');
            imagettftext($img3, 15, 0, 330, 315, $muted3, $fontPath, 'Añadir alias');
            imagettftext($img3, 18, 0, 70, 430, $muted3, $fontPath, 'Id. de orden');
            imagettftext($img3, 18, 0, 400, 430, $white3, $fontPath, '469212588580306944');
            imagettftext($img3, 18, 0, 70, 505, $muted3, $fontPath, 'Método de pago');
            imagettftext($img3, 18, 0, 400, 505, $white3, $fontPath, 'Cuenta de spot');
            imagettftext($img3, 18, 0, 70, 580, $muted3, $fontPath, 'Pagado con');
            imagettftext($img3, 18, 0, 400, 580, $white3, $fontPath, '119 USDT');
            imagettftext($img3, 17, 0, 120, 820, $white3, $fontPath, 'Volver a enviar');
            imagettftext($img3, 17, 0, 480, 820, $white3, $fontPath, 'Volver al panel');
            imagepng($img3, $img3Path);
            imagedestroy($img3);

            try {
                $res3 = $this->actingAs($this->admin)->post(route('admin.ocr-test.analyze'), [
                    'expected_id_1' => '469212588580306944',
                    'expected_id_2' => '469212588580306949',
                    'receipt_image' => new UploadedFile($img3Path, 'captura-3.png', 'image/png', null, true),
                ], ['Accept' => 'application/json']);

                $res3->assertOk()
                    ->assertJsonPath('fields.status', 'Pago completado')
                    ->assertJsonPath('fields.amount', '119 USDT')
                    ->assertJsonPath('fields.alias', 'RONALD177')
                    ->assertJsonPath('fields.uid', 'No identificado')
                    ->assertJsonPath('fields.order_id', '469212588580306944')
                    ->assertJsonPath('fields.payment_method', 'Cuenta de spot')
                    ->assertJsonPath('fields.paid_with', '119 USDT')
                    ->assertJsonPath('comparisons.expected_id_1.label', 'Coincide')
                    ->assertJsonPath('comparisons.expected_id_2.label', 'No coincide');
            } finally {
                @unlink($img3Path);
            }
        } finally {
            @unlink($img1Path);
            @unlink($img2Path);
        }
    }

    public function test_ocr_service_prefers_bundled_project_binary_and_rejects_exe_on_linux(): void
    {
        config(['ocr.executable' => null]);

        /** @var BinanceReceiptOcrService $ocrService */
        $ocrService = app(BinanceReceiptOcrService::class);
        $diag = $ocrService->diagnostics();

        if (PHP_OS_FAMILY === 'Windows') {
            $expectedExe = realpath(base_path('bin/tesseract/windows-x64/tesseract.exe'));
            $this->assertNotFalse($expectedExe);
            $this->assertTrue($diag['available']);
            $this->assertSame($expectedExe, realpath((string) $diag['executable']));
        }

        $expectedTessdata = realpath(storage_path('app/tessdata'));
        $this->assertNotFalse($expectedTessdata);
        $this->assertSame($expectedTessdata, realpath((string) $diag['tessdata_dir']));
        $this->assertContains('spa', $diag['languages']);
        $this->assertContains('eng', $diag['languages']);

        // Comprobar mediante reflexión que en Linux nunca se aceptaría un binario .exe de Windows
        $method = new \ReflectionMethod($ocrService, 'isValidExecutable');
        $method->setAccessible(true);
        $this->assertFalse($method->invoke($ocrService, base_path('bin/tesseract/windows-x64/tesseract.exe'), 'Linux'));
    }
}
