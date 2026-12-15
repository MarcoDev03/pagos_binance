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
use Database\Seeders\ShopSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CommercialAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(ShopSeeder::class);

        $superAdminRole = Role::query()->where('name', 'super_admin')->firstOrFail();

        $this->admin = User::query()->create([
            'name' => 'Admin Comercial',
            'email' => 'admin-commercial@example.com',
            'password' => Hash::make('AdminPass123'),
            'role_id' => $superAdminRole->id,
            'is_active' => true,
        ]);

        $this->customer = User::query()->where('email', 'usuario@gmail.com')->firstOrFail();

        BinanceConnection::query()->create([
            'name' => 'Cuenta Principal Test',
            'environment' => BinanceConnection::ENV_PRODUCTION,
            'enabled' => true,
            'connection_status' => BinanceConnection::STATUS_CONNECTED,
        ]);
    }

    public function test_sidebar_is_oriented_to_commerce_without_trading_clone_links(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Panel Comercial');
        $response->assertSee('Productos');
        $response->assertSee('Pedidos');
        $response->assertSee('Ventas');
        $response->assertSee('Métodos de pago');
        $response->assertSee('<span>Binance Transf</span>', false);
        $response->assertSee('Binance');
        $response->assertSee('href="' . route('admin.pay.index') . '"', false);
        $response->assertSee('href="' . route('admin.binance.internal.index') . '"', false);
        $response->assertSee('Configuración de pagos');
        $response->assertSee('Conexión API');

        // Both payment method views remain independently accessible
        $this->actingAs($this->admin)->get(route('admin.pay.index'))->assertStatus(200);
        $this->actingAs($this->admin)->get(route('admin.binance.internal.index'))->assertStatus(200);

        // Modules removed from sidebar navigation
        $response->assertDontSee('Trading Spot');
        $response->assertDontSee('Billetera');
        $response->assertDontSee('Depósitos');
        $response->assertDontSee('Retiros');
        $response->assertDontSee('Historial transacciones');
        $response->assertDontSee('href="' . route('admin.p2p.index') . '"', false);
        $response->assertDontSee('href="' . route('admin.spot.index') . '"', false);
        $response->assertDontSee('href="' . route('admin.balances.index') . '"', false);
    }

    public function test_dashboard_displays_real_sales_and_product_metrics(): void
    {
        $orderVerified = Order::query()->create([
            'order_number' => 'ORD-DASH-001',
            'user_id' => $this->customer->id,
            'total_usdt' => '45.50000000',
            'currency' => 'USDT',
            'status' => Order::STATUS_VERIFICADO,
            'submitted_transaction_code' => 'P_DASH_001',
            'paid_at' => now(),
            'verified_at' => now(),
        ]);

        Order::query()->create([
            'order_number' => 'ORD-DASH-002',
            'user_id' => $this->customer->id,
            'total_usdt' => '12.00000000',
            'currency' => 'USDT',
            'status' => Order::STATUS_PENDIENTE_PAGO,
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('45.50 USDT');
        $response->assertSee($orderVerified->order_number);
        $response->assertSee('Últimos pagos verificados');
        $response->assertSee('1. Binance Pay');
        $response->assertSee('2. Binance (Transfer. internas)');
        $response->assertDontSee('Volumen P2P');
    }

    public function test_product_supports_currency_and_availability_guard(): void
    {
        $createResponse = $this->actingAs($this->admin)->post(route('admin.products.store'), [
            'name' => 'Suscripción VIP',
            'description' => 'Plan comercial con verificación Binance',
            'price_usdt' => '25.00',
            'currency' => 'USDC',
            'is_active' => '1',
            'is_available' => '1',
        ]);

        $createResponse->assertRedirect(route('admin.products.index'));

        $product = Product::query()->where('name', 'Suscripción VIP')->firstOrFail();
        $this->assertSame('USDC', $product->currency);
        $this->assertTrue($product->is_available);

        // Mark unavailable while keeping active
        $updateResponse = $this->actingAs($this->admin)->put(route('admin.products.update', $product), [
            'name' => 'Suscripción VIP',
            'description' => 'Temporalmente sin cupos',
            'price_usdt' => '25.00',
            'currency' => 'USDC',
            'is_active' => '1',
            'has_availability_toggle' => '1',
            // is_available omitted -> false
        ]);

        $updateResponse->assertRedirect(route('admin.products.index'));
        $this->assertFalse($product->fresh()->is_available);

        // Customer sees Agotado and cannot add unavailable product to cart
        $this->actingAs($this->customer)
            ->get(route('compras.index'))
            ->assertStatus(200)
            ->assertSee('AGOTADO');

        $this->actingAs($this->customer)
            ->post(route('compras.cart.add'), [
                'product_id' => $product->id,
                'quantity' => 1,
            ])
            ->assertRedirect(route('compras.index'))
            ->assertSessionHas('error');
    }

    public function test_payment_settings_page_and_checkout_active_toggle(): void
    {
        $this->actingAs($this->customer)
            ->get(route('admin.payment-settings.index'))
            ->assertStatus(403);

        $this->actingAs($this->admin)
            ->get(route('admin.payment-settings.index'))
            ->assertStatus(200)
            ->assertSee('Configuración de Pagos con Binance');

        // Disable Binance payment method via dedicated page
        $this->actingAs($this->admin)
            ->put(route('admin.settings.binance-pay.update'), [
                '_redirect_to' => 'payment_settings',
                'has_active_toggle' => '1',
                'binance_pay_id' => '99887766',
                'instructions' => 'Pausa temporal',
                // is_active omitted -> false
            ])
            ->assertRedirect(route('admin.payment-settings.index'));

        $setting = PaymentSetting::current();
        $this->assertNotNull($setting);
        $this->assertFalse($setting->is_active);
        $this->assertSame('99887766', $setting->binance_pay_id);

        $product = Product::query()->active()->firstOrFail();

        $this->actingAs($this->customer)->post(route('compras.cart.add'), [
            'product_id' => $product->id,
            'quantity' => 1,
        ]);

        $this->actingAs($this->customer)
            ->postJson(route('compras.checkout'))
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'El método de pago Binance se encuentra deshabilitado temporalmente.']);

        // Re-enable payment method
        $this->actingAs($this->admin)
            ->put(route('admin.settings.binance-pay.update'), [
                '_redirect_to' => 'payment_settings',
                'has_active_toggle' => '1',
                'is_active' => '1',
                'binance_pay_id' => '99887766',
                'instructions' => 'Transferir por Binance ID',
            ])
            ->assertRedirect(route('admin.payment-settings.index'));

        $this->assertTrue(PaymentSetting::current()->is_active);

        $this->actingAs($this->customer)
            ->postJson(route('compras.checkout'))
            ->assertStatus(200);
    }

    public function test_sales_module_and_strict_order_completion_cancel_guards(): void
    {
        $product = Product::query()->active()->firstOrFail();

        $unpaidOrder = Order::query()->create([
            'order_number' => 'ORD-UNPAID-100',
            'user_id' => $this->customer->id,
            'total_usdt' => '10.00000000',
            'currency' => 'USDT',
            'status' => Order::STATUS_PENDIENTE_PAGO,
        ]);

        $verifiedOrder = Order::query()->create([
            'order_number' => 'ORD-PAID-200',
            'user_id' => $this->customer->id,
            'total_usdt' => '30.00000000',
            'currency' => 'USDT',
            'status' => Order::STATUS_VERIFICADO,
            'submitted_transaction_code' => 'P_PAID_200',
            'paid_at' => now(),
            'verified_at' => now(),
        ]);

        OrderItem::query()->create([
            'order_id' => $verifiedOrder->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price_usdt' => '30.00000000',
            'quantity' => 1,
            'subtotal_usdt' => '30.00000000',
        ]);

        // Customer cannot access sales
        $this->actingAs($this->customer)
            ->get(route('admin.sales.index'))
            ->assertStatus(403);

        // Unpaid order CANNOT be completed
        $this->actingAs($this->admin)
            ->post(route('admin.orders.complete', $unpaidOrder))
            ->assertRedirect(route('admin.orders.show', $unpaidOrder))
            ->assertSessionHas('error');

        $this->assertSame(Order::STATUS_PENDIENTE_PAGO, $unpaidOrder->fresh()->status);

        // Unpaid order CAN be cancelled
        $this->actingAs($this->admin)
            ->post(route('admin.orders.cancel', $unpaidOrder))
            ->assertRedirect(route('admin.orders.show', $unpaidOrder));

        $this->assertSame(Order::STATUS_CANCELADO, $unpaidOrder->fresh()->status);

        // Verified order CANNOT be cancelled
        $this->actingAs($this->admin)
            ->post(route('admin.orders.cancel', $verifiedOrder))
            ->assertRedirect(route('admin.orders.show', $verifiedOrder))
            ->assertSessionHas('error');

        $this->assertSame(Order::STATUS_VERIFICADO, $verifiedOrder->fresh()->status);

        // Verified order CAN be completed
        $this->actingAs($this->admin)
            ->post(route('admin.orders.complete', $verifiedOrder))
            ->assertRedirect(route('admin.orders.show', $verifiedOrder))
            ->assertSessionHas('success');

        $this->assertSame(Order::STATUS_COMPLETADO, $verifiedOrder->fresh()->status);

        // Sales page shows verified/completed order and not cancelled order
        $salesResponse = $this->actingAs($this->admin)->get(route('admin.sales.index'));
        $salesResponse->assertStatus(200);
        $salesResponse->assertSee('ORD-PAID-200');
        $salesResponse->assertDontSee('ORD-UNPAID-100');

        // CSV export works
        $csvResponse = $this->actingAs($this->admin)->get(route('admin.sales.export.csv'));
        $csvResponse->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('content-type'));
    }
}
