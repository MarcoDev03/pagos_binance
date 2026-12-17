<?php

namespace App\Services\Shop;

use App\Models\Product;
use Illuminate\Support\Facades\Session;

class CartService
{
    private const SESSION_KEY = 'shop_cart';
    private const SNAPSHOT_SESSION_KEY = 'shop_cart_snapshot';

    public function add(Product $product, int $quantity = 1): void
    {
        if (! $product->is_active || ! ($product->is_available ?? true)) {
            return;
        }

        $cart = $this->raw();
        $current = (int) ($cart[$product->id] ?? 0);
        $cart[$product->id] = min(999, max(1, $current + max(1, $quantity)));

        Session::put(self::SESSION_KEY, $cart);
        $this->recordProductSnapshot($product);
    }

    public function updateQuantity(int $productId, int $quantity): void
    {
        $cart = $this->raw();

        if ($quantity <= 0) {
            unset($cart[$productId]);
            $this->forgetProductSnapshot($productId);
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
        $this->forgetProductSnapshot($productId);
    }

    public function clear(): void
    {
        Session::forget(self::SESSION_KEY);
        Session::forget(self::SNAPSHOT_SESSION_KEY);
    }

    /**
     * Calcula subtotales y total estrictamente en el servidor con precios reales de MySQL.
     *
     * @return array{items: array<int, array{product: Product, quantity: int, unit_price: string, subtotal: string}>, total_usdt: string, total_items: int}
     */
    public function summary(): array
    {
        $evaluated = $this->evaluateForShop(false);

        return [
            'items' => $evaluated['items'],
            'total_usdt' => $evaluated['total_usdt'],
            'total_items' => $evaluated['total_items'],
        ];
    }

    /**
     * Evalúa el carrito actual validando disponibilidad, estado activo, eliminaciones y cambios de precio en tiempo real.
     *
     * @return array{
     *   items: array<int, array{product: Product, quantity: int, unit_price: string, subtotal: string}>,
     *   unavailable_items: array<int, array{product_id: int, name: string, quantity: int, reason: string, reason_label: string}>,
     *   has_unavailable_items: bool,
     *   notices: array<int, array{type: string, product_id: int, message: string}>,
     *   total_usdt: string,
     *   total_items: int,
     *   raw_items_count: int
     * }
     */
    public function evaluateForShop(bool $commitSnapshot = true): array
    {
        $raw = $this->raw();
        if (empty($raw)) {
            if ($commitSnapshot) {
                Session::forget(self::SNAPSHOT_SESSION_KEY);
            }

            return [
                'items' => [],
                'unavailable_items' => [],
                'has_unavailable_items' => false,
                'notices' => [],
                'total_usdt' => '0.00000000',
                'total_items' => 0,
                'raw_items_count' => 0,
            ];
        }

        $products = Product::query()
            ->whereIn('id', array_keys($raw))
            ->get()
            ->keyBy('id');

        $previousSnapshot = Session::get(self::SNAPSHOT_SESSION_KEY, []);
        if (! is_array($previousSnapshot)) {
            $previousSnapshot = [];
        }

        $cleaned = [];
        $items = [];
        $unavailableItems = [];
        $notices = [];
        $newSnapshot = [];
        $total = '0.00000000';
        $totalCount = 0;
        $rawCount = 0;

        foreach ($raw as $productId => $qty) {
            $pid = (int) $productId;
            $qty = max(0, (int) $qty);
            if ($qty <= 0) {
                continue;
            }

            $rawCount += $qty;
            $prev = is_array($previousSnapshot[$pid] ?? null) ? $previousSnapshot[$pid] : null;
            /** @var Product|null $product */
            $product = $products->get($pid);

            if (! $product) {
                $name = (string) ($prev['name'] ?? "Producto #{$pid}");
                $cleaned[$pid] = $qty;
                $unavailableItems[] = [
                    'product_id' => $pid,
                    'name' => $name,
                    'quantity' => $qty,
                    'reason' => 'deleted',
                    'reason_label' => 'Eliminado del catálogo',
                ];
                if (! $prev || ($prev['available'] ?? true)) {
                    $notices[] = [
                        'type' => 'unavailable',
                        'product_id' => $pid,
                        'message' => "El producto «{$name}» fue eliminado del catálogo y ya no está disponible.",
                    ];
                }
                $newSnapshot[$pid] = [
                    'name' => $name,
                    'price' => (string) ($prev['price'] ?? '0.00000000'),
                    'available' => false,
                ];
                continue;
            }

            if (! $product->is_active || ! ($product->is_available ?? true)) {
                $reason = ! $product->is_active ? 'inactive' : 'out_of_stock';
                $reasonLabel = ! $product->is_active ? 'Deshabilitado' : 'Agotado';
                $cleaned[$pid] = $qty;
                $unavailableItems[] = [
                    'product_id' => $pid,
                    'name' => $product->name,
                    'quantity' => $qty,
                    'reason' => $reason,
                    'reason_label' => $reasonLabel,
                ];
                if (! $prev || ($prev['available'] ?? true)) {
                    $notices[] = [
                        'type' => 'unavailable',
                        'product_id' => $pid,
                        'message' => "El producto «{$product->name}» dejó de estar disponible ({$reasonLabel}).",
                    ];
                }
                $newSnapshot[$pid] = [
                    'name' => $product->name,
                    'price' => OrderPaymentVerificationService::normalizeDecimal((string) $product->price_usdt) ?? '0.00000000',
                    'available' => false,
                ];
                continue;
            }

            $cleaned[$pid] = $qty;
            $unitPrice = OrderPaymentVerificationService::normalizeDecimal((string) $product->price_usdt) ?? '0.00000000';
            $subtotal = bcmul($unitPrice, (string) $qty, 8);
            $total = bcadd($total, $subtotal, 8);
            $totalCount += $qty;

            if ($prev && isset($prev['price']) && bccomp((string) $prev['price'], $unitPrice, 8) !== 0) {
                $oldClean = rtrim(rtrim((string) $prev['price'], '0'), '.') ?: '0';
                $newClean = rtrim(rtrim($unitPrice, '0'), '.') ?: '0';
                $notices[] = [
                    'type' => 'price_changed',
                    'product_id' => $pid,
                    'message' => "El precio de «{$product->name}» cambió de {$oldClean} USDT a {$newClean} USDT.",
                ];
            } elseif ($prev && ! ($prev['available'] ?? true)) {
                $notices[] = [
                    'type' => 'restocked',
                    'product_id' => $pid,
                    'message' => "El producto «{$product->name}» vuelve a estar disponible.",
                ];
            }

            $newSnapshot[$pid] = [
                'name' => $product->name,
                'price' => $unitPrice,
                'available' => true,
            ];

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

        if ($commitSnapshot) {
            Session::put(self::SNAPSHOT_SESSION_KEY, $newSnapshot);
        }

        return [
            'items' => $items,
            'unavailable_items' => $unavailableItems,
            'has_unavailable_items' => ! empty($unavailableItems),
            'notices' => $notices,
            'total_usdt' => $total,
            'total_items' => $totalCount,
            'raw_items_count' => $rawCount,
        ];
    }

    private function recordProductSnapshot(Product $product): void
    {
        $snapshot = Session::get(self::SNAPSHOT_SESSION_KEY, []);
        if (! is_array($snapshot)) {
            $snapshot = [];
        }

        $snapshot[(int) $product->id] = [
            'name' => $product->name,
            'price' => OrderPaymentVerificationService::normalizeDecimal((string) $product->price_usdt) ?? '0.00000000',
            'available' => (bool) ($product->is_active && ($product->is_available ?? true)),
        ];

        Session::put(self::SNAPSHOT_SESSION_KEY, $snapshot);
    }

    private function forgetProductSnapshot(int $productId): void
    {
        $snapshot = Session::get(self::SNAPSHOT_SESSION_KEY, []);
        if (! is_array($snapshot)) {
            return;
        }

        unset($snapshot[$productId]);
        Session::put(self::SNAPSHOT_SESSION_KEY, $snapshot);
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
