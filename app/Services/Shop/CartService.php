<?php

namespace App\Services\Shop;

use App\Models\Product;
use Illuminate\Support\Facades\Session;

class CartService
{
    private const SESSION_KEY = 'shop_cart';

    public function add(Product $product, int $quantity = 1): void
    {
        if (! $product->is_active) {
            return;
        }

        $cart = $this->raw();
        $current = (int) ($cart[$product->id] ?? 0);
        $cart[$product->id] = min(999, max(1, $current + max(1, $quantity)));

        Session::put(self::SESSION_KEY, $cart);
    }

    public function updateQuantity(int $productId, int $quantity): void
    {
        $cart = $this->raw();

        if ($quantity <= 0) {
            unset($cart[$productId]);
        } else {
            $cart[$productId] = min(999, $quantity);
        }

        Session::put(self::SESSION_KEY, $cart);
    }

    public function remove(int $productId): void
    {
        $cart = $this->raw();
        unset($cart[$productId]);
        Session::put(self::SESSION_KEY, $cart);
    }

    public function clear(): void
    {
        Session::forget(self::SESSION_KEY);
    }

    /**
     * Calcula subtotales y total estrictamente en el servidor con precios reales de MySQL.
     *
     * @return array{items: array<int, array{product: Product, quantity: int, unit_price: string, subtotal: string}>, total_usdt: string, total_items: int}
     */
    public function summary(): array
    {
        $raw = $this->raw();
        if (empty($raw)) {
            return [
                'items' => [],
                'total_usdt' => '0.00000000',
                'total_items' => 0,
            ];
        }

        $products = Product::query()
            ->whereIn('id', array_keys($raw))
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        $cleaned = [];
        $items = [];
        $total = '0.00000000';
        $totalCount = 0;

        foreach ($raw as $productId => $qty) {
            $product = $products->get((int) $productId);
            $qty = max(0, (int) $qty);
            if (! $product || $qty <= 0) {
                continue;
            }

            $cleaned[$product->id] = $qty;
            $unitPrice = OrderPaymentVerificationService::normalizeDecimal((string) $product->price_usdt) ?? '0.00000000';
            $subtotal = bcmul($unitPrice, (string) $qty, 8);
            $total = bcadd($total, $subtotal, 8);
            $totalCount += $qty;

            $items[] = [
                'product' => $product,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'subtotal' => $subtotal,
            ];
        }

        if ($cleaned !== $raw) {
            Session::put(self::SESSION_KEY, $cleaned);
        }

        return [
            'items' => $items,
            'total_usdt' => $total,
            'total_items' => $totalCount,
        ];
    }

    /**
     * @return array<int, int>
     */
    private function raw(): array
    {
        $cart = Session::get(self::SESSION_KEY, []);

        return is_array($cart) ? $cart : [];
    }
}
