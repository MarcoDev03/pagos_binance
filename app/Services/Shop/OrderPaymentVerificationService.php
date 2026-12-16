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
            PaymentVerificationRequest::OUTCOME_AMOUNT_MISMATCH => 'El importe recibido no coincide con el total de la compra',
            PaymentVerificationRequest::OUTCOME_UNIDENTIFIED => 'No se pudo identificar el código. Sube otra captura',
            PaymentVerificationRequest::OUTCOME_NO_PAYMENTS => 'No se recibió ningún pago',
            PaymentVerificationRequest::OUTCOME_API_ERROR => 'No se pudo consultar Binance. Inténtalo nuevamente',
            PaymentVerificationRequest::OUTCOME_UNCONFIRMED => 'Pago aún no confirmado',
            default => 'El código no coincide',
        };
    }

    public static function customerAttemptMessage(
        int $attemptsUsed,
        int $maxAttempts = Order::MAX_VERIFICATION_ATTEMPTS
    ): string {
        $remaining = max(0, $maxAttempts - $attemptsUsed);

        if ($remaining === 0) {
            return "Has agotado los {$maxAttempts} intentos de verificación disponibles para este pedido. Ya no puedes enviar más comprobantes.";
        }

        if ($remaining === 1) {
            return 'Verificación no exitosa. Te queda 1 intento.';
        }

        return "Verificación no exitosa. Te quedan {$remaining} intentos.";
    }

    public static function historyMessageForOutcome(?string $outcome, bool $ocrUnreadable = false): string
    {
        return match ($outcome) {
            PaymentVerificationRequest::OUTCOME_VERIFIED => 'Pago verificado correctamente.',
            PaymentVerificationRequest::OUTCOME_AMOUNT_MISMATCH => 'El monto del pago no coincide.',
            PaymentVerificationRequest::OUTCOME_NO_PAYMENTS => 'No se encontraron transferencias al sincronizar con Binance.',
            PaymentVerificationRequest::OUTCOME_API_ERROR => 'No se pudo sincronizar con Binance.',
            PaymentVerificationRequest::OUTCOME_UNIDENTIFIED => $ocrUnreadable
                ? 'No se pudo leer correctamente el comprobante.'
                : 'No se pudo identificar la información del comprobante.',
            default => 'El ID de orden no coincide.',
        };
    }

    /**
     * Normaliza un valor numérico a cadena decimal exacta con 8 decimales sin convertir a float.
     */
    public static function normalizeDecimal(?string $value, int $scale = 8): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $trimmed = ltrim($trimmed, '+');
        if (! preg_match('/^-?\d+(?:\.\d+)?$/', $trimmed)) {
            return null;
        }

        return bcadd($trimmed, '0', $scale);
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
                ? $order->created_at->copy()->subMinutes(30)
                : now()->subMinutes(30);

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

            // 4. Comprobar moneda USDT y validación cruzada de los 3 importes (OCR, Binance y Pedido)
            $expectedCurrency = strtoupper((string) ($order->currency ?: 'USDT'));
            $txCurrency = strtoupper((string) ($rawData['currency'] ?? $payOrder->currency ?? $transaction->asset?->symbol ?? ''));

            $hasReceiptContext = $verificationRequest->hasReceiptImage() || $ocrData !== [];
            $ocrCurrRaw = trim((string) ($ocrData['currency'] ?? ''));
            $ocrCurrency = ($ocrCurrRaw !== '' && $ocrCurrRaw !== BinanceReceiptParser::NOT_IDENTIFIED)
                ? strtoupper($ocrCurrRaw)
                : null;
            $ocrAmount = self::normalizeDecimal(isset($ocrData['amount_numeric']) ? (string) $ocrData['amount_numeric'] : null);

            $expectedAmount = $this->resolveAuthoritativeOrderTotal($order);
            $rawBinanceStr = $rawSignedAmount ?? (string) ($payOrder->amount ?? $transaction->amount);
            $binanceAmount = self::normalizeDecimal($rawBinanceStr);

            $buildCrossValidation = function (bool $matched, string $resultCode) use (
                $ocrAmount,
                $ocrCurrency,
                $ocrData,
                $binanceAmount,
                $txCurrency,
                $expectedAmount,
                $expectedCurrency
            ): array {
                $ocrFallback = (string) ($ocrData['amount'] ?? BinanceReceiptParser::NOT_IDENTIFIED);
                $ocrDisplay = $ocrAmount !== null
                    ? (rtrim(rtrim($ocrAmount, '0'), '.') ?: '0') . ' ' . ($ocrCurrency ?? 'N/D')
                    : $ocrFallback;

                return [
                    'ocr_amount' => $ocrAmount,
                    'ocr_currency' => $ocrCurrency ?? BinanceReceiptParser::NOT_IDENTIFIED,
                    'ocr_display' => $ocrDisplay,
                    'binance_amount' => $binanceAmount,
                    'binance_currency' => $txCurrency !== '' ? $txCurrency : 'N/D',
                    'order_total' => $expectedAmount,
                    'order_currency' => $expectedCurrency,
                    'all_three_match' => $matched,
                    'result' => $resultCode,
                ];
            };

            if ($txCurrency !== 'USDT' || $expectedCurrency !== 'USDT' || $txCurrency !== $expectedCurrency) {
                $crossData = $buildCrossValidation(false, 'currency_mismatch');

                return $this->markPendingAmountMismatch(
                    $verificationRequest,
                    $order,
                    "Moneda inválida en la conciliación: Pedido [{$expectedCurrency}], Binance [{$txCurrency}], OCR [" . ($ocrCurrency ?? 'No identificado') . ']. Se requiere USDT en los tres valores.',
                    $sourceLabel,
                    $payOrder,
                    $binanceAmount,
                    $txCurrency,
                    $crossData
                );
            }

            if ($hasReceiptContext && $ocrCurrency !== 'USDT') {
                $crossData = $buildCrossValidation(false, 'currency_mismatch');

                return $this->markPendingAmountMismatch(
                    $verificationRequest,
                    $order,
                    'La moneda extraída del comprobante por OCR (' . ($ocrCurrency ?? 'No identificado') . ') no corresponde exactamente a USDT.',
                    $sourceLabel,
                    $payOrder,
                    $binanceAmount,
                    $txCurrency,
                    $crossData
                );
            }

            // 5. Validación cruzada decimal exacta: OCR === Binance === Total real del pedido (bcmath, 8 decimales)
            if ($expectedAmount === null || $binanceAmount === null || bccomp($binanceAmount, '0', 8) <= 0) {
                $crossData = $buildCrossValidation(false, 'amount_mismatch');

                return $this->markPendingAmountMismatch(
                    $verificationRequest,
                    $order,
                    'No fue posible validar con precisión decimal el importe real de Binance frente al total del pedido.',
                    $sourceLabel,
                    $payOrder,
                    $binanceAmount,
                    $txCurrency,
                    $crossData
                );
            }

            if ($hasReceiptContext && ($ocrAmount === null || bccomp($ocrAmount, '0', 8) <= 0)) {
                $crossData = $buildCrossValidation(false, 'ocr_amount_missing');

                return $this->markPendingAmountMismatch(
                    $verificationRequest,
                    $order,
                    "No se pudo identificar un importe numérico válido en el comprobante OCR frente a Binance ({$binanceAmount} {$txCurrency}) y Pedido ({$expectedAmount} {$expectedCurrency}).",
                    $sourceLabel,
                    $payOrder,
                    $binanceAmount,
                    $txCurrency,
                    $crossData
                );
            }

            $binanceMatchesOrder = bccomp($binanceAmount, $expectedAmount, 8) === 0;
            $ocrMatchesOrder = ! $hasReceiptContext || bccomp($ocrAmount, $expectedAmount, 8) === 0;
            $ocrMatchesBinance = ! $hasReceiptContext || bccomp($ocrAmount, $binanceAmount, 8) === 0;

            if (! $binanceMatchesOrder || ! $ocrMatchesOrder || ! $ocrMatchesBinance) {
                $crossData = $buildCrossValidation(false, 'amount_mismatch');
                $ocrLabel = $ocrAmount !== null ? "{$ocrAmount} " . ($ocrCurrency ?? 'N/D') : 'No identificado';

                return $this->markPendingAmountMismatch(
                    $verificationRequest,
                    $order,
                    "Discrepancia en validación cruzada de importes: OCR [{$ocrLabel}], Binance [{$binanceAmount} {$txCurrency}], Pedido [{$expectedAmount} {$expectedCurrency}].",
                    $sourceLabel,
                    $payOrder,
                    $binanceAmount,
                    $txCurrency,
                    $crossData
                );
            }

            $crossData = $buildCrossValidation(true, 'match');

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
                'cross_amount_validation' => $crossData,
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
                'result_message' => self::historyMessageForOutcome(PaymentVerificationRequest::OUTCOME_VERIFIED),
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
     * Calcula el total real del pedido en el servidor a partir de sus ítems (precio unitario * cantidad)
     * con aritmética decimal exacta (bcmath), verificando consistencia con orders.total_usdt.
     */
    private function resolveAuthoritativeOrderTotal(Order $order): ?string
    {
        $storedTotal = self::normalizeDecimal((string) $order->total_usdt);
        if ($storedTotal === null) {
            return null;
        }

        $items = $order->items()->get(['unit_price_usdt', 'quantity']);
        if ($items->isEmpty()) {
            return bccomp($storedTotal, '0', 8) > 0 ? $storedTotal : null;
        }

        $recomputed = '0.00000000';
        foreach ($items as $item) {
            $unitPrice = self::normalizeDecimal((string) $item->unit_price_usdt);
            $qty = (int) $item->quantity;
            if ($unitPrice === null || $qty <= 0 || bccomp($unitPrice, '0', 8) <= 0) {
                return null;
            }
            $lineSubtotal = bcmul($unitPrice, (string) $qty, 8);
            $recomputed = bcadd($recomputed, $lineSubtotal, 8);
        }

        if (bccomp($recomputed, $storedTotal, 8) !== 0) {
            return null;
        }

        return $recomputed;
    }

    /**
     * Order ID coincide en Binance, pero el importe recibido difiere del total del pedido.
     * Conserva el comprobante y los datos OCR para revisión administrativa sin aprobar el pedido.
     *
     * @return array{verified: bool, outcome: string, status: string, message: string}
     */
    private function markPendingAmountMismatch(
        PaymentVerificationRequest $request,
        Order $order,
        string $internalReason,
        ?string $binanceSource = null,
        ?PayOrder $payOrder = null,
        ?string $binanceAmount = null,
        ?string $currency = null,
        ?array $crossAmountValidation = null
    ): array {
        $payload = is_array($request->verification_payload) ? $request->verification_payload : [];
        if ($crossAmountValidation !== null) {
            $payload['cross_amount_validation'] = $crossAmountValidation;
        }

        $request->update([
            'status' => PaymentVerificationRequest::STATUS_RECHAZADA,
            'verification_outcome' => PaymentVerificationRequest::OUTCOME_AMOUNT_MISMATCH,
            'result_message' => self::historyMessageForOutcome(PaymentVerificationRequest::OUTCOME_AMOUNT_MISMATCH),
            'ocr_comparison_result' => 'amount_mismatch',
            'binance_order_id' => $payOrder?->merchant_trade_no ?? $request->binance_order_id,
            'binance_transaction_id' => $payOrder?->transaction_id_external ?? $request->binance_transaction_id,
            'verified_amount' => $binanceAmount ?? $request->verified_amount,
            'verified_currency' => $currency ?? $request->verified_currency,
            'binance_source' => $binanceSource ?? $request->binance_source,
            'verification_payload' => $payload ?: null,
            'failure_reason' => $internalReason,
            'checked_at' => now(),
        ]);

        $order->update([
            'status' => Order::STATUS_PENDIENTE_VERIFICACION,
            'verification_notes' => $internalReason,
        ]);

        return [
            'verified' => false,
            'outcome' => PaymentVerificationRequest::OUTCOME_AMOUNT_MISMATCH,
            'status' => Order::STATUS_PENDIENTE_VERIFICACION,
            'message' => self::customerMessageForOutcome(PaymentVerificationRequest::OUTCOME_AMOUNT_MISMATCH),
        ];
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
            'result_message' => self::historyMessageForOutcome(PaymentVerificationRequest::OUTCOME_NO_PAYMENTS),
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
            'result_message' => self::historyMessageForOutcome(PaymentVerificationRequest::OUTCOME_MISMATCH),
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
            'result_message' => self::historyMessageForOutcome(PaymentVerificationRequest::OUTCOME_UNIDENTIFIED),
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
            'result_message' => self::historyMessageForOutcome(PaymentVerificationRequest::OUTCOME_UNCONFIRMED),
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
            'result_message' => self::historyMessageForOutcome(PaymentVerificationRequest::OUTCOME_API_ERROR),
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
