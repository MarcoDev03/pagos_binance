<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BinanceConnection;
use App\Models\BinanceInternalTransfer;
use App\Models\Order;
use App\Models\PaymentVerificationRequest;
use App\Models\PayOrder;
use App\Models\SyncLog;
use App\Models\SystemLog;
use App\Services\Binance\BinanceSyncService;
use App\Services\Shop\OrderPaymentVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminOrderController extends Controller
{
    public function __construct(
        private readonly OrderPaymentVerificationService $verificationService,
        private readonly BinanceSyncService $binanceSyncService,
    ) {}

    public function index(Request $request): View
    {
        return view('admin.orders.index', $this->buildOrdersIndexData($request));
    }

    /**
     * @return array{orders: \Illuminate\Contracts\Pagination\LengthAwarePaginator, counts: array<string, int>}
     */
    public function buildOrdersIndexData(Request $request): array
    {
        $user = $request->user();

        $orders = Order::query()
            ->visibleToAdmin($user)
            ->with(['user', 'items', 'payTransaction.payOrder', 'latestVerificationRequest'])
            ->when($request->input('search'), function ($q, $term) {
                $q->where(fn ($sub) => $sub
                    ->where('order_number', 'like', "%{$term}%")
                    ->orWhere('submitted_transaction_code', 'like', "%{$term}%")
                    ->orWhereHas('user', fn ($uq) => $uq
                        ->where('name', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%")
                    )
                );
            })
            ->when($request->input('status'), fn ($q, $st) => $q->where('status', $st))
            ->when($request->input('date_from'), fn ($q, $from) => $q->where('created_at', '>=', $from.' 00:00:00'))
            ->when($request->input('date_to'), fn ($q, $to) => $q->where('created_at', '<=', $to.' 23:59:59'))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $baseCountQuery = fn () => Order::query()->visibleToAdmin($user);
        $counts = [
            'total' => $baseCountQuery()->count(),
            'pending_payment' => $baseCountQuery()->where('status', Order::STATUS_PENDIENTE_PAGO)->count(),
            'pending_verification' => $baseCountQuery()->where('status', Order::STATUS_PENDIENTE_VERIFICACION)->count(),
            'verifying' => $baseCountQuery()->where('status', Order::STATUS_VERIFICANDO)->count(),
            'paid' => $baseCountQuery()->whereIn('status', [Order::STATUS_VERIFICADO, Order::STATUS_COMPLETADO])->count(),
            'completed' => $baseCountQuery()->where('status', Order::STATUS_COMPLETADO)->count(),
            'rejected' => $baseCountQuery()->where('status', Order::STATUS_RECHAZADO)->count(),
            'cancelled' => $baseCountQuery()->where('status', Order::STATUS_CANCELADO)->count(),
        ];

        return [
            'orders' => $orders,
            'counts' => $counts,
        ];
    }

    public function show(Request $request, Order $order): View
    {
        if (! $order->isVisibleToAdmin($request->user())) {
            abort(403, 'No tienes permiso para ver un pedido perteneciente a otro vendedor.');
        }

        $order->load(['user', 'seller', 'items.product', 'payTransaction.payOrder', 'verificationRequests.matchedTransaction', 'latestVerificationRequest']);

        return view('admin.orders.show', [
            'order' => $order,
        ]);
    }

    public function receiptImage(Request $request, Order $order, PaymentVerificationRequest $verificationRequest): StreamedResponse
    {
        if (! $order->isVisibleToAdmin($request->user())) {
            abort(403, 'No tienes permiso para acceder al comprobante de otro vendedor.');
        }

        if ((int) $verificationRequest->order_id !== (int) $order->id) {
            abort(404);
        }

        if (! $verificationRequest->isApproved() || ! $verificationRequest->hasReceiptImage() || ! Storage::disk('local')->exists($verificationRequest->receipt_image_path)) {
            abort(404);
        }

        return Storage::disk('local')->response($verificationRequest->receipt_image_path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function retryVerification(Request $request, Order $order): RedirectResponse
    {
        if (! $order->isVisibleToAdmin($request->user())) {
            abort(403, 'No tienes permiso para verificar un pedido de otro vendedor.');
        }

        if ($order->isPaid()) {
            return redirect()->route('admin.orders.show', $order)->with('info', 'Este pedido ya está marcado como VERIFICADO.');
        }

        if ($order->isCancelled()) {
            return redirect()->route('admin.orders.show', $order)->with('info', 'Este pedido está CANCELADO y no admite nuevas verificaciones.');
        }

        $pending = PaymentVerificationRequest::query()
            ->where('order_id', $order->id)
            ->where('status', PaymentVerificationRequest::STATUS_PENDIENTE)
            ->latest('id')
            ->first();

        if (! $pending && ! empty($order->submitted_transaction_code)) {
            $latestWithReceipt = $order->verificationRequests()->first();
            $attemptNumber = PaymentVerificationRequest::query()->where('order_id', $order->id)->count() + 1;
            $pending = PaymentVerificationRequest::query()->create([
                'order_id' => $order->id,
                'user_id' => $order->user_id,
                'submitted_code' => $order->submitted_transaction_code,
                'receipt_image_path' => $latestWithReceipt?->receipt_image_path,
                'receipt_original_name' => $latestWithReceipt?->receipt_original_name,
                'ocr_raw_text' => $latestWithReceipt?->ocr_raw_text,
                'ocr_extracted_data' => $latestWithReceipt?->ocr_extracted_data,
                'ocr_order_id' => $latestWithReceipt?->ocr_order_id ?: $order->submitted_transaction_code,
                'attempt_number' => $attemptNumber,
                'status' => PaymentVerificationRequest::STATUS_PENDIENTE,
            ]);
        }

        if (! $pending) {
            return redirect()
                ->route('admin.orders.show', $order)
                ->with('info', 'No hay código o comprobante OCR registrado para verificar en este pedido.');
        }

        $connection = BinanceConnection::resolveForUser($request->user(), false);
        if (! $connection || ! $connection->enabled || ! $connection->hasModuleEnabled('pay')) {
            return redirect()
                ->route('admin.orders.show', $order)
                ->with('error', 'No hay una conexión activa de Binance Pay configurada en tu cuenta para validar el pedido en vivo.');
        }

        $syncStart = $order->created_at
            ? $order->created_at->copy()->subMinutes(5)
            : now()->subMinutes(15);
        $minStart = now()->subDays(89);
        if ($syncStart->lt($minStart)) {
            $syncStart = $minStart;
        }

        $syncLog = $this->binanceSyncService->syncModule($connection, 'pay', $syncStart, now(), 10, $order->id);
        if ($syncLog->status !== SyncLog::STATUS_SUCCESS) {
            return redirect()
                ->route('admin.orders.show', $order)
                ->with('error', 'No se pudo sincronizar con Binance en este momento: ' . ($syncLog->error_message ?: 'error desconocido.'));
        }

        $freshPending = $pending->fresh();
        $result = ($freshPending && $freshPending->status === PaymentVerificationRequest::STATUS_PENDIENTE)
            ? $this->verificationService->verifyRequestById(
                $freshPending->id,
                $syncLog->liveExternalIds,
                $connection->id,
                'GET /sapi/v1/pay/transactions'
            )
            : [
                'verified' => $order->fresh()->isPaid(),
                'message' => $freshPending?->failure_reason ?: ($order->fresh()->isPaid() ? 'Pago verificado correctamente' : 'No coincidente o sin pagos nuevos.'),
            ];

        SystemLog::record(
            'retry_order_verification',
            'orders',
            "Reintento de verificación para pedido {$order->order_number}: {$result['message']}",
            $request
        );

        return redirect()
            ->route('admin.orders.show', $order)
            ->with($result['verified'] ? 'success' : 'error', $result['message']);
    }

    public function reject(Request $request, Order $order): RedirectResponse
    {
        if (! $order->isVisibleToAdmin($request->user())) {
            abort(403, 'No tienes permiso para operar sobre pedidos de otro vendedor.');
        }

        if ($order->isPaid()) {
            return redirect()->route('admin.orders.show', $order)->with('error', 'No se puede rechazar un pedido ya VERIFICADO.');
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'reason.required' => 'Indica el motivo del rechazo.',
        ]);

        DB::transaction(function () use ($order, $validated): void {
            $order->update([
                'status' => Order::STATUS_RECHAZADO,
                'verification_notes' => $validated['reason'],
            ]);

            PaymentVerificationRequest::query()
                ->where('order_id', $order->id)
                ->where('status', PaymentVerificationRequest::STATUS_PENDIENTE)
                ->update([
                    'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
                    'failure_reason' => $validated['reason'],
                    'checked_at' => now(),
                ]);
        });

        SystemLog::record('reject_order', 'orders', "Pedido {$order->order_number} rechazado: {$validated['reason']}", $request);

        return redirect()->route('admin.orders.show', $order)->with('info', "Pedido {$order->order_number} marcado como RECHAZADO.");
    }

    public function complete(Request $request, Order $order): RedirectResponse
    {
        if (! $order->isVisibleToAdmin($request->user())) {
            abort(403, 'No tienes permiso para operar sobre pedidos de otro vendedor.');
        }

        if ($order->status !== Order::STATUS_VERIFICADO) {
            return redirect()
                ->route('admin.orders.show', $order)
                ->with('error', 'Solo se pueden marcar como COMPLETADO los pedidos cuyo pago haya sido VERIFICADO.');
        }

        $order->update([
            'status' => Order::STATUS_COMPLETADO,
        ]);

        SystemLog::record('complete_order', 'orders', "Pedido {$order->order_number} marcado como COMPLETADO.", $request);

        return redirect()
            ->route('admin.orders.show', $order)
            ->with('success', "Pedido {$order->order_number} marcado como COMPLETADO.");
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        if (! $order->isVisibleToAdmin($request->user())) {
            abort(403, 'No tienes permiso para operar sobre pedidos de otro vendedor.');
        }

        if ($order->isPaid()) {
            return redirect()
                ->route('admin.orders.show', $order)
                ->with('error', 'No se puede cancelar un pedido con pago verificado o completado.');
        }

        if ($order->status === Order::STATUS_CANCELADO) {
            return redirect()
                ->route('admin.orders.show', $order)
                ->with('info', "El pedido {$order->order_number} ya se encuentra CANCELADO.");
        }

        $reason = trim((string) $request->input('reason', 'Cancelado manualmente por el administrador.'));

        DB::transaction(function () use ($order, $reason): void {
            $order->update([
                'status' => Order::STATUS_CANCELADO,
                'cancelled_at' => $order->cancelled_at ?? now(),
                'verification_notes' => $reason !== '' ? $reason : 'Cancelado manualmente por el administrador.',
            ]);

            PaymentVerificationRequest::query()
                ->where('order_id', $order->id)
                ->where('status', PaymentVerificationRequest::STATUS_PENDIENTE)
                ->update([
                    'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
                    'failure_reason' => 'Pedido cancelado por el administrador.',
                    'checked_at' => now(),
                ]);
        });

        SystemLog::record('cancel_order', 'orders', "Pedido {$order->order_number} cancelado.", $request);

        return redirect()
            ->route('admin.orders.show', $order)
            ->with('info', "Pedido {$order->order_number} marcado como CANCELADO.");
    }

    public function destroy(Request $request, Order $order): RedirectResponse|JsonResponse
    {
        if (! $order->isVisibleToAdmin($request->user())) {
            abort(403, 'No tienes permiso para eliminar pedidos de otro vendedor.');
        }

        $orderId = $order->id;
        $orderNumber = $order->order_number;
        $receiptPathsToDelete = [];
        $deleted = false;

        DB::transaction(function () use ($orderId, &$receiptPathsToDelete, &$deleted): void {
            /** @var Order|null $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->first();

            if (! $lockedOrder) {
                return;
            }

            $candidatePaths = PaymentVerificationRequest::query()
                ->where('order_id', $lockedOrder->id)
                ->whereNotNull('receipt_image_path')
                ->pluck('receipt_image_path')
                ->filter()
                ->unique()
                ->values();

            foreach ($candidatePaths as $path) {
                $sharedElsewhere = PaymentVerificationRequest::query()
                    ->where('receipt_image_path', $path)
                    ->where('order_id', '!=', $lockedOrder->id)
                    ->exists();

                if (! $sharedElsewhere) {
                    $receiptPathsToDelete[] = (string) $path;
                }
            }

            PayOrder::query()
                ->where('used_for_order_id', $lockedOrder->id)
                ->update([
                    'used_for_order_id' => null,
                    'used_at' => null,
                ]);

            BinanceInternalTransfer::query()
                ->where('used_for_order_id', $lockedOrder->id)
                ->update([
                    'used_for_order_id' => null,
                    'used_at' => null,
                ]);

            $lockedOrder->delete();
            $deleted = true;
        });

        if ($deleted) {
            foreach ($receiptPathsToDelete as $path) {
                if (Storage::disk('local')->exists($path)) {
                    Storage::disk('local')->delete($path);
                }
            }

            $orderReceiptDir = "order-receipts/order-{$orderId}";
            if (Storage::disk('local')->exists($orderReceiptDir)) {
                Storage::disk('local')->deleteDirectory($orderReceiptDir);
            }

            SystemLog::record(
                'delete_order',
                'orders',
                "Pedido {$orderNumber} eliminado manualmente por el administrador.",
                $request
            );
        }

        $successMessage = "El pedido {$orderNumber} fue eliminado correctamente.";

        if ($request->expectsJson()) {
            return response()->json([
                'deleted' => $deleted,
                'message' => $successMessage,
            ]);
        }

        return redirect()
            ->route('admin.orders.index')
            ->with('success', $successMessage);
    }

    public function notifications(Request $request): JsonResponse
    {
        $isOrdersView = $request->boolean('is_orders_view');

        $connectionIds = BinanceConnection::ownedIdsFor($request->user());

        $lastSuccessSync = SyncLog::query()
            ->whereIn('binance_connection_id', $connectionIds)
            ->where('status', SyncLog::STATUS_SUCCESS)
            ->latest('id')
            ->first();

        $lastSyncText = $lastSuccessSync?->finished_at
            ? $lastSuccessSync->finished_at->format('d/m H:i')
            : 'Sin ejecuciones';

        $toastQuery = PaymentVerificationRequest::query()
            ->with(['order', 'user'])
            ->whereHas('order', fn ($oq) => $oq->visibleToAdmin($request->user()))
            ->whereNull('admin_toast_seen_at')
            ->where('created_at', '>=', now()->subHours(2))
            ->orderBy('id');

        if ($isOrdersView) {
            // En vistas de Pedidos: entregar "No hay transacciones recientes", el intento que canceló el pedido
            // automáticamente al agotar 3 intentos y aprobaciones de reintentos (#2/#3), preservando el modal para el 1er intento.
            $toastQuery->where(function ($q): void {
                $q->where('verification_outcome', PaymentVerificationRequest::OUTCOME_NO_PAYMENTS)
                    ->orWhere(function ($cq): void {
                        $cq->where('status', '!=', PaymentVerificationRequest::STATUS_APROBADA)
                            ->whereHas('order', fn ($oq) => $oq
                                ->where('status', Order::STATUS_CANCELADO)
                                ->whereRaw('payment_verification_requests.attempt_number >= orders.max_verification_attempts')
                            );
                    })
                    ->orWhere(function ($vq): void {
                        $vq->where('verification_outcome', PaymentVerificationRequest::OUTCOME_VERIFIED)
                            ->where('attempt_number', '>', 1);
                    });
            });
        }

        $toasts = $toastQuery
            ->limit(5)
            ->get()
            ->map(function (PaymentVerificationRequest $vr): array {
                $order = $vr->order;
                $outcome = $vr->verification_outcome;

                if ($order
                    && $order->isCancelled()
                    && $vr->status !== PaymentVerificationRequest::STATUS_APROBADA
                    && (int) $vr->attempt_number >= $order->maxVerificationAttempts()) {
                    return [
                        'id' => $vr->id,
                        'order_id' => $vr->order_id,
                        'order_number' => $order->order_number,
                        'user_name' => $vr->user?->name,
                        'user_email' => $vr->user?->email,
                        'total_usdt' => rtrim(rtrim((string) $order->total_usdt, '0'), '.'),
                        'submitted_code' => $vr->submitted_code,
                        'attempt_number' => (int) $vr->attempt_number,
                        'verification_outcome' => $outcome,
                        'request_status' => $vr->status,
                        'order_status' => $order->status,
                        'tone' => 'danger',
                        'title' => "Pedido cancelado · {$order->order_number}",
                        'message' => ($vr->user?->email ?? 'Cliente') . ' agotó los ' . $order->maxVerificationAttempts() . ' intentos (' . $vr->displayResultMessage() . ').',
                        'order_url' => route('admin.orders.show', $vr->order_id),
                    ];
                }

                if ($outcome === PaymentVerificationRequest::OUTCOME_NO_PAYMENTS) {
                    return [
                        'id' => $vr->id,
                        'order_id' => $vr->order_id,
                        'order_number' => $order?->order_number,
                        'user_name' => $vr->user?->name,
                        'user_email' => $vr->user?->email,
                        'total_usdt' => rtrim(rtrim((string) ($order?->total_usdt ?? '0'), '0'), '.'),
                        'submitted_code' => $vr->submitted_code,
                        'attempt_number' => (int) $vr->attempt_number,
                        'verification_outcome' => $outcome,
                        'request_status' => $vr->status,
                        'order_status' => $order?->status,
                        'tone' => 'warning',
                        'title' => 'No hay transacciones recientes',
                        'message' => "Consulta Binance Pay completada sin pagos recientes · {$order?->order_number} (" . ($vr->user?->email ?? 'Usuario') . ')',
                        'order_url' => route('admin.orders.show', $vr->order_id),
                    ];
                }

                if ($outcome === PaymentVerificationRequest::OUTCOME_API_ERROR) {
                    return [
                        'id' => $vr->id,
                        'order_id' => $vr->order_id,
                        'order_number' => $order?->order_number,
                        'user_name' => $vr->user?->name,
                        'user_email' => $vr->user?->email,
                        'total_usdt' => rtrim(rtrim((string) ($order?->total_usdt ?? '0'), '0'), '.'),
                        'submitted_code' => $vr->submitted_code,
                        'attempt_number' => (int) $vr->attempt_number,
                        'verification_outcome' => $outcome,
                        'request_status' => $vr->status,
                        'order_status' => $order?->status,
                        'tone' => 'danger',
                        'title' => "Error de conexión Binance · {$order?->order_number}",
                        'message' => "No fue posible consultar Binance para {$order?->order_number} (" . ($vr->user?->email ?? 'Usuario') . ').',
                        'order_url' => route('admin.orders.show', $vr->order_id),
                    ];
                }

                $tone = $vr->status === PaymentVerificationRequest::STATUS_APROBADA ? 'success'
                    : ($vr->status === PaymentVerificationRequest::STATUS_RECHAZADA ? 'danger' : 'warning');

                $statusLabel = $vr->status === PaymentVerificationRequest::STATUS_APROBADA ? 'VERIFICADO'
                    : ($vr->status === PaymentVerificationRequest::STATUS_RECHAZADA ? 'NO COINCIDE' : 'PENDIENTE');

                $titlePrefix = ((int) $vr->attempt_number === 1 && $vr->status !== PaymentVerificationRequest::STATUS_APROBADA)
                    ? "Nuevo pedido · {$order?->order_number} ({$statusLabel})"
                    : "Verificación #{$vr->attempt_number} · {$order?->order_number} ({$statusLabel})";

                return [
                    'id' => $vr->id,
                    'order_id' => $vr->order_id,
                    'order_number' => $order?->order_number,
                    'user_name' => $vr->user?->name,
                    'user_email' => $vr->user?->email,
                    'total_usdt' => rtrim(rtrim((string) ($order?->total_usdt ?? '0'), '0'), '.'),
                    'submitted_code' => $vr->submitted_code,
                    'attempt_number' => (int) $vr->attempt_number,
                    'verification_outcome' => $outcome,
                    'request_status' => $vr->status,
                    'order_status' => $order?->status,
                    'tone' => $tone,
                    'title' => $titlePrefix,
                    'message' => ($vr->user?->email ?? 'Usuario') . ' · ' . rtrim(rtrim((string) ($order?->total_usdt ?? '0'), '0'), '.') . ' USDT · ' . $vr->displayResultMessage(),
                    'order_url' => route('admin.orders.show', $vr->order_id),
                ];
            })
            ->values();

        $modals = collect();
        if ($isOrdersView) {
            $modals = PaymentVerificationRequest::query()
                ->with(['order', 'user'])
                ->whereHas('order', fn ($oq) => $oq->visibleToAdmin($request->user())->where('admin_result_modal_shown', false))
                ->where('attempt_number', 1)
                ->whereIn('verification_outcome', [
                    PaymentVerificationRequest::OUTCOME_VERIFIED,
                    PaymentVerificationRequest::OUTCOME_MISMATCH,
                    PaymentVerificationRequest::OUTCOME_AMOUNT_MISMATCH,
                ])
                ->whereNull('admin_modal_seen_at')
                ->where('created_at', '>=', now()->subHour())
                ->orderBy('id')
                ->limit(1)
                ->get()
                ->map(function (PaymentVerificationRequest $vr): array {
                    $isSuccess = $vr->verification_outcome === PaymentVerificationRequest::OUTCOME_VERIFIED;
                    $order = $vr->order;

                    return [
                        'id' => $vr->id,
                        'order_id' => $vr->order_id,
                        'order_number' => $order?->order_number,
                        'user_name' => $vr->user?->name,
                        'user_email' => $vr->user?->email,
                        'total_usdt' => rtrim(rtrim((string) ($order?->total_usdt ?? '0'), '0'), '.'),
                        'submitted_code' => $vr->submitted_code,
                        'attempt_number' => (int) $vr->attempt_number,
                        'outcome' => $isSuccess ? 'success' : 'error',
                        'title' => $isSuccess ? '¡Pago exitoso y verificado!' : 'Error en la verificación',
                        'message' => $isSuccess
                            ? "Pedido {$order?->order_number} ({$vr->user?->email}) verificado con código {$vr->submitted_code}."
                            : "Pedido {$order?->order_number} ({$vr->user?->email}) no coincidió en el primer intento: " . ($vr->result_message ?: $vr->failure_reason ?: 'Código inválido o monto no coincidente.'),
                        'order_url' => route('admin.orders.show', $vr->order_id),
                    ];
                })
                ->values();
        }

        return response()->json([
            'last_sync_text' => $lastSyncText,
            'toasts' => $toasts,
            'modals' => $modals,
        ]);
    }

    public function ackNotifications(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:toast,modal'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $validated['ids'])));
        $now = now();

        DB::transaction(function () use ($request, $validated, $ids, $now): void {
            $authorizedReqIds = PaymentVerificationRequest::query()
                ->whereIn('id', $ids)
                ->whereHas('order', fn ($oq) => $oq->visibleToAdmin($request->user()))
                ->pluck('id');

            if ($authorizedReqIds->isEmpty()) {
                return;
            }

            if ($validated['type'] === 'toast') {
                PaymentVerificationRequest::query()
                    ->whereIn('id', $authorizedReqIds)
                    ->whereNull('admin_toast_seen_at')
                    ->update(['admin_toast_seen_at' => $now]);

                return;
            }

            $orderIds = PaymentVerificationRequest::query()
                ->whereIn('id', $authorizedReqIds)
                ->pluck('order_id')
                ->unique()
                ->values();

            PaymentVerificationRequest::query()
                ->whereIn('id', $authorizedReqIds)
                ->update(['admin_modal_seen_at' => $now]);

            PaymentVerificationRequest::query()
                ->whereIn('id', $authorizedReqIds)
                ->whereNull('admin_toast_seen_at')
                ->update(['admin_toast_seen_at' => $now]);

            if ($orderIds->isNotEmpty()) {
                Order::query()
                    ->whereIn('id', $orderIds)
                    ->update(['admin_result_modal_shown' => true]);
            }
        });

        return response()->json(['ok' => true]);
    }
}
