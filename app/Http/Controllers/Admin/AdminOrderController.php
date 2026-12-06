<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BinanceConnection;
use App\Models\Order;
use App\Models\PaymentVerificationRequest;
use App\Models\SyncLog;
use App\Models\SystemLog;
use App\Services\Binance\BinanceSyncService;
use App\Services\Shop\OrderPaymentVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminOrderController extends Controller
{
    public function __construct(
        private readonly OrderPaymentVerificationService $verificationService,
        private readonly BinanceSyncService $binanceSyncService,
    ) {}

    public function index(Request $request): View
    {
        $orders = Order::query()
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

        $counts = [
            'total' => Order::query()->count(),
            'pending_payment' => Order::query()->where('status', Order::STATUS_PENDIENTE_PAGO)->count(),
            'pending_verification' => Order::query()->where('status', Order::STATUS_PENDIENTE_VERIFICACION)->count(),
            'verifying' => Order::query()->where('status', Order::STATUS_VERIFICANDO)->count(),
            'paid' => Order::query()->where('status', Order::STATUS_VERIFICADO)->count(),
            'rejected' => Order::query()->where('status', Order::STATUS_RECHAZADO)->count(),
        ];

        return view('admin.orders.index', [
            'orders' => $orders,
            'counts' => $counts,
        ]);
    }

    public function show(Order $order): View
    {
        $order->load(['user', 'items.product', 'payTransaction.payOrder', 'verificationRequests.matchedTransaction']);

        return view('admin.orders.show', [
            'order' => $order,
        ]);
    }

    public function retryVerification(Request $request, Order $order): RedirectResponse
    {
        if ($order->isPaid()) {
            return redirect()->route('admin.orders.show', $order)->with('info', 'Este pedido ya está marcado como VERIFICADO.');
        }

        $pending = PaymentVerificationRequest::query()
            ->where('order_id', $order->id)
            ->where('status', PaymentVerificationRequest::STATUS_PENDIENTE)
            ->latest('id')
            ->first();

        if (! $pending && ! empty($order->submitted_transaction_code)) {
            $attemptNumber = PaymentVerificationRequest::query()->where('order_id', $order->id)->count() + 1;
            $pending = PaymentVerificationRequest::query()->create([
                'order_id' => $order->id,
                'user_id' => $order->user_id,
                'submitted_code' => $order->submitted_transaction_code,
                'attempt_number' => $attemptNumber,
                'status' => PaymentVerificationRequest::STATUS_PENDIENTE,
            ]);
        }

        if (! $pending) {
            return redirect()
                ->route('admin.orders.show', $order)
                ->with('info', 'No hay código de transacción registrado para verificar en este pedido.');
        }

        $connection = BinanceConnection::query()
            ->where('enabled', true)
            ->orderBy('id')
            ->get()
            ->first(fn (BinanceConnection $c) => $c->hasModuleEnabled('pay'));

        if (! $connection) {
            return redirect()
                ->route('admin.orders.show', $order)
                ->with('error', 'No hay una conexión activa de Binance Pay para validar el pedido en vivo.');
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
            ? $this->verificationService->verifyRequestById($freshPending->id, $syncLog->liveExternalIds)
            : [
                'verified' => $order->fresh()->isPaid(),
                'message' => $freshPending?->failure_reason ?: ($order->fresh()->isPaid() ? '¡Pago exitoso y verificado!' : 'No coincidente o sin pagos nuevos.'),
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

    public function notifications(Request $request): JsonResponse
    {
        $isOrdersView = $request->boolean('is_orders_view');

        $lastSuccessSync = SyncLog::query()
            ->where('status', SyncLog::STATUS_SUCCESS)
            ->latest('id')
            ->first();

        $lastSyncText = $lastSuccessSync?->finished_at
            ? $lastSuccessSync->finished_at->format('d/m H:i')
            : 'Sin ejecuciones';

        $toastQuery = PaymentVerificationRequest::query()
            ->with(['order', 'user'])
            ->whereNull('admin_toast_seen_at')
            ->where('created_at', '>=', now()->subHours(2))
            ->orderBy('id');

        if ($isOrdersView) {
            // En vistas de Pedidos: siempre entregar notificación de "No hay transacciones recientes"
            // cuando la consulta real a Binance se completó sin pagos recientes.
            $toastQuery->where('verification_outcome', PaymentVerificationRequest::OUTCOME_NO_PAYMENTS);
        }

        $toasts = $toastQuery
            ->limit(5)
            ->get()
            ->map(function (PaymentVerificationRequest $vr): array {
                $order = $vr->order;
                $outcome = $vr->verification_outcome;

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
                    'title' => "Verificación #{$vr->attempt_number} · {$order?->order_number} ({$statusLabel})",
                    'message' => ($vr->user?->email ?? 'Usuario') . ' · ' . rtrim(rtrim((string) ($order?->total_usdt ?? '0'), '0'), '.') . ' USDT · Código: ' . $vr->submitted_code,
                    'order_url' => route('admin.orders.show', $vr->order_id),
                ];
            })
            ->values();

        $modals = collect();
        if ($isOrdersView) {
            $modals = PaymentVerificationRequest::query()
                ->with(['order', 'user'])
                ->where('attempt_number', 1)
                ->whereIn('verification_outcome', [
                    PaymentVerificationRequest::OUTCOME_VERIFIED,
                    PaymentVerificationRequest::OUTCOME_MISMATCH,
                ])
                ->whereNull('admin_modal_seen_at')
                ->where('created_at', '>=', now()->subHour())
                ->whereHas('order', fn ($q) => $q->where('admin_result_modal_shown', false))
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
                            : "Pedido {$order?->order_number} ({$vr->user?->email}) no coincidió en el primer intento: " . ($vr->failure_reason ?: 'Código inválido o monto no coincidente.'),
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

        DB::transaction(function () use ($validated, $ids, $now): void {
            if ($validated['type'] === 'toast') {
                PaymentVerificationRequest::query()
                    ->whereIn('id', $ids)
                    ->whereNull('admin_toast_seen_at')
                    ->update(['admin_toast_seen_at' => $now]);

                return;
            }

            $orderIds = PaymentVerificationRequest::query()
                ->whereIn('id', $ids)
                ->pluck('order_id')
                ->unique()
                ->values();

            PaymentVerificationRequest::query()
                ->whereIn('id', $ids)
                ->update(['admin_modal_seen_at' => $now]);

            PaymentVerificationRequest::query()
                ->whereIn('id', $ids)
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
