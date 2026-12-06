<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\AddToCartRequest;
use App\Http\Requests\Shop\SubmitPaymentCodeRequest;
use App\Http\Requests\Shop\UpdateCartRequest;
use App\Models\BinanceConnection;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentSetting;
use App\Models\PaymentVerificationRequest;
use App\Models\Product;
use App\Models\SyncLog;
use App\Models\SystemLog;
use App\Services\Binance\BinanceSyncService;
use App\Services\Shop\CartService;
use App\Services\Shop\OrderPaymentVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ShopController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly BinanceSyncService $binanceSyncService,
        private readonly OrderPaymentVerificationService $verificationService,
    ) {}

    public function index(Request $request): View
    {
        $products = Product::query()
            ->active()
            ->when($request->input('search'), function ($q, $term) {
                $q->where(fn ($sub) => $sub
                    ->where('name', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%")
                );
            })
            ->orderBy('id')
            ->get();

        $cart = $this->cartService->summary();
        $paymentSetting = PaymentSetting::current();

        $recentOrders = Order::query()
            ->forUser($request->user()->id)
            ->with(['items', 'latestVerificationRequest'])
            ->latest('id')
            ->limit(5)
            ->get();

        return view('shop.index', [
            'products' => $products,
            'cart' => $cart,
            'paymentSetting' => $paymentSetting,
            'recentOrders' => $recentOrders,
        ]);
    }

    public function addToCart(AddToCartRequest $request): RedirectResponse
    {
        $product = Product::query()->active()->findOrFail($request->validated('product_id'));
        $quantity = (int) ($request->validated('quantity') ?? 1);

        $this->cartService->add($product, $quantity);

        return redirect()
            ->route('compras.index')
            ->with('success', "Producto «{$product->name}» agregado al carrito.");
    }

    public function updateCart(UpdateCartRequest $request, Product $product): RedirectResponse
    {
        $this->cartService->updateQuantity($product->id, (int) $request->validated('quantity'));

        return redirect()
            ->route('compras.index')
            ->with('success', 'Carrito actualizado.');
    }

    public function removeFromCart(Product $product): RedirectResponse
    {
        $this->cartService->remove($product->id);

        return redirect()
            ->route('compras.index')
            ->with('success', 'Producto eliminado del carrito.');
    }

    public function clearCart(): RedirectResponse
    {
        $this->cartService->clear();

        return redirect()
            ->route('compras.index')
            ->with('info', 'Carrito vaciado.');
    }

    public function checkout(Request $request): JsonResponse|RedirectResponse
    {
        $summary = $this->cartService->summary();

        if (empty($summary['items']) || bccomp($summary['total_usdt'], '0', 8) <= 0) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Tu carrito está vacío. Agrega al menos un producto activo antes de pagar.'], 422);
            }

            return redirect()->route('compras.index')->with('error', 'Tu carrito está vacío.');
        }

        $order = DB::transaction(function () use ($request, $summary): Order {
            $order = Order::query()->create([
                'order_number' => 'ORD-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4)),
                'user_id' => $request->user()->id,
                'total_usdt' => $summary['total_usdt'],
                'currency' => 'USDT',
                'status' => Order::STATUS_PENDIENTE_PAGO,
            ]);

            foreach ($summary['items'] as $row) {
                OrderItem::query()->create([
                    'order_id' => $order->id,
                    'product_id' => $row['product']->id,
                    'product_name' => $row['product']->name,
                    'unit_price_usdt' => $row['unit_price'],
                    'quantity' => $row['quantity'],
                    'subtotal_usdt' => $row['subtotal'],
                ]);
            }

            return $order->load('items');
        });

        $this->cartService->clear();

        SystemLog::record(
            'create_order',
            'shop',
            "Pedido creado {$order->order_number} por ".number_format((float) $order->total_usdt, 2).' USDT.',
            $request
        );

        $paymentSetting = PaymentSetting::current();

        if ($request->expectsJson()) {
            return response()->json([
                'order' => [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'total_usdt' => rtrim(rtrim((string) $order->total_usdt, '0'), '.') ?: '0',
                    'total_usdt_raw' => $order->total_usdt,
                    'status' => $order->status,
                    'submit_url' => route('compras.orders.verify', $order),
                    'status_url' => route('compras.orders.status', $order),
                    'detail_url' => route('compras.orders.show', $order),
                    'items' => $order->items->map(fn (OrderItem $i) => [
                        'product_name' => $i->product_name,
                        'quantity' => $i->quantity,
                        'unit_price_usdt' => rtrim(rtrim((string) $i->unit_price_usdt, '0'), '.') ?: '0',
                        'subtotal_usdt' => rtrim(rtrim((string) $i->subtotal_usdt, '0'), '.') ?: '0',
                    ])->values()->all(),
                ],
                'payment_config' => [
                    'has_qr' => (bool) $paymentSetting?->hasQrImage(),
                    'qr_url' => $paymentSetting?->hasQrImage() ? route('compras.qr-image', ['v' => $paymentSetting->updated_at?->timestamp ?? 1]) : null,
                    'has_pay_id' => (bool) $paymentSetting?->hasPayId(),
                    'binance_pay_id' => $paymentSetting?->binance_pay_id,
                    'instructions' => $paymentSetting?->instructions,
                ],
            ]);
        }

        return redirect()
            ->route('compras.orders.show', $order)
            ->with('success', "Pedido {$order->order_number} generado. Realiza el pago y envía tu código de transacción.");
    }

    public function submitVerification(SubmitPaymentCodeRequest $request, Order $order): JsonResponse|RedirectResponse
    {
        if ((int) $order->user_id !== (int) $request->user()->id) {
            abort(403, 'No tienes permiso para operar sobre un pedido de otro usuario.');
        }

        $orderLock = Cache::lock("order_verify_{$order->id}", 30);
        if (! $orderLock->get()) {
            $busyMsg = 'Ya hay una verificación en proceso para este pedido. Espera un momento.';
            if ($request->expectsJson()) {
                return response()->json([
                    'verified' => false,
                    'busy' => true,
                    'status' => $order->fresh()->status,
                    'message' => $busyMsg,
                ], 409);
            }

            return redirect()->route('compras.orders.show', $order)->with('info', $busyMsg);
        }

        try {
            $freshState = $order->fresh();
            if ($freshState && $freshState->isPaid()) {
                $msg = 'Este pedido ya se encuentra VERIFICADO y no puede modificarse.';
                if ($request->expectsJson()) {
                    return response()->json([
                        'verified' => true,
                        'status' => Order::STATUS_VERIFICADO,
                        'message' => $msg,
                    ], 422);
                }

                return redirect()->route('compras.orders.show', $order)->with('info', $msg);
            }

            $code = trim((string) $request->validated('transaction_code'));

            /** @var PaymentVerificationRequest|null $verificationRequest */
            $verificationRequest = null;

            DB::transaction(function () use ($request, $order, $code, &$verificationRequest): void {
                /** @var Order $lockedOrder */
                $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

                if ($lockedOrder->isPaid()) {
                    return;
                }

                // Cerrar solicitudes previas que hubieran quedado pendientes en este mismo pedido
                PaymentVerificationRequest::query()
                    ->where('order_id', $lockedOrder->id)
                    ->where('status', PaymentVerificationRequest::STATUS_PENDIENTE)
                    ->update([
                        'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
                        'failure_reason' => 'Reemplazada por un nuevo intento de verificación del usuario.',
                        'checked_at' => now(),
                    ]);

                $attemptNumber = PaymentVerificationRequest::query()
                    ->where('order_id', $lockedOrder->id)
                    ->count() + 1;

                $lockedOrder->update([
                    'status' => Order::STATUS_VERIFICANDO,
                    'submitted_transaction_code' => $code,
                    'verification_notes' => 'Verificando transacción directamente contra Binance Pay...',
                ]);

                $verificationRequest = PaymentVerificationRequest::query()->create([
                    'order_id' => $lockedOrder->id,
                    'user_id' => $request->user()->id,
                    'submitted_code' => $code,
                    'attempt_number' => $attemptNumber,
                    'status' => PaymentVerificationRequest::STATUS_PENDIENTE,
                ]);
            });

            if (! $verificationRequest) {
                $msg = 'Este pedido ya se encuentra VERIFICADO.';
                if ($request->expectsJson()) {
                    return response()->json([
                        'verified' => true,
                        'status' => Order::STATUS_VERIFICADO,
                        'message' => $msg,
                    ], 422);
                }

                return redirect()->route('compras.orders.show', $order)->with('info', $msg);
            }

            SystemLog::record(
                'submit_payment_verification',
                'shop',
                "Solicitud #{$verificationRequest->attempt_number} enviada para pedido {$order->order_number} con código {$code}.",
                $request
            );

            $connection = BinanceConnection::query()
                ->where('enabled', true)
                ->orderBy('id')
                ->get()
                ->first(fn (BinanceConnection $c) => $c->hasModuleEnabled('pay'));

            if (! $connection) {
                $connMsg = 'No hay una conexión Binance Pay activa en este momento.';
                $order->update([
                    'status' => Order::STATUS_PENDIENTE_VERIFICACION,
                    'verification_notes' => $connMsg,
                ]);
                $verificationRequest->update([
                    'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
                    'verification_outcome' => PaymentVerificationRequest::OUTCOME_API_ERROR,
                    'failure_reason' => $connMsg,
                    'checked_at' => now(),
                ]);

                if ($request->expectsJson()) {
                    return response()->json([
                        'verified' => false,
                        'outcome' => PaymentVerificationRequest::OUTCOME_API_ERROR,
                        'connection_error' => true,
                        'status' => Order::STATUS_PENDIENTE_VERIFICACION,
                        'order_number' => $order->order_number,
                        'message' => 'No fue posible verificar el pago',
                        'detail_url' => route('compras.orders.show', $order),
                        'status_url' => route('compras.orders.status', $order),
                    ]);
                }

                return redirect()->route('compras.orders.show', $order)->with('error', 'No fue posible verificar el pago');
            }

            // Consultar en vivo Binance Pay desde la creación del pedido (-5 min de margen) hasta ahora,
            // evitando confirmar compras nuevas con registros antiguos previos al pedido.
            $syncStart = $order->created_at
                ? $order->created_at->copy()->subMinutes(5)
                : now()->subMinutes(15);
            $minStart = now()->subDays(89);
            if ($syncStart->lt($minStart)) {
                $syncStart = $minStart;
            }

            // Ejecutar el mismo servicio real usado por el botón "Sincronizar desde Binance"
            $syncLog = $this->binanceSyncService->syncModule($connection, 'pay', $syncStart, now(), 15, $order->id);

            if ($syncLog->status !== SyncLog::STATUS_SUCCESS) {
                $apiDetail = $syncLog->error_message ?: 'Error temporal de comunicación con Binance Pay.';
                $order->update([
                    'status' => Order::STATUS_PENDIENTE_VERIFICACION,
                    'verification_notes' => $apiDetail,
                ]);
                $verificationRequest->update([
                    'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
                    'verification_outcome' => PaymentVerificationRequest::OUTCOME_API_ERROR,
                    'failure_reason' => $apiDetail,
                    'checked_at' => now(),
                ]);

                if ($request->expectsJson()) {
                    return response()->json([
                        'verified' => false,
                        'outcome' => PaymentVerificationRequest::OUTCOME_API_ERROR,
                        'connection_error' => true,
                        'status' => Order::STATUS_PENDIENTE_VERIFICACION,
                        'order_number' => $order->order_number,
                        'message' => 'No fue posible verificar el pago',
                        'detail_url' => route('compras.orders.show', $order),
                        'status_url' => route('compras.orders.status', $order),
                    ]);
                }

                return redirect()->route('compras.orders.show', $order)->with('error', 'No fue posible verificar el pago');
            }

            $freshRequest = $verificationRequest->fresh();
            if ($freshRequest && $freshRequest->status === PaymentVerificationRequest::STATUS_PENDIENTE) {
                $this->verificationService->verifyRequestById($freshRequest->id, $syncLog->liveExternalIds);
                $freshRequest = $verificationRequest->fresh();
            }

            $freshOrder = $order->fresh();
            $outcome = $freshRequest?->verification_outcome ?? ($freshOrder && $freshOrder->isPaid()
                ? PaymentVerificationRequest::OUTCOME_VERIFIED
                : PaymentVerificationRequest::OUTCOME_MISMATCH);
            $isVerified = $freshOrder && $freshOrder->isPaid();

            $responseMsg = match ($outcome) {
                PaymentVerificationRequest::OUTCOME_VERIFIED => '¡Pago exitoso y verificado!',
                PaymentVerificationRequest::OUTCOME_NO_PAYMENTS => 'No se recibió ningún pago',
                PaymentVerificationRequest::OUTCOME_API_ERROR => 'No fue posible verificar el pago',
                default => 'Error en la verificación',
            };

            if ($request->expectsJson()) {
                return response()->json([
                    'verified' => $isVerified,
                    'outcome' => $outcome,
                    'connection_error' => $outcome === PaymentVerificationRequest::OUTCOME_API_ERROR,
                    'status' => $freshOrder?->status ?? Order::STATUS_PENDIENTE_VERIFICACION,
                    'order_number' => $freshOrder?->order_number ?? $order->order_number,
                    'verified_at' => $freshOrder?->verified_at?->format('Y-m-d H:i:s'),
                    'message' => $responseMsg,
                    'detail_url' => route('compras.orders.show', $order),
                    'status_url' => route('compras.orders.status', $order),
                ]);
            }

            return redirect()
                ->route('compras.orders.show', $order)
                ->with($isVerified ? 'success' : 'error', $responseMsg);
        } finally {
            $orderLock->release();
        }
    }

    public function orderStatus(Request $request, Order $order): JsonResponse
    {
        if ((int) $order->user_id !== (int) $request->user()->id) {
            abort(403, 'No tienes permiso para consultar pedidos de otros usuarios.');
        }

        $order->load('latestVerificationRequest');
        $outcome = $order->latestVerificationRequest?->verification_outcome;

        return response()->json([
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'outcome' => $outcome,
            'is_paid' => $order->isPaid(),
            'submitted_transaction_code' => $order->submitted_transaction_code,
            'verified_at' => $order->verified_at?->format('Y-m-d H:i:s'),
            'message' => match ($outcome) {
                PaymentVerificationRequest::OUTCOME_VERIFIED => '¡Pago exitoso y verificado!',
                PaymentVerificationRequest::OUTCOME_NO_PAYMENTS => 'No se recibió ningún pago',
                PaymentVerificationRequest::OUTCOME_API_ERROR => 'No fue posible verificar el pago',
                default => 'Error en la verificación',
            },
            'detail_url' => route('compras.orders.show', $order),
        ]);
    }

    public function myOrders(Request $request): View
    {
        $orders = Order::query()
            ->forUser($request->user()->id)
            ->with(['items', 'latestVerificationRequest'])
            ->when($request->input('status'), fn ($q, $st) => $q->where('status', $st))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('shop.orders.index', [
            'orders' => $orders,
        ]);
    }

    public function showMyOrder(Request $request, Order $order): View
    {
        if ((int) $order->user_id !== (int) $request->user()->id) {
            abort(403, 'No tienes permiso para consultar pedidos de otros usuarios.');
        }

        $order->load(['items.product', 'verificationRequests', 'payTransaction.payOrder']);
        $paymentSetting = PaymentSetting::current();

        return view('shop.orders.show', [
            'order' => $order,
            'paymentSetting' => $paymentSetting,
        ]);
    }

    public function productImage(Product $product): StreamedResponse
    {
        if (empty($product->image_path) || ! Storage::disk('public')->exists($product->image_path)) {
            abort(404);
        }

        return Storage::disk('public')->response($product->image_path);
    }

    public function payQrImage(): StreamedResponse
    {
        $setting = PaymentSetting::current();

        if (! $setting || ! $setting->hasQrImage()) {
            abort(404);
        }

        return Storage::disk('public')->response($setting->qr_image_path);
    }
}
