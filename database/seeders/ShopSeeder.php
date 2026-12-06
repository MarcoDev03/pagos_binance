<?php

namespace Database\Seeders;

use App\Models\PaymentSetting;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class ShopSeeder extends Seeder
{
    public function run(): void
    {
        $customerRole = Role::query()->where('name', 'customer')->firstOrFail();

        User::query()->updateOrCreate(
            ['email' => 'usuario@gmail.com'],
            [
                'name' => 'Usuario Compras',
                'password' => Hash::make('usuario123'),
                'role_id' => $customerRole->id,
                'is_active' => true,
            ]
        );

        if (! PaymentSetting::query()->exists()) {
            PaymentSetting::query()->create([
                'is_active' => true,
            ]);
        }

        $samples = [
            [
                'slug' => 'producto-a-acceso-digital',
                'name' => 'Producto A — Acceso Digital Básico',
                'description' => 'Suscripción digital estándar con activación inmediata tras verificación de pago en USDT.',
                'price_usdt' => '1.00000000',
                'color' => '#fcd535',
                'code' => 'A1',
            ],
            [
                'slug' => 'producto-b-paquete-plus',
                'name' => 'Producto B — Paquete Operativo Plus',
                'description' => 'Paquete de herramientas operativas y reportes descargables válido por 30 días.',
                'price_usdt' => '1.00000000',
                'color' => '#0ecb81',
                'code' => 'B2',
            ],
            [
                'slug' => 'producto-c-licencia-estandar',
                'name' => 'Producto C — Licencia Mensual Estándar',
                'description' => 'Licencia individual de uso administrativo con soporte prioritario.',
                'price_usdt' => '1.00000000',
                'color' => '#3b82f6',
                'code' => 'C3',
            ],
            [
                'slug' => 'producto-d-consultoria-express',
                'name' => 'Producto D — Consultoría Express',
                'description' => 'Sesión técnica puntual de asesoría y validación operativa.',
                'price_usdt' => '1.00000000',
                'color' => '#f59e0b',
                'code' => 'D4',
            ],
        ];

        foreach ($samples as $item) {
            $imagePath = "products/{$item['slug']}.svg";

            if (! Storage::disk('public')->exists($imagePath)) {
                Storage::disk('public')->put($imagePath, $this->buildSampleSvg($item['code'], $item['name'], $item['color']));
            }

            Product::query()->firstOrCreate(
                ['slug' => $item['slug']],
                [
                    'name' => $item['name'],
                    'description' => $item['description'],
                    'price_usdt' => $item['price_usdt'],
                    'image_path' => $imagePath,
                    'is_active' => true,
                ]
            );
        }
    }

    private function buildSampleSvg(string $code, string $title, string $accent): string
    {
        $safeTitle = htmlspecialchars(mb_substr($title, 0, 26), ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="600" height="360" viewBox="0 0 600 360">
  <defs>
    <linearGradient id="bg" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0%" stop-color="#14181e"/>
      <stop offset="100%" stop-color="#1e2329"/>
    </linearGradient>
  </defs>
  <rect width="600" height="360" rx="16" fill="url(#bg)"/>
  <circle cx="300" cy="145" r="56" fill="{$accent}" fill-opacity="0.14" stroke="{$accent}" stroke-width="3"/>
  <text x="300" y="158" text-anchor="middle" fill="{$accent}" font-family="Arial, sans-serif" font-size="38" font-weight="bold">{$code}</text>
  <text x="300" y="245" text-anchor="middle" fill="#eaecef" font-family="Arial, sans-serif" font-size="20" font-weight="600">{$safeTitle}</text>
  <text x="300" y="280" text-anchor="middle" fill="#848e9c" font-family="Arial, sans-serif" font-size="15">1.00 USDT · Binance Pay</text>
</svg>
SVG;
    }
}
