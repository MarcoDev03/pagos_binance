<?php

namespace App\Services\Shop;

use App\Models\Order;
use App\Models\PaymentSetting;
use App\Models\PaymentVerificationRequest;
use App\Models\PayOrder;
use App\Models\SystemLog;
use App\Models\Transaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OrderPaymentVerificationService
{
    /**
     * Verifica todas las solicitudes pendientes contra las transacciones devueltas en vivo por Binance Pay.
     *
     * @param  array<int, string>|null  $liveExternalIds
     * @return array{checked: int, verified: int, mismatch: int, no_payments: int, pending: int, messages: array<int, string>}
     */
    public function verifyPendingRequests(?array $liveExternalIds = null): array
    {
        $pendingIds = PaymentVerificationRequest::query()
            ->where('status', PaymentVerificationRequest::STATUS_PENDIENTE)
            ->orderBy('id')
            ->pluck('id');

        return $this->processRequestIds($pendingIds, $liveExternalIds);
    }

    /**
     * Verifica únicamente las solicitudes pendientes de un pedido específico contra la consulta real en vivo de Binance Pay.
     *
     * @param  array<int, string>  $liveExternalIds
     * @return array{checked: int, verified: int, mismatch: int, no_payments: int, pending: int, messages: array<int, string>}
     */
    public function verifyPendingForOrder(int $orderId, array $liveExternalIds): array
    {
        $pendingIds = PaymentVerificationRequest::query()
            ->where('order_id', $orderId)
            ->where('status', PaymentVerificationRequest::STATUS_PENDIENTE)
            ->orderBy('id')
            ->pluck('id');

        return $this->processRequestIds($pendingIds, $liveExternalIds);
    }

    /**
     * @param  Collection<int, int>  $requestIds
     * @param  array<int, string>|null  $liveExternalIds
     * @return array{checked: int, verified: int, mismatch: int, no_payments: int, pending: int, messages: array<int, string>}
     */
    private function processRequestIds(Collection $requestIds, ?array $liveExternalIds): array
    {
        $summary = [
            'checked' => 0,
            'verified' => 0,
            'mismatch' => 0,
            'no_payments' => 0,
            'pending' => 0,
            'messages' => [],
        ];

        foreach ($requestIds as $requestId) {
            $summary['checked']++;
            $result = $this->verifyRequestById((int) $requestId, $liveExternalIds);

            if ($result['verified']) {
                $summary['verified']++;
            } else {
                $outcome = $result['outcome'] ?? PaymentVerificationRequest::OUTCOME_MISMATCH;
                if ($outcome === PaymentVerificationRequest::OUTCOME_NO_PAYMENTS) {
                    $summary['no_payments']++;
                } elseif ($outcome === PaymentVerificationRequest::OUTCOME_MISMATCH) {
                    $summary['mismatch']++;
                }
                $summary['pending']++;

                if (! empty($result['message'])) {
                    $summary['messages'][] = $result['message'];
                }
            }
        }

        return $summary;
    }

    /**
     * Evalúa una solicitud de verificación usando exclusivamente las transacciones recién consultadas en Binance Pay
     * (sin utilizar registros antiguos de sincronizaciones anteriores para confirmar compras nuevas).
     *
     * @param  array<int, string>|null  $liveExternalIds
     * @return array{verified: bool, outcome: string, status: string, message: string}
     */
    public function verifyRequestById(int $requestId, ?array $liveExternalIds = null): array
    {
        return DB::transaction(function () use ($requestId, $liveExternalIds): array {
            /** @var PaymentVerificationRequest|null $verificationRequest */
            $verificationRequest = PaymentVerificationRequest::query()
                ->whereKey($requestId)
                ->lockForUpdate()
                ->first();

            if (! $verificationRequest) {
                return [
                    'verified' => false,
                    'outcome' => PaymentVerificationRequest::OUTCOME_MISMATCH,
                    'status' => Order::STATUS_PENDIENTE_VERIFICACION,
                    'message' => 'Error en la verificación',
                ];
            }

            /** @var Order|null $order */
            $order = Order::query()
                ->whereKey($verificationRequest->order_id)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                return [
                    'verified' => false,
                    'outcome' => PaymentVerificationRequest::OUTCOME_MISMATCH,
                    'status' => Order::STATUS_PENDIENTE_VERIFICACION,
                    'message' => 'Error en la verificación',
                ];
            }

            if ($verificationRequest->status !== PaymentVerificationRequest::STATUS_PENDIENTE) {
                return [
                    'verified' => $order->isPaid(),
                    'outcome' => $verificationRequest->verification_outcome ?? ($order->isPaid()
                        ? PaymentVerificationRequest::OUTCOME_VERIFIED
                        : PaymentVerificationRequest::OUTCOME_MISMATCH),
                    'status' => $order->status,
                    'message' => match ($verificationRequest->verification_outcome) {
                        PaymentVerificationRequest::OUTCOME_VERIFIED => '¡Pago exitoso y verificado!',
                        PaymentVerificationRequest::OUTCOME_NO_PAYMENTS => 'No se recibió ningún pago',
                        PaymentVerificationRequest::OUTCOME_API_ERROR => 'No fue posible verificar el pago',
                        default => 'Error en la verificación',
                    },
                ];
            }

            if ($order->isPaid()) {
                $verificationRequest->update([
                    'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
                    'verification_outcome' => PaymentVerificationRequest::OUTCOME_MISMATCH,
                    'failure_reason' => 'El pedido ya se encontraba VERIFICADO previamente.',
                    'checked_at' => now(),
                ]);

                return [
                    'verified' => false,
                    'outcome' => PaymentVerificationRequest::OUTCOME_MISMATCH,
                    'status' => $order->status,
                    'message' => 'Error en la verificación',
                ];
            }

            $code = trim((string) $verificationRequest->submitted_code);
            if ($code === '') {
                return $this->markPendingMismatch(
                    $verificationRequest,
                    $order,
                    'El código de transacción está vacío.'
                );
            }

            $paymentSetting = PaymentSetting::current();
            $configuredPayId = trim((string) ($paymentSetting?->binance_pay_id ?? ''));
            if ($configuredPayId === '') {
                return $this->markPendingApiError(
                    $verificationRequest,
                    $order,
                    'No hay un Identificador Binance Pay configurado en Ajustes para validar el destinatario.'
                );
            }

            // Si no llegaron transacciones en vivo desde Binance, no existen pagos nuevos (CASO A).
            if ($liveExternalIds !== null && count($liveExternalIds) === 0) {
                return $this->markPendingNoPayments(
                    $verificationRequest,
                    $order,
                    'Binance Pay respondió sin transacciones recientes en el periodo del pedido.'
                );
            }

            $recentThreshold = $order->created_at
                ? $order->created_at->copy()->subMinutes(5)
                : now()->subMinutes(15);

            // Solo transacciones recibidas (IN) devueltas en esta consulta en vivo y dentro de la ventana del pedido.
            $liveRecentPayOrders = PayOrder::query()
                ->with('transaction.asset')
                ->whereHas('transaction', function ($q) use ($liveExternalIds, $recentThreshold) {
                    $q->where('module', Transaction::MODULE_PAY)
                        ->where('direction', 'IN')
                        ->where('transaction_date', '>=', $recentThreshold);

                    if ($liveExternalIds !== null) {
                        $q->whereIn('external_id', $liveExternalIds);
                    }
                })
                ->orderByDesc('id')
                ->get();

            // Buscar coincidencia exacta por transactionId o orderId dentro de las transacciones recientes vivas.
            $matchedPayOrder = $liveRecentPayOrders->first(function (PayOrder $po) use ($code): bool {
                return $po->transaction_id_external === $code
                    || $po->merchant_trade_no === $code
                    || $po->transaction?->external_id === $code
                    || $po->transaction?->order_number === $code;
            });

            if (! $matchedPayOrder) {
                $unusedRecentIncomingCount = $liveRecentPayOrders
                    ->whereNull('used_for_order_id')
                    ->count();

                // CASO B: Binance devolvió transacciones recientes disponibles, pero ninguna coincide con el código.
                if ($unusedRecentIncomingCount > 0) {
                    return $this->markPendingMismatch(
                        $verificationRequest,
                        $order,
                        "El código [{$code}] no coincide con las {$unusedRecentIncomingCount} transacciones recientes recibidas en Binance Pay."
                    );
                }

                // CASO A: No existen transacciones nuevas/recientes disponibles para confirmar la compra.
                return $this->markPendingNoPayments(
                    $verificationRequest,
                    $order,
                    'No hay transacciones recientes disponibles en Binance Pay para verificar este pedido.'
                );
            }

            /** @var PayOrder $payOrder */
            $payOrder = PayOrder::query()
                ->whereKey($matchedPayOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var Transaction|null $transaction */
            $transaction = Transaction::query()
                ->with('asset')
                ->whereKey($payOrder->transaction_id)
                ->lockForUpdate()
                ->first();

            if (! $transaction) {
                return $this->markPendingMismatch($verificationRequest, $order, 'Transacción vinculada no encontrada.');
            }

            // 1. Verificar estado completado si Binance devuelve status/orderStatus explícito
            if (! empty($payOrder->order_status)) {
                $upperOrderStatus = strtoupper(trim((string) $payOrder->order_status));
                if (! in_array($upperOrderStatus, ['PAID', 'COMPLETED', 'SUCCESS', 'SETTLED'], true)) {
                    return $this->markPendingMismatch(
                        $verificationRequest,
                        $order,
                        "La transacción [{$code}] en Binance Pay presenta estado [{$upperOrderStatus}] y no está completada."
                    );
                }
            }

            // 2. Evitar reutilización de una misma transacción entre pedidos distintos
            if ($payOrder->used_for_order_id !== null && (int) $payOrder->used_for_order_id !== (int) $order->id) {
                return $this->markPendingMismatch(
                    $verificationRequest,
                    $order,
                    "La transacción [{$code}] ya fue utilizada anteriormente en otro pedido."
                );
            }

            $alreadyLinkedOrder = Order::query()
                ->where('pay_transaction_id', $transaction->id)
                ->where('id', '!=', $order->id)
                ->exists();

            if ($alreadyLinkedOrder) {
                return $this->markPendingMismatch(
                    $verificationRequest,
                    $order,
                    "La transacción [{$code}] ya está asociada a otra compra confirmada."
                );
            }

            // 3. Comprobar ingreso real recibido (direction IN y amount > 0)
            $rawData = is_array($transaction->raw_data) ? $transaction->raw_data : [];
            $rawSignedAmount = isset($rawData['amount']) ? (string) $rawData['amount'] : null;

            if ($transaction->direction !== 'IN' || ($rawSignedAmount !== null && bccomp($rawSignedAmount, '0', 8) <= 0)) {
                return $this->markPendingMismatch(
                    $verificationRequest,
                    $order,
                    "La transacción [{$code}] no corresponde a un ingreso recibido en tu cuenta."
                );
            }

            // 4. Comprobar moneda USDT
            $txCurrency = strtoupper((string) ($rawData['currency'] ?? $payOrder->currency ?? $transaction->asset?->symbol ?? ''));
            if ($txCurrency !== 'USDT' || $txCurrency !== strtoupper((string) $order->currency)) {
                return $this->markPendingMismatch(
                    $verificationRequest,
                    $order,
                    "Moneda inválida en Binance Pay: se esperaba USDT y se recibió [{$txCurrency}]."
                );
            }

            // 5. Comprobar importe exacto contra total del pedido
            $binanceAmount = $rawSignedAmount !== null
                ? number_format((float) $rawSignedAmount, 8, '.', '')
                : number_format((float) $transaction->amount, 8, '.', '');
            $expectedAmount = number_format((float) $order->total_usdt, 8, '.', '');

            if (bccomp($binanceAmount, $expectedAmount, 8) !== 0) {
                return $this->markPendingMismatch(
                    $verificationRequest,
                    $order,
                    "El importe de Binance ({$binanceAmount} USDT) no coincide con el total del pedido ({$expectedAmount} USDT)."
                );
            }

            // 6. Comprobar que el destinatario corresponda a la cuenta Binance Pay configurada
            $receiverId = (string) ($payOrder->receiver_identifier
                ?: data_get($rawData, 'receiverInfo.binanceId')
                ?: '');

            if ($receiverId === '' || $receiverId !== $configuredPayId) {
                return $this->markPendingMismatch(
                    $verificationRequest,
                    $order,
                    "El destinatario de la transacción ({$receiverId}) no coincide con el Identificador Binance Pay configurado ({$configuredPayId})."
                );
            }

            // CASO C: Todo validado contra la consulta real en vivo de Binance -> Confirmar pedido como VERIFICADO
            $now = now();
            $sanitizedPayload = array_filter([
                'transactionId' => $rawData['transactionId'] ?? $payOrder->transaction_id_external,
                'orderId' => $rawData['orderId'] ?? $payOrder->merchant_trade_no,
                'orderType' => $rawData['orderType'] ?? $payOrder->order_type,
                'amount' => $binanceAmount,
                'currency' => $txCurrency,
                'transactionTime' => $rawData['transactionTime'] ?? null,
                'receiverBinanceId' => $receiverId,
                'payerBinanceId' => data_get($rawData, 'payerInfo.binanceId') ?? $payOrder->payer_identifier,
            ], static fn ($v) => $v !== null);

            $payOrder->update([
                'used_for_order_id' => $order->id,
                'used_at' => $now,
            ]);

            $order->update([
                'status' => Order::STATUS_VERIFICADO,
                'pay_transaction_id' => $transaction->id,
                'paid_at' => $transaction->transaction_date ?? $now,
                'verified_at' => $now,
                'verification_notes' => "Pago verificado automáticamente con Binance Pay ({$payOrder->transaction_id_external}).",
            ]);

            $verificationRequest->update([
                'status' => PaymentVerificationRequest::STATUS_APROBADA,
                'verification_outcome' => PaymentVerificationRequest::OUTCOME_VERIFIED,
                'matched_transaction_id' => $transaction->id,
                'matched_pay_order_id' => $payOrder->id,
                'binance_order_id' => $payOrder->merchant_trade_no,
                'binance_transaction_id' => $payOrder->transaction_id_external,
                'verified_amount' => $binanceAmount,
                'verified_currency' => $txCurrency,
                'verified_receiver_id' => $receiverId,
                'failure_reason' => null,
                'verification_payload' => $sanitizedPayload,
                'checked_at' => $now,
                'verified_at' => $now,
            ]);

            SystemLog::record(
                'verify_order_payment',
                'orders',
                "Pedido {$order->order_number} VERIFICADO mediante Binance Pay ({$payOrder->transaction_id_external}, {$binanceAmount} USDT).",
                null,
                $order->user_id
            );

            return [
                'verified' => true,
                'outcome' => PaymentVerificationRequest::OUTCOME_VERIFIED,
                'status' => Order::STATUS_VERIFICADO,
                'message' => '¡Pago exitoso y verificado!',
            ];
        });
    }

    /**
     * CASO A: Consulta exitosa sin pagos nuevos/recientes. Mantiene el pedido pendiente.
     *
     * @return array{verified: bool, outcome: string, status: string, message: string}
     */
    private function markPendingNoPayments(PaymentVerificationRequest $request, Order $order, string $reason): array
    {
        $request->update([
            'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
            'verification_outcome' => PaymentVerificationRequest::OUTCOME_NO_PAYMENTS,
            'failure_reason' => $reason,
            'checked_at' => now(),
        ]);

        $order->update([
            'status' => Order::STATUS_PENDIENTE_VERIFICACION,
            'verification_notes' => $reason,
        ]);

        return [
            'verified' => false,
            'outcome' => PaymentVerificationRequest::OUTCOME_NO_PAYMENTS,
            'status' => Order::STATUS_PENDIENTE_VERIFICACION,
            'message' => 'No se recibió ningún pago',
        ];
    }

    /**
     * CASO B: Existen transacciones recientes, pero el ORDER ID o la validación no coinciden. Mantiene el pedido pendiente.
     *
     * @return array{verified: bool, outcome: string, status: string, message: string}
     */
    private function markPendingMismatch(PaymentVerificationRequest $request, Order $order, string $internalReason): array
    {
        $request->update([
            'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
            'verification_outcome' => PaymentVerificationRequest::OUTCOME_MISMATCH,
            'failure_reason' => $internalReason,
            'checked_at' => now(),
        ]);

        $order->update([
            'status' => Order::STATUS_PENDIENTE_VERIFICACION,
            'verification_notes' => $internalReason,
        ]);

        return [
            'verified' => false,
            'outcome' => PaymentVerificationRequest::OUTCOME_MISMATCH,
            'status' => Order::STATUS_PENDIENTE_VERIFICACION,
            'message' => 'Error en la verificación',
        ];
    }

    /**
     * CASO D: Error de configuración o comunicación con Binance. Mantiene el pedido pendiente.
     *
     * @return array{verified: bool, outcome: string, status: string, message: string}
     */
    private function markPendingApiError(PaymentVerificationRequest $request, Order $order, string $internalReason): array
    {
        $request->update([
            'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
            'verification_outcome' => PaymentVerificationRequest::OUTCOME_API_ERROR,
            'failure_reason' => $internalReason,
            'checked_at' => now(),
        ]);

        $order->update([
            'status' => Order::STATUS_PENDIENTE_VERIFICACION,
            'verification_notes' => $internalReason,
        ]);

        return [
            'verified' => false,
            'outcome' => PaymentVerificationRequest::OUTCOME_API_ERROR,
            'status' => Order::STATUS_PENDIENTE_VERIFICACION,
            'message' => 'No fue posible verificar el pago',
        ];
    }
}
