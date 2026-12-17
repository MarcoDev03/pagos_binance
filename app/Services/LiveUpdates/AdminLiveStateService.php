<?php

namespace App\Services\LiveUpdates;

use App\Models\BinanceConnection;
use App\Models\Order;
use App\Models\PaymentVerificationRequest;
use App\Models\Product;
use App\Models\SyncLog;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AdminLiveStateService
{
    public const CHANNEL_ORDERS_INDEX = 'orders_index';
    public const CHANNEL_ORDER_SHOW = 'order_show';
    public const CHANNEL_PAY_INDEX = 'pay_index';
    public const CHANNEL_BINANCE_INTERNAL_INDEX = 'binance_internal_index';
    public const CHANNEL_SYNCHRONIZATION_INDEX = 'synchronization_index';
    public const CHANNEL_DASHBOARD = 'dashboard';
    public const CHANNEL_SALES_INDEX = 'sales_index';
    public const CHANNEL_SHOP_CATALOG = 'shop_catalog';

    public const DOMAIN_ORDERS = 'orders';
    public const DOMAIN_PAY = 'binance_pay';
    public const DOMAIN_INTERNAL = 'binance_internal';
    public const DOMAIN_SYNC = 'sync';
    public const DOMAIN_DASHBOARD = 'dashboard';
    public const DOMAIN_SALES = 'sales';
    public const DOMAIN_SHOP_CATALOG = 'shop_catalog';

    public function registerModelHooks(): void
    {
        Order::saved(function (Order $order): void {
            $this->notifyOrderChanged($order);
        });

        Order::deleted(function (Order $order): void {
            $this->notifyOrderChanged($order);
        });

        PaymentVerificationRequest::saved(function (PaymentVerificationRequest $request): void {
            $this->notifyOrderIdChanged($request->order_id);
        });

        PaymentVerificationRequest::deleted(function (PaymentVerificationRequest $request): void {
            $this->notifyOrderIdChanged($request->order_id);
        });

        SyncLog::saved(function (SyncLog $syncLog): void {
            $this->notifySyncLogChanged($syncLog);
        });

        BinanceConnection::saved(function (BinanceConnection $connection): void {
            $this->notifyConnectionChanged($connection);
        });

        Product::saved(function (Product $product): void {
            $this->notifyProductChanged($product);
        });

        Product::deleted(function (Product $product): void {
            $this->notifyProductChanged($product);
        });
    }

    public function versionForChannel(User $user, string $channel, ?int $orderId = null): string
    {
        $uid = (int) $user->id;

        return match ($channel) {
            self::CHANNEL_ORDERS_INDEX => $this->readVersion($this->userKey($uid, self::DOMAIN_ORDERS)),
            self::CHANNEL_ORDER_SHOW => $this->readVersion($this->userKey($uid, self::DOMAIN_ORDERS))
                .':'.($orderId ? $this->readVersion($this->orderKey($orderId)) : '0'),
            self::CHANNEL_PAY_INDEX => $this->readVersion($this->userKey($uid, self::DOMAIN_PAY))
                .':'.$this->readVersion($this->userKey($uid, self::DOMAIN_SYNC)),
            self::CHANNEL_BINANCE_INTERNAL_INDEX => $this->readVersion($this->userKey($uid, self::DOMAIN_INTERNAL))
                .':'.$this->readVersion($this->userKey($uid, self::DOMAIN_SYNC)),
            self::CHANNEL_SYNCHRONIZATION_INDEX => $this->readVersion($this->userKey($uid, self::DOMAIN_SYNC))
                .':'.$this->readVersion($this->userKey($uid, self::DOMAIN_PAY))
                .':'.$this->readVersion($this->userKey($uid, self::DOMAIN_INTERNAL)),
            self::CHANNEL_SALES_INDEX => $this->readVersion($this->userKey($uid, self::DOMAIN_SALES)),
            self::CHANNEL_DASHBOARD => $this->readVersion($this->userKey($uid, self::DOMAIN_DASHBOARD))
                .':'.$this->readVersion($this->userKey($uid, self::DOMAIN_ORDERS))
                .':'.$this->readVersion($this->userKey($uid, self::DOMAIN_SYNC)),
            self::CHANNEL_SHOP_CATALOG => $this->versionForShopCatalog($user),
            default => $this->readVersion($this->userKey($uid, self::DOMAIN_SYNC)),
        };
    }

    public function versionForShopCatalog(?User $user = null): string
    {
        $catalogVersion = $this->readVersion($this->shopCatalogKey());
        if (! $user) {
            return $catalogVersion;
        }

        return $catalogVersion.':'.$this->readVersion($this->customerOrdersKey((int) $user->id));
    }

    public function notifyOrderChanged(Order $order): void
    {
        $orderId = (int) $order->id;
        $customerId = $order->user_id ? (int) $order->user_id : null;
        $sellerId = $order->seller_id ? (int) $order->seller_id : null;
        $connectionId = $order->binance_connection_id ? (int) $order->binance_connection_id : null;

        $this->runAfterCommit(function () use ($orderId, $customerId, $sellerId, $connectionId): void {
            $userIds = $this->resolveOrderAdminUserIds($sellerId, $connectionId);
            foreach ($userIds as $uid) {
                $this->bumpKey($this->userKey($uid, self::DOMAIN_ORDERS));
                $this->bumpKey($this->userKey($uid, self::DOMAIN_SALES));
                $this->bumpKey($this->userKey($uid, self::DOMAIN_DASHBOARD));
            }
            if ($customerId !== null && $customerId > 0) {
                $this->bumpKey($this->customerOrdersKey($customerId));
            }
            if ($orderId > 0) {
                $this->bumpKey($this->orderKey($orderId));
            }
        });
    }

    public function notifyProductChanged(Product $product): void
    {
        $ownerId = $product->user_id ? (int) $product->user_id : null;

        $this->runAfterCommit(function () use ($ownerId): void {
            $this->bumpKey($this->shopCatalogKey());

            if ($ownerId !== null && $ownerId > 0) {
                $this->bumpKey($this->userKey($ownerId, self::DOMAIN_DASHBOARD));
            }
        });
    }

    public function notifyOrderIdChanged(?int $orderId): void
    {
        if (! $orderId) {
            return;
        }

        $order = Order::query()->select(['id', 'seller_id', 'binance_connection_id'])->find($orderId);
        if ($order) {
            $this->notifyOrderChanged($order);
        } else {
            $this->runAfterCommit(function () use ($orderId): void {
                $this->bumpKey($this->orderKey($orderId));
            });
        }
    }

    public function notifySyncLogChanged(SyncLog $syncLog): void
    {
        $connectionId = $syncLog->binance_connection_id ? (int) $syncLog->binance_connection_id : null;
        $module = strtolower(trim((string) $syncLog->module));

        $this->runAfterCommit(function () use ($connectionId, $module): void {
            $userIds = $this->resolveConnectionAdminUserIds($connectionId);
            foreach ($userIds as $uid) {
                $this->bumpKey($this->userKey($uid, self::DOMAIN_SYNC));
                $this->bumpKey($this->userKey($uid, self::DOMAIN_DASHBOARD));

                if ($module === 'pay') {
                    $this->bumpKey($this->userKey($uid, self::DOMAIN_PAY));
                } elseif ($module === 'binance_internal') {
                    $this->bumpKey($this->userKey($uid, self::DOMAIN_INTERNAL));
                }
            }
        });
    }

    public function notifyConnectionChanged(BinanceConnection $connection): void
    {
        $connectionId = (int) $connection->id;
        $ownerId = $connection->user_id ? (int) $connection->user_id : null;

        $this->runAfterCommit(function () use ($connectionId, $ownerId): void {
            $userIds = $ownerId
                ? [$ownerId]
                : $this->resolveConnectionAdminUserIds($connectionId);

            foreach ($userIds as $uid) {
                $this->bumpKey($this->userKey($uid, self::DOMAIN_SYNC));
                $this->bumpKey($this->userKey($uid, self::DOMAIN_PAY));
                $this->bumpKey($this->userKey($uid, self::DOMAIN_INTERNAL));
                $this->bumpKey($this->userKey($uid, self::DOMAIN_DASHBOARD));
            }
        });
    }

    /**
     * Ejecuta la notificación únicamente después de confirmarse la transacción en BD.
     * En pruebas PHPUnit (RefreshDatabase envuelve el test en nivel 1), emite cuando
     * no existen transacciones anidadas pendientes para conservar comportamiento determinista.
     */
    private function runAfterCommit(callable $callback): void
    {
        $level = DB::transactionLevel();

        if ($level === 0 || (app()->runningUnitTests() && $level <= 1)) {
            $callback();

            return;
        }

        DB::afterCommit($callback);
    }

    /**
     * @return array<int, int>
     */
    private function resolveOrderAdminUserIds(?int $sellerId, ?int $connectionId): array
    {
        if ($sellerId !== null) {
            return [$sellerId];
        }

        if ($connectionId !== null) {
            $ownerId = BinanceConnection::query()->whereKey($connectionId)->value('user_id');
            if ($ownerId) {
                return [(int) $ownerId];
            }
        }

        // Pedidos heredados sin vendedor asignado: visibles para administradores con orders.manage
        return User::query()
            ->where('is_active', true)
            ->whereHas('role.permissions', fn ($q) => $q->where('name', 'orders.manage'))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @return array<int, int>
     */
    private function resolveConnectionAdminUserIds(?int $connectionId): array
    {
        if ($connectionId !== null) {
            $ownerId = BinanceConnection::query()->whereKey($connectionId)->value('user_id');
            if ($ownerId) {
                return [(int) $ownerId];
            }
        }

        return User::query()
            ->where('is_active', true)
            ->whereHas('role.permissions', fn ($q) => $q->whereIn('name', ['sync.view', 'pay.view', 'binance.internal.view']))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function userKey(int $userId, string $domain): string
    {
        return "live_state_v1:user:{$userId}:{$domain}";
    }

    private function shopCatalogKey(): string
    {
        return 'live_state_v1:shop:catalog';
    }

    private function customerOrdersKey(int $customerId): string
    {
        return "live_state_v1:customer:{$customerId}:orders";
    }

    private function orderKey(int $orderId): string
    {
        return "live_state_v1:order:{$orderId}";
    }

    private function readVersion(string $key): string
    {
        $val = Cache::get($key);
        if ($val === null) {
            Cache::add($key, 1, now()->addDays(7));

            return '1';
        }

        return (string) $val;
    }

    private function bumpKey(string $key): void
    {
        if (! Cache::has($key)) {
            Cache::put($key, 2, now()->addDays(7));

            return;
        }

        $next = Cache::increment($key);
        if ($next === false) {
            Cache::put($key, 2, now()->addDays(7));
        }
    }
}
