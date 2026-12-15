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
use App\Services\Binance\BinanceInternalTransferService;
use App\Services\Binance\BinanceSyncService;
use App\Services\Ocr\BinanceReceiptOcrService;
use App\Services\Ocr\BinanceReceiptParser;
use App\Services\Shop\CartService;
use App\Services\Shop\OrderPaymentVerificationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ShopController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly BinanceSyncService $binanceSyncService,
        private readonly OrderPaymentVerificationService $verificationService,
        private readonly BinanceReceiptOcrService $ocrService,
        private readonly BinanceReceiptParser $receiptParser,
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
        $cartSellerId = $this->resolveSingleSellerIdFromItems($cart['items']);
        $paymentSetting = $this->resolvePaymentSettingForSeller($cartSellerId);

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

        if (! ($product->is_available ?? true)) {
            return redirect()
                ->route('compras.index')
                ->with('error', "El producto «{$product->name}» está temporalmente agotado.");
        }

        // Impedir mezclar productos de diferentes administradores vendedores en un mismo pedido
        $cartSummary = $this->cartService->summary();
        if (! empty($cartSummary['items'])) {
            $incomingSellerId = $product->resolveSellerId();
            foreach ($cartSummary['items'] as $item) {
                $existingSellerId = $item['product']->resolveSellerId();
                if ($existingSellerId !== null && $incomingSellerId !== null && $existingSellerId !== $incomingSellerId) {
                    return redirect()
                        ->route('compras.index')
                        ->with('error', 'Tu carrito ya contiene productos de otro vendedor. Finaliza o vacía el pedido actual antes de agregar productos de otro vendedor.');
                }
            }
        }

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

        $sellerIds = collect($summary['items'])
            ->map(fn (array $row) => $row['product']->resolveSellerId())
            ->filter()
            ->unique()
            ->values();

        if ($sellerIds->count() > 1) {
            $mixedMsg = 'Tu carrito mezcla productos de distintos vendedores. Por favor realiza compras separadas por vendedor.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $mixedMsg], 422);
            }

            return redirect()->route('compras.index')->with('error', $mixedMsg);
        }

        $sellerId = $sellerIds->first();
        $paymentSetting = $this->resolvePaymentSettingForSeller($sellerId);

        if ($paymentSetting && ! $paymentSetting->is_active) {
            $message = 'El método de pago Binance se encuentra deshabilitado temporalmente.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 422);
            }

            return redirect()->route('compras.index')->with('error', $message);
        }

        // NO crear el pedido aún: solo preparar la sesión previa para el modal de pago.
        // El pedido se registrará únicamente cuando el cliente suba el comprobante y pulse Verificar.
        $checkoutToken = (string) Str::uuid();
        Session::put('shop_checkout_session', [
            'token' => $checkoutToken,
            'started_at' => now()->toIso8601String(),
            'seller_id' => $sellerId,
        ]);

        $displayPayId = $paymentSetting?->binance_pay_id ?: $paymentSetting?->binance_uid;

        if ($request->expectsJson()) {
            return response()->json([
                'order' => [
                    'id' => null,
                    'order_number' => 'Por confirmar al verificar',
                    'checkout_token' => $checkoutToken,
                    'total_usdt' => rtrim(rtrim((string) $summary['total_usdt'], '0'), '.') ?: '0',
                    'total_usdt_raw' => $summary['total_usdt'],
                    'status' => 'SIN REGISTRAR',
                    'submit_url' => route('compras.checkout.verify'),
                    'status_url' => null,
                    'detail_url' => null,
                    'items' => collect($summary['items'])->map(fn (array $row) => [
                        'product_name' => $row['product']->name,
                        'quantity' => $row['quantity'],
                        'unit_price_usdt' => rtrim(rtrim((string) $row['unit_price'], '0'), '.') ?: '0',
                        'subtotal_usdt' => rtrim(rtrim((string) $row['subtotal'], '0'), '.') ?: '0',
                    ])->values()->all(),
                ],
                'payment_config' => [
                    'has_qr' => (bool) $paymentSetting?->hasQrImage(),
                    'qr_url' => $paymentSetting?->hasQrImage()
                        ? route('compras.qr-image', ['v' => $paymentSetting->updated_at?->timestamp ?? 1])
                        : null,
                    'has_pay_id' => ! empty($displayPayId),
                    'binance_pay_id' => $displayPayId,
                    'binance_uid' => $paymentSetting?->binance_uid,
                    'instructions' => $paymentSetting?->instructions,
                ],
            ]);
        }

        return redirect()
            ->route('compras.index')
            ->with('info', 'Revisa los datos de pago, realiza la transferencia y sube la captura del comprobante para confirmar tu pedido.');
    }

    public function verifyCheckoutReceipt(SubmitPaymentCodeRequest $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $file = $request->file('receipt_image');
        $realPath = $file?->getRealPath();
        $imageInfo = ($realPath && is_file($realPath)) ? @getimagesize($realPath) : false;

        if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
            $invalidImgMsg = 'El archivo seleccionado no es una imagen válida o está dañado.';
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $invalidImgMsg,
                    'errors' => ['receipt_image' => [$invalidImgMsg]],
                ], 422);
            }

            return redirect()->route('compras.index')->withErrors(['receipt_image' => $invalidImgMsg]);
        }

        $checkoutLock = Cache::lock("shop_checkout_verify_{$user->id}", 45);
        if (! $checkoutLock->get()) {
            $busyMsg = 'Ya hay una verificación en proceso para tu compra. Espera un momento.';
            if ($request->expectsJson()) {
                return response()->json([
                    'verified' => false,
                    'busy' => true,
                    'message' => $busyMsg,
                ], 409);
            }

            return redirect()->route('compras.index')->with('info', $busyMsg);
        }

        try {
            $sessionCheckout = Session::get('shop_checkout_session', []);
            $checkoutToken = trim((string) ($request->input('checkout_token') ?: ($sessionCheckout['token'] ?? '')));
            $windowAnchor = null;
            if (! empty($sessionCheckout['started_at'])) {
                try {
                    $parsedStart = Carbon::parse((string) $sessionCheckout['started_at']);
                    $minAllowed = now()->subMinutes(60);
                    $windowAnchor = $parsedStart->lt($minAllowed) ? $minAllowed : $parsedStart;
                } catch (Throwable) {
                    $windowAnchor = null;
                }
            }

            $existingOrder = null;
            if ($checkoutToken !== '') {
                $mappedOrderId = Session::get("shop_checkout_orders.{$checkoutToken}");
                if ($mappedOrderId) {
                    $existingOrder = Order::query()
                        ->whereKey((int) $mappedOrderId)
                        ->where('user_id', $user->id)
                        ->first();
                }
            }

            if ($existingOrder) {
                $existingOrderLock = Cache::lock("order_verify_{$existingOrder->id}", 45);
                if (! $existingOrderLock->get()) {
                    $busyMsg = 'Ya hay una verificación en proceso para este pedido. Espera un momento.';
                    if ($request->expectsJson()) {
                        $freshBusy = $existingOrder->fresh() ?? $existingOrder;
                        return $this->verificationJsonResponse($freshBusy, [
                            'verified' => false,
                            'busy' => true,
                            'status' => $freshBusy->status,
                            'message' => $busyMsg,
                        ], 409);
                    }

                    return redirect()->route('compras.orders.show', $existingOrder)->with('info', $busyMsg);
                }

                try {
                    return $this->processReceiptVerificationForOrder($request, $existingOrder, $windowAnchor);
                } finally {
                    $existingOrderLock->release();
                }
            }

            $summary = $this->cartService->summary();
            if (empty($summary['items']) || bccomp($summary['total_usdt'], '0', 8) <= 0) {
                $emptyMsg = 'Tu carrito está vacío. Agrega al menos un producto antes de verificar tu compra.';
                if ($request->expectsJson()) {
                    return response()->json(['message' => $emptyMsg], 422);
                }

                return redirect()->route('compras.index')->with('error', $emptyMsg);
            }

            $sellerIds = collect($summary['items'])
                ->map(fn (array $row) => $row['product']->resolveSellerId())
                ->filter()
                ->unique()
                ->values();

            if ($sellerIds->count() > 1) {
                $mixedMsg = 'Tu carrito mezcla productos de distintos vendedores. Por favor realiza compras separadas por vendedor.';
                if ($request->expectsJson()) {
                    return response()->json(['message' => $mixedMsg], 422);
                }

                return redirect()->route('compras.index')->with('error', $mixedMsg);
            }

            $sellerId = $sellerIds->first();
            $paymentSetting = $this->resolvePaymentSettingForSeller($sellerId);
            if ($paymentSetting && ! $paymentSetting->is_active) {
                $disabledMsg = 'El método de pago Binance se encuentra deshabilitado temporalmente.';
                if ($request->expectsJson()) {
                    return response()->json(['message' => $disabledMsg], 422);
                }

                return redirect()->route('compras.index')->with('error', $disabledMsg);
            }

            $sellerConnection = $this->resolveSellerConnection($sellerId);

            // Momento exacto de creación del pedido: únicamente al subir comprobante y pulsar Verificar
            $order = DB::transaction(function () use ($user, $summary, $sellerId, $sellerConnection): Order {
                $order = Order::query()->create([
                    'order_number' => 'ORD-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4)),
                    'user_id' => $user->id,
                    'seller_id' => $sellerId,
                    'binance_connection_id' => $sellerConnection?->id,
                    'total_usdt' => $summary['total_usdt'],
                    'currency' => 'USDT',
                    'status' => Order::STATUS_PENDIENTE_VERIFICACION,
                    'verification_attempts' => 0,
                    'max_verification_attempts' => Order::MAX_VERIFICATION_ATTEMPTS,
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

            if ($checkoutToken !== '') {
                Session::put("shop_checkout_orders.{$checkoutToken}", $order->id);
            }

            SystemLog::record(
                'create_order',
                'shop',
                "Pedido registrado {$order->order_number} al enviar comprobante por ".number_format((float) $order->total_usdt, 2).' USDT.',
                $request
            );

            return $this->processReceiptVerificationForOrder($request, $order, $windowAnchor);
        } finally {
            $checkoutLock->release();
        }
    }

    public function submitVerification(SubmitPaymentCodeRequest $request, Order $order): JsonResponse|RedirectResponse
    {
        if ((int) $order->user_id !== (int) $request->user()->id) {
            abort(403, 'No tienes permiso para operar sobre un pedido de otro usuario.');
        }

        $orderLock = Cache::lock("order_verify_{$order->id}", 45);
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
            return $this->processReceiptVerificationForOrder($request, $order);
        } finally {
            $orderLock->release();
        }
    }

    private function processReceiptVerificationForOrder(
        SubmitPaymentCodeRequest $request,
        Order $order,
        ?Carbon $windowAnchor = null
    ): JsonResponse|RedirectResponse {
        $freshState = $order->fresh();
        if ($freshState && $freshState->isPaid()) {
            return $this->alreadyPaidResponse($request, $freshState);
        }

        if ($freshState && $freshState->hasExhaustedVerificationAttempts()) {
            return $this->attemptsExhaustedResponse($request, $freshState);
        }

        $file = $request->file('receipt_image');
        $realPath = $file?->getRealPath();
        $imageInfo = ($realPath && is_file($realPath)) ? @getimagesize($realPath) : false;
        if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
            $invalidImgMsg = 'El archivo seleccionado no es una imagen válida o está dañado.';
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $invalidImgMsg,
                    'errors' => ['receipt_image' => [$invalidImgMsg]],
                ], 422);
            }

            return redirect()->route('compras.orders.show', $order)->withErrors(['receipt_image' => $invalidImgMsg]);
        }

        // Reserva atómica en base de datos con bloqueo de fila (SELECT ... FOR UPDATE)
        // para impedir que solicitudes simultáneas superen el máximo de 3 intentos.
        $reservation = DB::transaction(function () use ($order): array {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->isPaid()) {
                return ['state' => 'already_paid', 'order' => $lockedOrder];
            }

            $maxAttempts = $lockedOrder->maxVerificationAttempts();
            $currentAttempts = $lockedOrder->verificationAttemptsUsed();

            if ($currentAttempts >= $maxAttempts) {
                return ['state' => 'exhausted', 'order' => $lockedOrder];
            }

            $nextAttempt = $currentAttempts + 1;
            $lockedOrder->update([
                'verification_attempts' => $nextAttempt,
                'max_verification_attempts' => $maxAttempts,
                'status' => Order::STATUS_VERIFICANDO,
                'verification_notes' => 'Verificando comprobante OCR directamente contra Binance...',
            ]);

            return [
                'state' => 'reserved',
                'attempt_number' => $nextAttempt,
                'max_attempts' => $maxAttempts,
                'order' => $lockedOrder->fresh(),
            ];
        });

        if ($reservation['state'] === 'already_paid') {
            return $this->alreadyPaidResponse($request, $reservation['order']);
        }

        if ($reservation['state'] === 'exhausted') {
            return $this->attemptsExhaustedResponse($request, $reservation['order']);
        }

        $attemptNumber = (int) $reservation['attempt_number'];
        $maxAttempts = (int) $reservation['max_attempts'];
        $order = $reservation['order'];

        try {
            // Almacenar la captura original en disco PRIVADO vinculada únicamente a esta solicitud de verificación
            $extension = strtolower($file->getClientOriginalExtension() ?: 'png');
            $storedFilename = "receipt_order_{$order->id}_" . now()->format('YmdHis') . '_' . Str::random(10) . ".{$extension}";
            $receiptPath = $file->storeAs("order-receipts/order-{$order->id}", $storedFilename, 'local');
            $absoluteReceiptPath = Storage::disk('local')->path($receiptPath);
            $originalName = mb_substr((string) $file->getClientOriginalName(), 0, 240);

            $ocrRawText = '';
            $ocrFields = [];
            $ocrOrderId = '';
            $ocrExceptionMessage = null;

            try {
                $analysis = $this->ocrService->analyze($absoluteReceiptPath);
                $ocrRawText = (string) ($analysis['raw_text'] ?? '');
                $rawFields = is_array($analysis['fields'] ?? null) ? $analysis['fields'] : [];
                $amountMeta = $this->receiptParser->extractAmountAndCurrency($rawFields);
                $ocrFields = array_merge($rawFields, $amountMeta);
                $ocrOrderId = trim((string) ($rawFields['order_id'] ?? ''));
            } catch (Throwable $e) {
                $ocrExceptionMessage = $e->getMessage();
            }

            $orderIdMissing = $ocrExceptionMessage !== null
                || $ocrOrderId === ''
                || $ocrOrderId === BinanceReceiptParser::NOT_IDENTIFIED;

            if ($orderIdMissing) {
                $reason = $ocrExceptionMessage
                    ? 'Error OCR procesando la captura: ' . mb_substr($ocrExceptionMessage, 0, 500)
                    : 'El OCR no logró identificar un ID de orden legible en el comprobante.';

                DB::transaction(function () use ($request, $order, $receiptPath, $originalName, $ocrRawText, $ocrFields, $reason, $attemptNumber): void {
                    /** @var Order $lockedOrder */
                    $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                    if ($lockedOrder->isPaid()) {
                        return;
                    }

                    PaymentVerificationRequest::query()->create([
                        'order_id' => $lockedOrder->id,
                        'user_id' => $request->user()->id,
                        'submitted_code' => null,
                        'receipt_image_path' => $receiptPath,
                        'receipt_original_name' => $originalName,
                        'ocr_raw_text' => $ocrRawText,
                        'ocr_extracted_data' => $ocrFields ?: null,
                        'ocr_order_id' => null,
                        'ocr_comparison_result' => 'unidentified',
                        'attempt_number' => $attemptNumber,
                        'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
                        'verification_outcome' => PaymentVerificationRequest::OUTCOME_UNIDENTIFIED,
                        'failure_reason' => $reason,
                        'checked_at' => now(),
                    ]);

                    $lockedOrder->update([
                        'status' => Order::STATUS_PENDIENTE_VERIFICACION,
                        'verification_notes' => $reason,
                    ]);
                });

                $freshOrder = $order->fresh() ?? $order;
                $outcomeMsg = OrderPaymentVerificationService::customerMessageForOutcome(PaymentVerificationRequest::OUTCOME_UNIDENTIFIED);
                $attemptMsg = OrderPaymentVerificationService::customerAttemptMessage($attemptNumber, $maxAttempts);

                if ($request->expectsJson()) {
                    return $this->verificationJsonResponse($freshOrder, [
                        'verified' => false,
                        'outcome' => PaymentVerificationRequest::OUTCOME_UNIDENTIFIED,
                        'connection_error' => false,
                        'status' => $freshOrder->status,
                        'message' => $attemptMsg,
                        'outcome_message' => $outcomeMsg,
                    ]);
                }

                return redirect()->route('compras.orders.show', $freshOrder)->with('error', $attemptMsg);
            }

            /** @var PaymentVerificationRequest|null $verificationRequest */
            $verificationRequest = null;

            DB::transaction(function () use ($request, $order, $ocrOrderId, $receiptPath, $originalName, $ocrRawText, $ocrFields, $attemptNumber, &$verificationRequest): void {
                /** @var Order $lockedOrder */
                $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

                if ($lockedOrder->isPaid()) {
                    return;
                }

                PaymentVerificationRequest::query()
                    ->where('order_id', $lockedOrder->id)
                    ->where('status', PaymentVerificationRequest::STATUS_PENDIENTE)
                    ->update([
                        'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
                        'failure_reason' => 'Reemplazada por un nuevo comprobante enviado por el usuario.',
                        'checked_at' => now(),
                    ]);

                $lockedOrder->update([
                    'status' => Order::STATUS_VERIFICANDO,
                    'submitted_transaction_code' => $ocrOrderId,
                    'verification_notes' => 'Verificando comprobante OCR directamente contra Binance...',
                ]);

                $verificationRequest = PaymentVerificationRequest::query()->create([
                    'order_id' => $lockedOrder->id,
                    'user_id' => $request->user()->id,
                    'submitted_code' => $ocrOrderId,
                    'receipt_image_path' => $receiptPath,
                    'receipt_original_name' => $originalName,
                    'ocr_raw_text' => $ocrRawText,
                    'ocr_extracted_data' => $ocrFields,
                    'ocr_order_id' => $ocrOrderId,
                    'attempt_number' => $attemptNumber,
                    'status' => PaymentVerificationRequest::STATUS_PENDIENTE,
                ]);
            });

            $order->refresh();

            if (! $verificationRequest) {
                return $this->alreadyPaidResponse($request, $order);
            }

            SystemLog::record(
                'submit_payment_verification',
                'shop',
                "Solicitud OCR #{$verificationRequest->attempt_number} enviada para pedido {$order->order_number} (Order ID detectado: {$ocrOrderId}).",
                $request
            );

            // Resolver estrictamente la conexión Binance perteneciente al administrador vendedor del pedido
            $sellerId = $order->resolveSellerId();
            $connection = $this->resolveSellerConnection($sellerId, $order->binance_connection_id);

            if (! $connection || ! $connection->hasModuleEnabled('pay')) {
                $connMsg = 'No hay una conexión Binance activa configurada para el vendedor de este producto.';
                $order->update([
                    'status' => Order::STATUS_PENDIENTE_VERIFICACION,
                    'verification_notes' => $connMsg,
                ]);
                $verificationRequest->update([
                    'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
                    'verification_outcome' => PaymentVerificationRequest::OUTCOME_API_ERROR,
                    'ocr_comparison_result' => 'api_error',
                    'failure_reason' => $connMsg,
                    'checked_at' => now(),
                ]);

                $freshOrder = $order->fresh() ?? $order;
                $outcomeMsg = OrderPaymentVerificationService::customerMessageForOutcome(PaymentVerificationRequest::OUTCOME_API_ERROR);
                $attemptMsg = OrderPaymentVerificationService::customerAttemptMessage($attemptNumber, $maxAttempts);

                if ($request->expectsJson()) {
                    return $this->verificationJsonResponse($freshOrder, [
                        'verified' => false,
                        'outcome' => PaymentVerificationRequest::OUTCOME_API_ERROR,
                        'connection_error' => true,
                        'status' => $freshOrder->status,
                        'message' => $attemptMsg,
                        'outcome_message' => $outcomeMsg,
                    ]);
                }

                return redirect()->route('compras.orders.show', $freshOrder)->with('error', $attemptMsg);
            }

            // Consultar en vivo Binance considerando el inicio del intento de pago o hasta 30 min previos al pedido
            $syncStart = $windowAnchor
                ? $windowAnchor->copy()->subMinutes(5)
                : ($order->created_at ? $order->created_at->copy()->subMinutes(30) : now()->subMinutes(30));
            $minStart = now()->subDays(89);
            if ($syncStart->lt($minStart)) {
                $syncStart = $minStart;
            }

            $consultedSource = 'GET /sapi/v1/pay/transactions';
            $syncLog = $this->binanceSyncService->syncModule($connection, 'pay', $syncStart, now(), 15, $order->id);

            if ($syncLog->status !== SyncLog::STATUS_SUCCESS) {
                $apiDetail = $syncLog->error_message ?: 'Error temporal de comunicación con Binance.';
                $order->update([
                    'status' => Order::STATUS_PENDIENTE_VERIFICACION,
                    'verification_notes' => $apiDetail,
                ]);
                $verificationRequest->update([
                    'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
                    'verification_outcome' => PaymentVerificationRequest::OUTCOME_API_ERROR,
                    'ocr_comparison_result' => 'api_error',
                    'binance_source' => $consultedSource,
                    'failure_reason' => $apiDetail,
                    'checked_at' => now(),
                ]);

                $freshOrder = $order->fresh() ?? $order;
                $outcomeMsg = OrderPaymentVerificationService::customerMessageForOutcome(PaymentVerificationRequest::OUTCOME_API_ERROR);
                $attemptMsg = OrderPaymentVerificationService::customerAttemptMessage($attemptNumber, $maxAttempts);

                if ($request->expectsJson()) {
                    return $this->verificationJsonResponse($freshOrder, [
                        'verified' => false,
                        'outcome' => PaymentVerificationRequest::OUTCOME_API_ERROR,
                        'connection_error' => true,
                        'status' => $freshOrder->status,
                        'message' => $attemptMsg,
                        'outcome_message' => $outcomeMsg,
                    ]);
                }

                return redirect()->route('compras.orders.show', $freshOrder)->with('error', $attemptMsg);
            }

            // Consultar también depósitos internos (/sapi/v1/capital/deposit/hisrec) si está habilitado
            // únicamente para auditoría/diagnóstico cuando Pay no encontró coincidencia (sin inventar equivalencias).
            $freshAfterPay = $verificationRequest->fresh();
            if ($freshAfterPay
                && $freshAfterPay->verification_outcome === PaymentVerificationRequest::OUTCOME_NO_PAYMENTS
                && $connection->hasModuleEnabled(BinanceInternalTransferService::SYNC_MODULE)
                && $connection->hasCredentials()) {
                $internalLog = $this->binanceSyncService->syncModule(
                    $connection,
                    BinanceInternalTransferService::SYNC_MODULE,
                    $syncStart,
                    now(),
                    10,
                    $order->id
                );
                if ($internalLog->status === SyncLog::STATUS_SUCCESS) {
                    $consultedSource .= ' + GET /sapi/v1/capital/deposit/hisrec';
                    $freshAfterPay->update(['binance_source' => $consultedSource]);
                }
            }

            $freshRequest = $verificationRequest->fresh();
            if ($freshRequest && $freshRequest->status === PaymentVerificationRequest::STATUS_PENDIENTE) {
                $this->verificationService->verifyRequestById($freshRequest->id, $syncLog->liveExternalIds, $connection->id, $consultedSource);
                $freshRequest = $verificationRequest->fresh();
            }

            $freshOrder = $order->fresh() ?? $order;
            $outcome = $freshRequest?->verification_outcome ?? ($freshOrder->isPaid()
                ? PaymentVerificationRequest::OUTCOME_VERIFIED
                : PaymentVerificationRequest::OUTCOME_MISMATCH);
            $isVerified = $freshOrder->isPaid();
            $outcomeMsg = OrderPaymentVerificationService::customerMessageForOutcome($outcome);
            $responseMsg = $isVerified
                ? $outcomeMsg
                : OrderPaymentVerificationService::customerAttemptMessage(
                    $freshOrder->verificationAttemptsUsed(),
                    $freshOrder->maxVerificationAttempts()
                );

            if ($request->expectsJson()) {
                return $this->verificationJsonResponse($freshOrder, [
                    'verified' => $isVerified,
                    'outcome' => $outcome,
                    'connection_error' => $outcome === PaymentVerificationRequest::OUTCOME_API_ERROR,
                    'status' => $freshOrder->status,
                    'verified_at' => $freshOrder->verified_at?->format('Y-m-d H:i:s'),
                    'message' => $responseMsg,
                    'outcome_message' => $outcomeMsg,
                ]);
            }

            return redirect()
                ->route('compras.orders.show', $freshOrder)
                ->with($isVerified ? 'success' : 'error', $responseMsg);
        } catch (Throwable $e) {
            $current = $order->fresh();
            if ($current && $current->status === Order::STATUS_VERIFICANDO) {
                $current->update([
                    'status' => Order::STATUS_PENDIENTE_VERIFICACION,
                    'verification_notes' => 'Error inesperado durante la verificación del comprobante.',
                ]);
            }

            throw $e;
        }
    }

    private function alreadyPaidResponse(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        $msg = 'Este pedido ya se encuentra VERIFICADO y no puede modificarse.';
        if ($request->expectsJson()) {
            return $this->verificationJsonResponse($order, [
                'verified' => true,
                'status' => $order->status,
                'message' => $msg,
            ], 422);
        }

        return redirect()->route('compras.orders.show', $order)->with('info', $msg);
    }

    private function attemptsExhaustedResponse(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        $msg = OrderPaymentVerificationService::customerAttemptMessage(
            $order->verificationAttemptsUsed(),
            $order->maxVerificationAttempts()
        );

        if ($request->expectsJson()) {
            return $this->verificationJsonResponse($order, [
                'verified' => false,
                'status' => $order->status,
                'message' => $msg,
            ], 422);
        }

        return redirect()->route('compras.orders.show', $order)->with('error', $msg);
    }

    /**
     * @return array{attempts_used: int, max_attempts: int, attempts_remaining: int, attempts_exhausted: bool}
     */
    private function attemptMetaForOrder(Order $order): array
    {
        return [
            'attempts_used' => $order->verificationAttemptsUsed(),
            'max_attempts' => $order->maxVerificationAttempts(),
            'attempts_remaining' => $order->remainingVerificationAttempts(),
            'attempts_exhausted' => $order->hasExhaustedVerificationAttempts(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function verificationJsonResponse(Order $order, array $payload, int $status = 200): JsonResponse
    {
        return response()->json(array_merge([
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'submit_url' => route('compras.orders.verify', $order),
            'detail_url' => route('compras.orders.show', $order),
            'status_url' => route('compras.orders.status', $order),
        ], $this->attemptMetaForOrder($order), $payload), $status);
    }

    public function orderStatus(Request $request, Order $order): JsonResponse
    {
        if ((int) $order->user_id !== (int) $request->user()->id) {
            abort(403, 'No tienes permiso para consultar pedidos de otros usuarios.');
        }

        $order->load('latestVerificationRequest');
        $outcome = $order->latestVerificationRequest?->verification_outcome;
        $outcomeMsg = OrderPaymentVerificationService::customerMessageForOutcome($outcome);
        $message = ($order->isPaid() || $order->verificationAttemptsUsed() === 0)
            ? $outcomeMsg
            : OrderPaymentVerificationService::customerAttemptMessage(
                $order->verificationAttemptsUsed(),
                $order->maxVerificationAttempts()
            );

        return response()->json(array_merge([
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'outcome' => $outcome,
            'is_paid' => $order->isPaid(),
            'submitted_transaction_code' => $order->submitted_transaction_code,
            'verified_at' => $order->verified_at?->format('Y-m-d H:i:s'),
            'message' => $message,
            'outcome_message' => $outcomeMsg,
            'detail_url' => route('compras.orders.show', $order),
        ], $this->attemptMetaForOrder($order)));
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
        $paymentSetting = $this->resolvePaymentSettingForSeller($order->resolveSellerId());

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

    public function payQrImage(Request $request): StreamedResponse
    {
        $sellerId = null;

        if ($request->filled('order')) {
            $order = Order::query()
                ->whereKey((int) $request->query('order'))
                ->where('user_id', $request->user()->id)
                ->firstOrFail();
            $sellerId = $order->resolveSellerId();
        } else {
            $cart = $this->cartService->summary();
            $sellerId = $this->resolveSingleSellerIdFromItems($cart['items']);
        }

        $setting = $this->resolvePaymentSettingForSeller($sellerId);

        if (! $setting || ! $setting->hasQrImage()) {
            abort(404);
        }

        return Storage::disk('public')->response($setting->qr_image_path);
    }

    /**
     * @param  array<int, array{product: Product, quantity: int, unit_price: string, subtotal: string}>  $items
     */
    private function resolveSingleSellerIdFromItems(array $items): ?int
    {
        $sellerIds = collect($items)
            ->map(fn (array $row) => $row['product']->resolveSellerId())
            ->filter()
            ->unique()
            ->values();

        return $sellerIds->count() === 1 ? (int) $sellerIds->first() : null;
    }

    private function resolvePaymentSettingForSeller(?int $sellerId): ?PaymentSetting
    {
        if ($sellerId !== null) {
            $sellerSetting = PaymentSetting::forUserId($sellerId);
            if ($sellerSetting) {
                return $sellerSetting;
            }
        }

        return PaymentSetting::current();
    }

    private function resolveSellerConnection(?int $sellerId, ?int $preferredConnectionId = null): ?BinanceConnection
    {
        if ($preferredConnectionId !== null) {
            $preferred = BinanceConnection::query()
                ->whereKey($preferredConnectionId)
                ->where('enabled', true)
                ->first();

            if ($preferred && ($sellerId === null || $preferred->user_id === null || (int) $preferred->user_id === (int) $sellerId)) {
                return $preferred;
            }
        }

        if ($sellerId !== null) {
            $sellerConn = BinanceConnection::query()
                ->where('user_id', $sellerId)
                ->where('enabled', true)
                ->orderBy('id')
                ->first();

            if ($sellerConn) {
                return $sellerConn;
            }

            // Si existen múltiples administradores configurados, no caer en la conexión de otro administrador
            if (BinanceConnection::query()->whereNotNull('user_id')->exists()) {
                return null;
            }
        }

        return BinanceConnection::query()
            ->where('enabled', true)
            ->orderBy('id')
            ->get()
            ->first(fn (BinanceConnection $c) => $c->hasModuleEnabled('pay'));
    }
}
