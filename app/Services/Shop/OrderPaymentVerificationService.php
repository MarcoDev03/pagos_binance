<?php

namespace App\Services\Shop;

use App\Models\BinanceConnection;
use App\Models\BinanceInternalTransfer;
use App\Models\Order;
use App\Models\PaymentSetting;
use App\Models\PaymentVerificationRequest;
use App\Models\PayOrder;
use App\Models\SystemLog;
use App\Models\Transaction;
use App\Services\Ocr\BinanceReceiptParser;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OrderPaymentVerificationService
{
    public static function customerMessageForOutcome(?string $outcome): string
    {
        return match ($outcome) {
            PaymentVerificationRequest::OUTCOME_VERIFIED => 'Pago verificado correctamente',
            PaymentVerificationRequest::OUTCOME_UNIDENTIFIED => 'No se pudo identificar el código. Sube otra captura',
            PaymentVerificationRequest::OUTCOME_NO_PAYMENTS => 'No se recibió ningún pago',
            PaymentVerificationRequest::OUTCOME_API_ERROR => 'No se pudo consultar Binance. Inténtalo nuevamente',
            PaymentVerificationRequest::OUTCOME_UNCONFIRMED => 'Pago aún no confirmado',
            default => 'El código no coincide',
        };
    }

    /**
     * Verifica todas las solicitudes pendientes contra las transacciones devueltas en vivo por Binance.
     *
     * @param  array<int, string>|null  $liveExternalIds
     * @return array{checked: int, verified: int, mismatch: int, no_payments: int, pending: int, messages: array<int, string>}
     */
    public function verifyPendingRequests(?array $liveExternalIds = null, ?int $connectionId = null, ?string $binanceSource = null): array
    {
        $pendingIds = PaymentVerificationRequest::query()
            ->where('status', PaymentVerificationRequest::STATUS_PENDIENTE)
            ->orderBy('id')
            ->pluck('id');

        return $this->processRequestIds($pendingIds, $liveExternalIds, $connectionId, $binanceSource);
    }

    /**
     * Verifica únicamente las solicitudes pendientes de un pedido específico contra la consulta real en vivo de Binance.
     *
     * @param  array<int, string>  $liveExternalIds
     * @return array{checked: int, verified: int, mismatch: int, no_payments: int, pending: int, messages: array<int, string>}
     */
    public function verifyPendingForOrder(int $orderId, array $liveExternalIds, ?int $connectionId = null, ?string $binanceSource = null): array
    {
        $pendingIds = PaymentVerificationRequest::query()
            ->where('order_id', $orderId)
            ->where('status', PaymentVerificationRequest::STATUS_PENDIENTE)
            ->orderBy('id')
            ->pluck('id');

        return $this->processRequestIds($pendingIds, $liveExternalIds, $connectionId, $binanceSource);
    }

    /**
     * @param  Collection<int, int>  $requestIds
     * @param  array<int, string>|null  $liveExternalIds
     * @return array{checked: int, verified: int, mismatch: int, no_payments: int, pending: int, messages: array<int, string>}
     */
    private function processRequestIds(
        Collection $requestIds,
        ?array $liveExternalIds,
        ?int $connectionId = null,
        ?string $binanceSource = null
    ): array {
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
            $result = $this->verifyRequestById((int) $requestId, $liveExternalIds, $connectionId, $binanceSource);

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
     * Evalúa una solicitud de verificación usando exclusivamente las transacciones recién consultadas en Binance
     * (sin utilizar registros antiguos de sincronizaciones anteriores para confirmar compras nuevas).
     *
     * @param  array<int, string>|null  $liveExternalIds
     * @return array{verified: bool, outcome: string, status: string, message: string}
     */
    public function verifyRequestById(
        int $requestId,
        ?array $liveExternalIds = null,
        ?int $connectionId = null,
        ?string $binanceSource = null
    ): array {
        return DB::transaction(function () use ($requestId, $liveExternalIds, $connectionId, $binanceSource): array {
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
                    'message' => self::customerMessageForOutcome(PaymentVerificationRequest::OUTCOME_MISMATCH),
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
                    'message' => self::customerMessageForOutcome(PaymentVerificationRequest::OUTCOME_MISMATCH),
                ];
            }

            if ($verificationRequest->status !== PaymentVerificationRequest::STATUS_PENDIENTE) {
                $existingOutcome = $verificationRequest->verification_outcome ?? ($order->isPaid()
                    ? PaymentVerificationRequest::OUTCOME_VERIFIED
                    : PaymentVerificationRequest::OUTCOME_MISMATCH);

                return [
                    'verified' => $order->isPaid(),
                    'outcome' => $existingOutcome,
                    'status' => $order->status,
                    'message' => self::customerMessageForOutcome($existingOutcome),
                ];
            }

            if ($order->isPaid()) {
                $verificationRequest->update([
                    'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
                    'verification_outcome' => PaymentVerificationRequest::OUTCOME_MISMATCH,
                    'ocr_comparison_result' => 'already_paid',
                    'failure_reason' => 'El pedido ya se encontraba VERIFICADO previamente.',
                    'checked_at' => now(),
                ]);

                return [
                    'verified' => false,
                    'outcome' => PaymentVerificationRequest::OUTCOME_MISMATCH,
                    'status' => $order->status,
                    'message' => self::customerMessageForOutcome(PaymentVerificationRequest::OUTCOME_MISMATCH),
                ];
            }

            $sourceLabel = $binanceSource ?: $verificationRequest->binance_source ?: 'GET /sapi/v1/pay/transactions';

            // 1. Obtener Order ID exacto extraído por OCR (o legado en submitted_code) como cadena sin truncar
            $code = trim((string) ($verificationRequest->ocr_order_id ?: $verificationRequest->submitted_code ?: ''));
            if ($code === '' || $code === BinanceReceiptParser::NOT_IDENTIFIED) {
                return $this->markPendingUnidentified(
                    $verificationRequest,
                    $order,
                    'No se pudo identificar el ID de orden en el comprobante enviado.',
                    $sourceLabel
                );
            }

            // Validar que el comprobante OCR no muestre explícitamente un estado rechazado/fallido/pendiente
            $ocrData = is_array($verificationRequest->ocr_extracted_data) ? $verificationRequest->ocr_extracted_data : [];
            if (! empty($ocrData['status'])) {
                $parser = new BinanceReceiptParser();
                $statusCheck = $parser->isNegativeOrPendingStatus((string) $ocrData['status']);
                if ($statusCheck['negative']) {
                    return $this->markPendingMismatch(
                        $verificationRequest,
                        $order,
                        "El comprobante OCR indica un estado negativo [{$ocrData['status']}].",
                        'status_negative',
                        $sourceLabel
                    );
                }
                if ($statusCheck['pending']) {
                    return $this->markPendingUnconfirmed(
                        $verificationRequest,
                        $order,
                        "El comprobante OCR indica un pago aún no confirmado [{$ocrData['status']}].",
                        'unconfirmed',
                        $sourceLabel
                    );
                }
            }

            // 2. Resolver configuración del administrador vendedor propietario del pedido (nunca de otro admin)
            $sellerUserId = $order->resolveSellerId()
                ?? ($connectionId ? (int) BinanceConnection::query()->whereKey($connectionId)->value('user_id') : null);

            $paymentSetting = ($sellerUserId ? PaymentSetting::forUserId($sellerUserId) : null)
                ?? PaymentSetting::current();

            $allowedReceiverIds = array_values(array_unique(array_filter([
                trim((string) ($paymentSetting?->binance_pay_id ?? '')),
                trim((string) ($paymentSetting?->binance_uid ?? '')),
            ])));

            if ($allowedReceiverIds === []) {
                return $this->markPendingApiError(
                    $verificationRequest,
                    $order,
                    'El administrador vendedor no tiene configurado un Identificador Binance Pay o Binance UID para validar el destinatario.',
                    $sourceLabel
                );
            }

            // Asegurar que la consulta solo evalúe la conexión perteneciente al vendedor cuando exista
            $effectiveConnectionId = $connectionId ?? $order->binance_connection_id;
            if ($sellerUserId && $effectiveConnectionId) {
                $connOwner = (int) BinanceConnection::query()->whereKey($effectiveConnectionId)->value('user_id');
                if ($connOwner !== 0 && $connOwner !== (int) $sellerUserId) {
                    return $this->markPendingApiError(
                        $verificationRequest,
                        $order,
                        'Inconsistencia de propiedad entre el pedido y la conexión Binance consultada.',
                        $sourceLabel
                    );
                }
            }

            // Si no llegaron transacciones en vivo desde Binance, no existen pagos nuevos (CASO A).
            if ($liveExternalIds !== null && count($liveExternalIds) === 0) {
                return $this->markPendingNoPayments(
                    $verificationRequest,
                    $order,
                    'Binance respondió sin transacciones recientes en el periodo del pedido.',
                    $sourceLabel
                );
            }

            $recentThreshold = $order->created_at
                ? $order->created_at->copy()->subMinutes(5)
                : now()->subMinutes(15);

            // Solo transacciones recibidas (IN) devueltas en esta consulta en vivo y dentro de la ventana del pedido.
            $liveRecentPayOrders = PayOrder::query()
                ->with('transaction.asset')
                ->whereHas('transaction', function ($q) use ($liveExternalIds, $recentThreshold, $effectiveConnectionId) {
                    $q->where('module', Transaction::MODULE_PAY)
                        ->where('direction', 'IN')
                        ->where('transaction_date', '>=', $recentThreshold);

                    if ($effectiveConnectionId !== null) {
                        $q->where('binance_connection_id', $effectiveConnectionId);
                    }

                    if ($liveExternalIds !== null) {
                        $q->whereIn('external_id', $liveExternalIds);
                    }
                })
                ->orderByDesc('id')
                ->get();

            // Coincidencia exacta por Order ID (merchant_trade_no / order_number) o transactionId exacto como cadena.
            $matchedPayOrder = $liveRecentPayOrders->first(function (PayOrder $po) use ($code): bool {
                return ($po->merchant_trade_no !== null && $po->merchant_trade_no === $code)
                    || ($po->transaction?->order_number !== null && $po->transaction->order_number === $code)
                    || ($po->transaction_id_external !== null && $po->transaction_id_external === $code)
                    || ($po->transaction?->external_id !== null && $po->transaction->external_id === $code);
            });

            if (! $matchedPayOrder) {
                $unusedRecentIncomingCount = $liveRecentPayOrders
                    ->whereNull('used_for_order_id')
                    ->count();

                // CASO B: Binance devolvió transacciones recientes disponibles, pero ninguna coincide con el Order ID.
                if ($unusedRecentIncomingCount > 0) {
                    return $this->markPendingMismatch(
                        $verificationRequest,
                        $order,
                        "El Order ID [{$code}] no coincide con las {$unusedRecentIncomingCount} transacciones recientes recibidas en Binance.",
                        'mismatch',
                        $sourceLabel
                    );
                }

                // CASO A: No existen transacciones nuevas/recientes disponibles para confirmar la compra.
                return $this->markPendingNoPayments(
                    $verificationRequest,
                    $order,
                    'No hay transacciones recientes disponibles en Binance para verificar este pedido.',
                    $sourceLabel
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
                return $this->markPendingMismatch(
                    $verificationRequest,
                    $order,
                    'Transacción vinculada no encontrada.',
                    'mismatch',
                    $sourceLabel
                );
            }

            // 1. Verificar estado confirmado/acreditado en Binance (rechazar pendientes, fallidos o cancelados)
            if (! empty($payOrder->order_status)) {
                $upperOrderStatus = strtoupper(trim((string) $payOrder->order_status));
                if (in_array($upperOrderStatus, ['INITIAL', 'PENDING', 'PROCESSING', 'PAYING'], true)) {
                    return $this->markPendingUnconfirmed(
                        $verificationRequest,
                        $order,
                        "La transacción [{$code}] en Binance aún figura en estado [{$upperOrderStatus}].",
                        'unconfirmed',
                        $sourceLabel
                    );
                }
                if (! in_array($upperOrderStatus, ['PAID', 'COMPLETED', 'SUCCESS', 'SETTLED'], true)) {
                    return $this->markPendingMismatch(
                        $verificationRequest,
                        $order,
                        "La transacción [{$code}] en Binance presenta estado [{$upperOrderStatus}] y no está completada.",
                        'status_invalid',
                        $sourceLabel
                    );
                }
            }

            // 2. Bloqueo atómico anti-duplicado: impedir reutilización de la misma transacción u Order ID
            if ($payOrder->used_for_order_id !== null && (int) $payOrder->used_for_order_id !== (int) $order->id) {
                return $this->markPendingMismatch(
                    $verificationRequest,
                    $order,
                    "La transacción [{$code}] ya fue utilizada anteriormente en otro pedido.",
                    'duplicate',
                    $sourceLabel
                );
            }

            $alreadyLinkedOrder = Order::query()
                ->where('pay_transaction_id', $transaction->id)
                ->where('id', '!=', $order->id)
                ->exists();

            $alreadyApprovedOrderId = ! empty($payOrder->merchant_trade_no) && PaymentVerificationRequest::query()
                ->where('binance_order_id', $payOrder->merchant_trade_no)
                ->where('status', PaymentVerificationRequest::STATUS_APROBADA)
                ->where('order_id', '!=', $order->id)
                ->exists();

            if ($alreadyLinkedOrder || $alreadyApprovedOrderId) {
                return $this->markPendingMismatch(
                    $verificationRequest,
                    $order,
                    "La transacción [{$code}] ya está asociada a otra compra confirmada.",
                    'duplicate',
                    $sourceLabel
                );
            }

            // 3. Comprobar ingreso real recibido (direction IN y amount > 0)
            $rawData = is_array($transaction->raw_data) ? $transaction->raw_data : [];
            $rawSignedAmount = isset($rawData['amount']) ? (string) $rawData['amount'] : null;

            if ($transaction->direction !== 'IN' || ($rawSignedAmount !== null && bccomp($rawSignedAmount, '0', 8) <= 0)) {
                return $this->markPendingMismatch(
                    $verificationRequest,
                    $order,
                    "La transacción [{$code}] no corresponde a un ingreso recibido en la cuenta.",
                    'mismatch',
                    $sourceLabel
                );
            }

            // 4. Comprobar moneda (USDT / moneda del pedido) y consistencia con OCR si fue extraída
            $expectedCurrency = strtoupper((string) ($order->currency ?: 'USDT'));
            $txCurrency = strtoupper((string) ($rawData['currency'] ?? $payOrder->currency ?? $transaction->asset?->symbol ?? ''));
            if ($txCurrency !== 'USDT' || $txCurrency !== $expectedCurrency) {
                return $this->markPendingMismatch(
                    $verificationRequest,
                    $order,
                    "Moneda inválida en Binance: se esperaba {$expectedCurrency} y se recibió [{$txCurrency}].",
                    'currency_mismatch',
                    $sourceLabel
                );
            }

            if (! empty($ocrData['currency']) && $ocrData['currency'] !== BinanceReceiptParser::NOT_IDENTIFIED) {
                $ocrCurr = strtoupper(trim((string) $ocrData['currency']));
                if ($ocrCurr !== $txCurrency) {
                    return $this->markPendingMismatch(
                        $verificationRequest,
                        $order,
                        "La moneda extraída por OCR ({$ocrCurr}) no coincide con la de Binance ({$txCurrency}).",
                        'currency_mismatch',
                        $sourceLabel
                    );
                }
            }

            // 5. Comprobar importe exacto contra total del pedido (y consistencia si OCR lo extrajo)
            $binanceAmount = $rawSignedAmount !== null
                ? number_format((float) $rawSignedAmount, 8, '.', '')
                : number_format((float) $transaction->amount, 8, '.', '');
            $expectedAmount = number_format((float) $order->total_usdt, 8, '.', '');

            if (bccomp($binanceAmount, $expectedAmount, 8) !== 0) {
                return $this->markPendingMismatch(
                    $verificationRequest,
                    $order,
                    "El importe de Binance ({$binanceAmount} USDT) no coincide con el total del pedido ({$expectedAmount} USDT).",
                    'amount_mismatch',
                    $sourceLabel
                );
            }

            if (! empty($ocrData['amount_numeric']) && is_numeric($ocrData['amount_numeric'])) {
                $ocrAmountNorm = number_format((float) $ocrData['amount_numeric'], 8, '.', '');
                if (bccomp($ocrAmountNorm, $expectedAmount, 8) !== 0) {
                    return $this->markPendingMismatch(
                        $verificationRequest,
                        $order,
                        "El importe reconocido en el comprobante ({$ocrAmountNorm} USDT) no coincide con el pedido ({$expectedAmount} USDT).",
                        'amount_mismatch',
                        $sourceLabel
                    );
                }
            }

            // 6. Comprobar que el destinatario corresponda a la cuenta Binance del vendedor
            $receiverId = trim((string) ($payOrder->receiver_identifier
                ?: data_get($rawData, 'receiverInfo.binanceId')
                ?: data_get($rawData, 'uid')
                ?: ''));

            if ($receiverId === '' || ! in_array($receiverId, $allowedReceiverIds, true)) {
                return $this->markPendingMismatch(
                    $verificationRequest,
                    $order,
                    "El destinatario de la transacción ({$receiverId}) no coincide con el Binance ID configurado para el vendedor (" . implode(' / ', $allowedReceiverIds) . ').',
                    'receiver_mismatch',
                    $sourceLabel
                );
            }

            // CASO C: Todas las validaciones OK contra respuesta real de Binance -> Confirmar pedido como VERIFICADO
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
                'binanceSource' => $sourceLabel,
            ], static fn ($v) => $v !== null);

            $payOrder->update([
                'used_for_order_id' => $order->id,
                'used_at' => $now,
            ]);

            $matchedRef = $payOrder->merchant_trade_no ?: $payOrder->transaction_id_external;

            $order->update([
                'status' => Order::STATUS_VERIFICADO,
                'pay_transaction_id' => $transaction->id,
                'paid_at' => $transaction->transaction_date ?? $now,
                'verified_at' => $now,
                'verification_notes' => "Pago verificado automáticamente vía OCR + Binance ({$matchedRef}).",
            ]);

            $verificationRequest->update([
                'status' => PaymentVerificationRequest::STATUS_APROBADA,
                'verification_outcome' => PaymentVerificationRequest::OUTCOME_VERIFIED,
                'ocr_comparison_result' => 'match',
                'matched_transaction_id' => $transaction->id,
                'matched_pay_order_id' => $payOrder->id,
                'binance_order_id' => $payOrder->merchant_trade_no,
                'binance_transaction_id' => $payOrder->transaction_id_external,
                'verified_amount' => $binanceAmount,
                'verified_currency' => $txCurrency,
                'verified_receiver_id' => $receiverId,
                'binance_source' => $sourceLabel,
                'failure_reason' => null,
                'verification_payload' => $sanitizedPayload,
                'checked_at' => $now,
                'verified_at' => $now,
            ]);

            SystemLog::record(
                'verify_order_payment',
                'orders',
                "Pedido {$order->order_number} VERIFICADO mediante OCR + Binance ({$matchedRef}, {$binanceAmount} {$txCurrency}).",
                null,
                $order->user_id
            );

            return [
                'verified' => true,
                'outcome' => PaymentVerificationRequest::OUTCOME_VERIFIED,
                'status' => Order::STATUS_VERIFICADO,
                'message' => self::customerMessageForOutcome(PaymentVerificationRequest::OUTCOME_VERIFIED),
            ];
        });
    }

    /**
     * CASO A: Consulta exitosa sin pagos nuevos/recientes. Mantiene el pedido pendiente.
     *
     * @return array{verified: bool, outcome: string, status: string, message: string}
     */
    private function markPendingNoPayments(
        PaymentVerificationRequest $request,
        Order $order,
        string $reason,
        ?string $binanceSource = null
    ): array {
        $request->update([
            'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
            'verification_outcome' => PaymentVerificationRequest::OUTCOME_NO_PAYMENTS,
            'ocr_comparison_result' => 'no_payments',
            'binance_source' => $binanceSource ?? $request->binance_source,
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
            'message' => self::customerMessageForOutcome(PaymentVerificationRequest::OUTCOME_NO_PAYMENTS),
        ];
    }

    /**
     * CASO B: Existen transacciones recientes, pero el ORDER ID o la validación no coinciden.
     *
     * @return array{verified: bool, outcome: string, status: string, message: string}
     */
    private function markPendingMismatch(
        PaymentVerificationRequest $request,
        Order $order,
        string $internalReason,
        string $comparisonResult = 'mismatch',
        ?string $binanceSource = null
    ): array {
        $request->update([
            'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
            'verification_outcome' => PaymentVerificationRequest::OUTCOME_MISMATCH,
            'ocr_comparison_result' => $comparisonResult,
            'binance_source' => $binanceSource ?? $request->binance_source,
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
            'message' => self::customerMessageForOutcome(PaymentVerificationRequest::OUTCOME_MISMATCH),
        ];
    }

    /**
     * OCR no pudo extraer un ID de orden válido.
     *
     * @return array{verified: bool, outcome: string, status: string, message: string}
     */
    private function markPendingUnidentified(
        PaymentVerificationRequest $request,
        Order $order,
        string $internalReason,
        ?string $binanceSource = null
    ): array {
        $request->update([
            'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
            'verification_outcome' => PaymentVerificationRequest::OUTCOME_UNIDENTIFIED,
            'ocr_comparison_result' => 'unidentified',
            'binance_source' => $binanceSource ?? $request->binance_source,
            'failure_reason' => $internalReason,
            'checked_at' => now(),
        ]);

        $order->update([
            'status' => Order::STATUS_PENDIENTE_VERIFICACION,
            'verification_notes' => $internalReason,
        ]);

        return [
            'verified' => false,
            'outcome' => PaymentVerificationRequest::OUTCOME_UNIDENTIFIED,
            'status' => Order::STATUS_PENDIENTE_VERIFICACION,
            'message' => self::customerMessageForOutcome(PaymentVerificationRequest::OUTCOME_UNIDENTIFIED),
        ];
    }

    /**
     * Transacción encontrada o comprobante aún en proceso/no acreditado.
     *
     * @return array{verified: bool, outcome: string, status: string, message: string}
     */
    private function markPendingUnconfirmed(
        PaymentVerificationRequest $request,
        Order $order,
        string $internalReason,
        string $comparisonResult = 'unconfirmed',
        ?string $binanceSource = null
    ): array {
        $request->update([
            'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
            'verification_outcome' => PaymentVerificationRequest::OUTCOME_UNCONFIRMED,
            'ocr_comparison_result' => $comparisonResult,
            'binance_source' => $binanceSource ?? $request->binance_source,
            'failure_reason' => $internalReason,
            'checked_at' => now(),
        ]);

        $order->update([
            'status' => Order::STATUS_PENDIENTE_VERIFICACION,
            'verification_notes' => $internalReason,
        ]);

        return [
            'verified' => false,
            'outcome' => PaymentVerificationRequest::OUTCOME_UNCONFIRMED,
            'status' => Order::STATUS_PENDIENTE_VERIFICACION,
            'message' => self::customerMessageForOutcome(PaymentVerificationRequest::OUTCOME_UNCONFIRMED),
        ];
    }

    /**
     * CASO D: Error de configuración o comunicación con Binance. Mantiene el pedido pendiente.
     *
     * @return array{verified: bool, outcome: string, status: string, message: string}
     */
    private function markPendingApiError(
        PaymentVerificationRequest $request,
        Order $order,
        string $internalReason,
        ?string $binanceSource = null
    ): array {
        $request->update([
            'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
            'verification_outcome' => PaymentVerificationRequest::OUTCOME_API_ERROR,
            'ocr_comparison_result' => 'api_error',
            'binance_source' => $binanceSource ?? $request->binance_source,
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
            'message' => self::customerMessageForOutcome(PaymentVerificationRequest::OUTCOME_API_ERROR),
        ];
    }
}
