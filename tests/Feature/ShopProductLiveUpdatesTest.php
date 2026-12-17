<?php

namespace Tests\Feature;

use App\Models\BinanceConnection;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentSetting;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SecondAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShopProductLiveUpdatesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin1;
    private User $admin2;
    private User $customer1;
    private User $customer2;
    private Product $productA;
    private Product $productB;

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
            'name' => 'Admin Tienda 1',
            'email' => 'shop-admin1@example.com',
            'password' => Hash::make('SecretPass123'),
            'role_id' => $superAdminRole->id,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        BinanceConnection::query()->create([
            'user_id' => $this->admin1->id,
            'name' => 'Conn Shop 1',
            'api_key' => 'SECRET_KEY_MUST_NOT_LEAK_ADMIN1',
            'api_secret_encrypted' => 'SECRET_SECRET_MUST_NOT_LEAK_ADMIN1',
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

        $this->customer1 = User::query()->create([
            'name' => 'Cliente Live 1',
            'email' => 'shop-customer1@example.com',
            'password' => Hash::make('SecretPass123'),
            'role_id' => $customerRole->id,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->customer2 = User::query()->create([
            'name' => 'Cliente Live 2',
            'email' => 'shop-customer2@example.com',
            'password' => Hash::make('SecretPass123'),
            'role_id' => $customerRole->id,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->productA = Product::query()->create([
            'user_id' => $this->admin1->id,
            'name' => 'Plan Alpha',
            'slug' => 'plan-alpha-live',
            'description' => 'Descripción original Alpha',
            'price_usdt' => '5.00000000',
            'currency' => 'USDT',
            'is_active' => true,
            'is_available' => true,
        ]);

        $this->productB = Product::query()->create([
            'user_id' => $this->admin1->id,
            'name' => 'Plan Beta',
            'slug' => 'plan-beta-live',
            'description' => 'Descripción intacta Beta',
            'price_usdt' => '10.00000000',
            'currency' => 'USDT',
            'is_active' => true,
            'is_available' => true,
        ]);
    }

    public function test_scenario_1_to_3_create_and_edit_product_updates_only_affected_card_and_never_leaks_secrets(): void
    {
        $page = $this->actingAs($this->customer1)->get(route('compras.index'))->assertOk();
        $v1 = $this->extractAttr($page->getContent(), 'data-live-version');

        // Sin cambios: snapshot responde changed=false
        $this->actingAs($this->customer1)
            ->getJson(route('compras.live-updates.snapshot', ['since_version' => $v1]))
            ->assertOk()
            ->assertJson(['changed' => false, 'version' => $v1]);

        // 1. Admin crea nuevo producto con imagen
        $this->actingAs($this->admin1)->post(route('admin.products.store'), [
            'name' => 'Plan Gamma Live',
            'description' => 'Nuevo servicio en vivo',
            'price_usdt' => '12.50',
            'image' => UploadedFile::fake()->image('gamma.png', 200, 200),
            'is_active' => '1',
            'is_available' => '1',
        ])->assertRedirect(route('admin.products.index'));

        $snap1 = $this->actingAs($this->customer1)
            ->getJson(route('compras.live-updates.snapshot', ['since_version' => $v1]))
            ->assertOk()
            ->assertJson(['changed' => true, 'catalog_count' => 3]);

        $html1 = (string) $snap1->json('products_html');
        $this->assertStringContainsString('Plan Gamma Live', $html1);
        $this->assertStringContainsString('Nuevo servicio en vivo', $html1);
        $this->assertStringContainsString('12.5 USDT', $html1);
        $this->assertStringContainsString('/compras/productos/', $html1);
        $this->assertStringNotContainsString('SECRET_KEY_MUST_NOT_LEAK_ADMIN1', $html1);
        $this->assertStringNotContainsString('shop-admin1@example.com', $html1);

        $betaHashBefore = $this->extractProductHash($html1, $this->productB->id);
        $alphaHashBefore = $this->extractProductHash($html1, $this->productA->id);
        $v2 = (string) $snap1->json('version');

        // 2 & 3. Admin edita solo Plan Alpha (nombre, descripción y precio); Plan Beta queda intacto
        $this->actingAs($this->admin1)->put(route('admin.products.update', $this->productA), [
            'name' => 'Plan Alpha Renovado',
            'description' => 'Descripción renovada en tiempo real',
            'price_usdt' => '8.25',
            'is_active' => '1',
            'is_available' => '1',
        ])->assertRedirect(route('admin.products.index'));

        $snap2 = $this->actingAs($this->customer1)
            ->getJson(route('compras.live-updates.snapshot', ['since_version' => $v2]))
            ->assertOk()
            ->assertJson(['changed' => true]);

        $html2 = (string) $snap2->json('products_html');
        $this->assertStringContainsString('Plan Alpha Renovado', $html2);
        $this->assertStringContainsString('Descripción renovada en tiempo real', $html2);
        $this->assertStringContainsString('8.25 USDT', $html2);

        // El hash de Plan Alpha cambia, el de Plan Beta permanece idéntico (reconciliación selectiva)
        $this->assertNotSame($alphaHashBefore, $this->extractProductHash($html2, $this->productA->id));
        $this->assertSame($betaHashBefore, $this->extractProductHash($html2, $this->productB->id));
    }

    public function test_scenario_4_replacing_product_image_busts_cache_without_duplicating_files(): void
    {
        $this->actingAs($this->admin1)->put(route('admin.products.update', $this->productA), [
            'name' => $this->productA->name,
            'description' => $this->productA->description,
            'price_usdt' => '5',
            'image' => UploadedFile::fake()->image('v1.png', 200, 200),
            'is_active' => '1',
            'is_available' => '1',
        ])->assertRedirect();

        $firstProduct = $this->productA->fresh();
        $firstPath = $firstProduct->image_path;
        $firstUrl = $firstProduct->imageUrl();
        $this->assertNotNull($firstUrl);
        $this->assertStringContainsString('v=', $firstUrl);
        $this->assertTrue(Storage::disk('public')->exists($firstPath));

        $this->actingAs($this->customer1)->get($firstUrl)->assertOk()
            ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');

        // Reemplazar imagen
        $this->actingAs($this->admin1)->put(route('admin.products.update', $this->productA), [
            'name' => $this->productA->name,
            'description' => $this->productA->description,
            'price_usdt' => '5',
            'image' => UploadedFile::fake()->image('v2.jpg', 250, 250),
            'is_active' => '1',
            'is_available' => '1',
        ])->assertRedirect();

        $secondProduct = $this->productA->fresh();
        $secondPath = $secondProduct->image_path;
        $secondUrl = $secondProduct->imageUrl();

        $this->assertNotSame($firstPath, $secondPath);
        $this->assertNotSame($firstUrl, $secondUrl);
        $this->assertFalse(Storage::disk('public')->exists($firstPath));
        $this->assertTrue(Storage::disk('public')->exists($secondPath));
        $this->assertCount(1, Storage::disk('public')->files('products'));
    }

    public function test_scenario_5_and_6_toggle_disable_out_of_stock_and_delete_preserve_historical_orders(): void
    {
        // Crear pedido histórico previo con productA
        $order = Order::query()->create([
            'user_id' => $this->customer1->id,
            'seller_id' => $this->admin1->id,
            'order_number' => 'ORD-HIST-9001',
            'status' => Order::STATUS_VERIFICADO,
            'total_usdt' => '5.00000000',
            'currency' => 'USDT',
            'paid_at' => now(),
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $this->productA->id,
            'product_name' => $this->productA->name,
            'unit_price_usdt' => '5.00000000',
            'quantity' => 1,
            'subtotal_usdt' => '5.00000000',
        ]);

        $page = $this->actingAs($this->customer1)->get(route('compras.index'))->assertOk();
        $v1 = $this->extractAttr($page->getContent(), 'data-live-version');

        // 5a. Marcar Plan B como agotado (is_available=false)
        $this->actingAs($this->admin1)->put(route('admin.products.update', $this->productB), [
            'name' => $this->productB->name,
            'description' => $this->productB->description,
            'price_usdt' => '10',
            'is_active' => '1',
            'has_availability_toggle' => '1',
            'is_available' => '0',
        ])->assertRedirect();

        $snapOut = $this->actingAs($this->customer1)
            ->getJson(route('compras.live-updates.snapshot', ['since_version' => $v1]))
            ->assertOk()
            ->assertJson(['changed' => true]);
        $this->assertStringContainsString('AGOTADO', (string) $snapOut->json('products_html'));
        $this->assertStringContainsString('Temporalmente agotado', (string) $snapOut->json('products_html'));

        $v2 = (string) $snapOut->json('version');

        // 5b. Desactivar Plan B con toggle
        $this->actingAs($this->admin1)->patch(route('admin.products.toggle', $this->productB))->assertRedirect();

        $snapDisabled = $this->actingAs($this->customer1)
            ->getJson(route('compras.live-updates.snapshot', ['since_version' => $v2]))
            ->assertOk()
            ->assertJson(['changed' => true, 'catalog_count' => 1]);
        $this->assertStringNotContainsString('Plan Beta', (string) $snapDisabled->json('products_html'));

        $v3 = (string) $snapDisabled->json('version');

        // 6. Eliminar Plan Alpha -> desaparece del catálogo pero pedido histórico sigue íntegro
        $this->actingAs($this->admin1)->delete(route('admin.products.destroy', $this->productA))->assertRedirect();

        $snapDeleted = $this->actingAs($this->customer1)
            ->getJson(route('compras.live-updates.snapshot', ['since_version' => $v3]))
            ->assertOk()
            ->assertJson(['changed' => true, 'catalog_count' => 0]);
        $this->assertStringContainsString('No hay productos activos disponibles', (string) $snapDeleted->json('products_html'));

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'order_number' => 'ORD-HIST-9001']);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'product_name' => 'Plan Alpha',
            'subtotal_usdt' => '5.00000000',
        ]);
    }

    public function test_scenario_7_and_8_cart_price_and_unavailability_revalidate_and_block_checkout(): void
    {
        // Cliente agrega Plan Alpha (5 USDT x 2 = 10 USDT)
        $this->actingAs($this->customer1)
            ->post(route('compras.cart.add'), ['product_id' => $this->productA->id, 'quantity' => 2])
            ->assertRedirect(route('compras.index'));

        $page = $this->actingAs($this->customer1)->get(route('compras.index'))->assertOk();
        $v1 = $this->extractAttr($page->getContent(), 'data-live-version');

        // 7. Admin sube precio de Plan Alpha de 5 a 7 USDT
        $this->actingAs($this->admin1)->put(route('admin.products.update', $this->productA), [
            'name' => $this->productA->name,
            'description' => $this->productA->description,
            'price_usdt' => '7',
            'is_active' => '1',
            'is_available' => '1',
        ])->assertRedirect();

        $snapPrice = $this->actingAs($this->customer1)
            ->getJson(route('compras.live-updates.snapshot', ['since_version' => $v1]))
            ->assertOk()
            ->assertJson(['changed' => true]);

        $this->assertStringContainsString('14 USDT', (string) $snapPrice->json('cart_html'));
        $notices = $snapPrice->json('notices');
        $this->assertNotEmpty($notices);
        $this->assertSame('price_changed', $notices[0]['type']);
        $this->assertStringContainsString('5 USDT a 7 USDT', $notices[0]['message']);

        // Checkout usa total real actualizado (14 USDT)
        $checkoutOk = $this->actingAs($this->customer1)
            ->postJson(route('compras.checkout'))
            ->assertOk();
        $this->assertSame('14', $checkoutOk->json('order.total_usdt'));

        // Si precio cambia MIENTRAS el modal está abierto, verifyCheckoutReceipt rechaza el total viejo
        $this->actingAs($this->admin1)->put(route('admin.products.update', $this->productA), [
            'name' => $this->productA->name,
            'description' => $this->productA->description,
            'price_usdt' => '9',
            'is_active' => '1',
            'is_available' => '1',
        ])->assertRedirect();

        $this->actingAs($this->customer1)
            ->postJson(route('compras.checkout.verify'), [
                'checkout_token' => $checkoutOk->json('order.checkout_token'),
                'receipt_image' => UploadedFile::fake()->image('receipt.png', 300, 300),
            ])
            ->assertStatus(422)
            ->assertJson(['price_changed' => true, 'expected_total_usdt' => '18']);

        $v2 = (string) $snapPrice->json('version');

        // 8a. Admin marca producto en carrito como agotado -> bloquea checkout y verificación
        $this->actingAs($this->admin1)->put(route('admin.products.update', $this->productA), [
            'name' => $this->productA->name,
            'description' => $this->productA->description,
            'price_usdt' => '9',
            'is_active' => '1',
            'has_availability_toggle' => '1',
            'is_available' => '0',
        ])->assertRedirect();

        $snapUnavail = $this->actingAs($this->customer1)
            ->getJson(route('compras.live-updates.snapshot', ['since_version' => $v2]))
            ->assertOk()
            ->assertJson(['changed' => true, 'has_unavailable' => true]);

        $this->assertStringContainsString('Agotado', (string) $snapUnavail->json('cart_html'));

        $this->actingAs($this->customer1)
            ->postJson(route('compras.checkout'))
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Uno o más productos seleccionados ya no están disponibles. Revisa tu carrito antes de continuar.']);

        $this->actingAs($this->customer1)
            ->postJson(route('compras.checkout.verify'), [
                'receipt_image' => UploadedFile::fake()->image('receipt2.png', 300, 300),
            ])
            ->assertStatus(422);

        // 8b. Admin elimina el producto del catálogo -> cliente puede retirarlo del carrito sin 404
        $this->actingAs($this->admin1)->delete(route('admin.products.destroy', $this->productA))->assertRedirect();

        $this->actingAs($this->customer1)
            ->postJson(route('compras.checkout'))
            ->assertStatus(422);

        $this->actingAs($this->customer1)
            ->delete(route('compras.cart.remove', $this->productA->id))
            ->assertRedirect(route('compras.index'));
    }

    public function test_scenario_9_and_10_search_filter_ownership_isolation_and_multi_customer_delivery(): void
    {
        // Admin 2 no puede modificar ni eliminar producto de Admin 1 (403)
        $this->actingAs($this->admin2)
            ->put(route('admin.products.update', $this->productA), [
                'name' => 'Hack',
                'price_usdt' => '1',
                'is_active' => '1',
                'is_available' => '1',
            ])
            ->assertForbidden();

        $this->actingAs($this->admin2)
            ->delete(route('admin.products.destroy', $this->productA))
            ->assertForbidden();

        // Dos sesiones de clientes abiertas al mismo tiempo
        $page1 = $this->actingAs($this->customer1)->get(route('compras.index', ['search' => 'Alpha']))->assertOk();
        $page2 = $this->actingAs($this->customer2)->get(route('compras.index'))->assertOk();
        $v1 = $this->extractAttr($page1->getContent(), 'data-live-version');
        $v2 = $this->extractAttr($page2->getContent(), 'data-live-version');

        // Admin actualiza Plan Alpha -> ambos clientes reciben el cambio, cliente 1 conserva su filtro ?search=Alpha
        $this->actingAs($this->admin1)->put(route('admin.products.update', $this->productA), [
            'name' => 'Alpha Live Multi',
            'description' => 'Actualizado para todos los clientes',
            'price_usdt' => '6.5',
            'is_active' => '1',
            'is_available' => '1',
        ])->assertRedirect();

        $snapC1 = $this->actingAs($this->customer1)
            ->getJson(route('compras.live-updates.snapshot', ['since_version' => $v1, 'search' => 'Alpha']))
            ->assertOk()
            ->assertJson(['changed' => true, 'catalog_count' => 1]);
        $this->assertStringContainsString('Alpha Live Multi', (string) $snapC1->json('products_html'));
        $this->assertStringNotContainsString('Plan Beta', (string) $snapC1->json('products_html'));

        $snapC2 = $this->actingAs($this->customer2)
            ->getJson(route('compras.live-updates.snapshot', ['since_version' => $v2]))
            ->assertOk()
            ->assertJson(['changed' => true, 'catalog_count' => 2]);
        $this->assertStringContainsString('Alpha Live Multi', (string) $snapC2->json('products_html'));
        $this->assertStringContainsString('Plan Beta', (string) $snapC2->json('products_html'));
    }

    public function test_section_14_mid_purchase_price_confirmation_order_immutability_and_non_interrupting_hooks(): void
    {
        // Verificar que la vista de Compras y su script implementan diferimiento durante compra sin recargar la página
        $shopHtml = $this->actingAs($this->customer1)->get(route('compras.index'))->assertOk()->getContent();
        $this->assertStringContainsString('id="modalPriceChangeConfirmBox"', $shopHtml);
        $this->assertStringContainsString('id="btnConfirmPriceChange"', $shopHtml);
        $this->assertStringContainsString('shopLiveSetPurchaseActive', $shopHtml);
        $this->assertStringNotContainsString('window.location.reload()', $shopHtml);

        $liveJs = file_get_contents(public_path('js/shop-live-updates.js')) ?: '';
        $this->assertStringContainsString('isPurchaseInProgress', $liveJs);
        $this->assertStringContainsString('pendingSnapshotPayload', $liveJs);
        $this->assertStringContainsString('flushPendingUpdates', $liveJs);
        $this->assertStringContainsString('window.scrollTo', $liveJs);

        // Cliente agrega Plan Alpha (5 USDT x 2 = 10 USDT) y abre modal de pago
        $this->actingAs($this->customer1)
            ->post(route('compras.cart.add'), ['product_id' => $this->productA->id, 'quantity' => 2])
            ->assertRedirect(route('compras.index'));

        $co = $this->actingAs($this->customer1)
            ->postJson(route('compras.checkout'))
            ->assertOk()
            ->assertJsonPath('order.total_usdt', '10');
        $token = (string) $co->json('order.checkout_token');

        // Admin cambia el precio mientras la compra está en curso (de 5 a 9 -> total 18 USDT)
        $this->actingAs($this->admin1)->put(route('admin.products.update', $this->productA), [
            'name' => $this->productA->name,
            'description' => $this->productA->description,
            'price_usdt' => '9',
            'is_active' => '1',
            'is_available' => '1',
        ])->assertRedirect();

        // Al intentar verificar sin confirmar el cambio de importe, el servidor exige confirmación y NO crea pedido aún
        $this->actingAs($this->customer1)
            ->postJson(route('compras.checkout.verify'), [
                'checkout_token' => $token,
                'receipt_image' => UploadedFile::fake()->image('receipt_old.png', 300, 300),
            ])
            ->assertStatus(422)
            ->assertJson([
                'price_changed' => true,
                'requires_price_confirmation' => true,
                'old_total_usdt' => '10',
                'new_total_usdt' => '18',
                'expected_total_usdt' => '18',
            ]);

        $this->assertSame(0, Order::query()->count());

        // Cliente confirma el nuevo importe reutilizando su checkout_token (no reinicia flujo)
        $confirmResp = $this->actingAs($this->customer1)
            ->postJson(route('compras.checkout'), [
                'confirm_price_change' => true,
                'checkout_token' => $token,
            ])
            ->assertOk();
        $this->assertSame($token, $confirmResp->json('order.checkout_token'));
        $this->assertSame('18', $confirmResp->json('order.total_usdt'));

        // Tras confirmar el importe vigente, la verificación registra el pedido con el total real actualizado (18 USDT)
        $verifyOkResp = $this->actingAs($this->customer1)
            ->postJson(route('compras.checkout.verify'), [
                'checkout_token' => $token,
                'confirm_price_change' => '1',
                'confirmed_total_usdt' => '18',
                'receipt_image' => UploadedFile::fake()->image('receipt_new.png', 300, 300),
            ])
            ->assertOk();

        $createdOrder = Order::query()->findOrFail((int) $verifyOkResp->json('order_id'));
        $this->assertSame('18.00000000', $createdOrder->total_usdt);

        // Cambios posteriores del admin (subida de precio a 50 USDT o eliminación) NO modifican retroactivamente el pedido creado
        $this->actingAs($this->admin1)->put(route('admin.products.update', $this->productA), [
            'name' => $this->productA->name,
            'description' => $this->productA->description,
            'price_usdt' => '50',
            'is_active' => '1',
            'is_available' => '1',
        ])->assertRedirect();

        $this->assertSame('18.00000000', $createdOrder->fresh()->total_usdt);

        $this->actingAs($this->admin1)->delete(route('admin.products.destroy', $this->productA))->assertRedirect();
        $this->assertSame('18.00000000', $createdOrder->fresh()->total_usdt);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $createdOrder->id,
            'subtotal_usdt' => '18.00000000',
        ]);
    }

    private function extractAttr(string $html, string $attr): string
    {
        if (preg_match('/'.preg_quote($attr, '/').'="([^"]*)"/', $html, $m)) {
            return $m[1];
        }

        return '';
    }

    private function extractProductHash(string $html, int $productId): string
    {
        if (preg_match('/data-product-id="'.preg_quote((string) $productId, '/').'"\s+data-product-hash="([^"]+)"/', $html, $m)) {
            return $m[1];
        }

        return '';
    }
}
