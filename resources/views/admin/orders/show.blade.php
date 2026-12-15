@extends('layouts.admin')

@section('title', 'Pedido ' . $order->order_number)
@section('page-title', 'Detalle de Pedido ' . $order->order_number)
@section('page-subtitle', 'Verificación respaldada por la respuesta oficial de Binance Pay')

@section('page-actions')
    <a href="{{ route('admin.orders.index') }}" class="btn btn-dark-outline btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Volver
    </a>
    @if ($order->status === \App\Models\Order::STATUS_VERIFICADO)
        <form method="POST" action="{{ route('admin.orders.complete', $order) }}" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-success btn-sm">
                <i class="bi bi-check2-circle me-1"></i> Marcar como COMPLETADO
            </button>
        </form>
    @endif
    @if (! $order->isPaid())
        <form method="POST" action="{{ route('admin.orders.retry', $order) }}" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-binance btn-sm">
                <i class="bi bi-shield-check me-1"></i> Reintentar verificación contra MySQL/Binance
            </button>
        </form>
    @endif
@endsection

@section('content')
    <div class="row g-4">
        <div class="col-12 col-lg-6">
            <div class="bn-card mb-4">
                <div class="bn-card-header">
                    <h2 class="bn-card-title">Información del pedido</h2>
                    <x-admin.status-badge :status="$order->status" />
                </div>
                <div class="bn-card-body small">
                    <dl class="row g-2 mb-0">
                        <dt class="col-5 text-secondary">Nº Pedido</dt><dd class="col-7 font-mono-num text-white">{{ $order->order_number }}</dd>
                        <dt class="col-5 text-secondary">Cliente</dt><dd class="col-7">{{ $order->user?->name }} ({{ $order->user?->email }})</dd>
                        <dt class="col-5 text-secondary">Total</dt><dd class="col-7 font-mono-num text-warning fw-bold">{{ rtrim(rtrim((string) $order->total_usdt, '0'), '.') }} {{ $order->currency ?: 'USDT' }}</dd>
                        <dt class="col-5 text-secondary">Estado del pago</dt><dd class="col-7"><x-admin.status-badge :status="$order->paymentStatusLabel()" /></dd>
                        <dt class="col-5 text-secondary">Intentos utilizados</dt><dd class="col-7 font-mono-num text-white">{{ $order->verificationAttemptsUsed() }} / {{ $order->maxVerificationAttempts() }}</dd>
                        <dt class="col-5 text-secondary">Intentos restantes</dt>
                        <dd class="col-7 font-mono-num">
                            {{ $order->remainingVerificationAttempts() }}
                            @if ($order->hasExhaustedVerificationAttempts())
                                <span class="badge badge-soft-danger ms-1">Agotados</span>
                            @endif
                        </dd>
                        <dt class="col-5 text-secondary">Código enviado</dt><dd class="col-7 font-mono-num">{{ $order->submitted_transaction_code ?? '—' }}</dd>
                        <dt class="col-5 text-secondary">Fecha compra</dt><dd class="col-7 font-mono-num">{{ $order->created_at?->format('Y-m-d H:i:s') }}</dd>
                        <dt class="col-5 text-secondary">Fecha pago</dt><dd class="col-7 font-mono-num">{{ $order->paid_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
                        <dt class="col-5 text-secondary">Fecha verificación</dt><dd class="col-7 font-mono-num">{{ $order->verified_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
                        <dt class="col-5 text-secondary">Notas</dt><dd class="col-7">{{ $order->verification_notes ?? '—' }}</dd>
                    </dl>
                </div>
            </div>

            <div class="bn-card">
                <div class="bn-card-header">
                    <h2 class="bn-card-title">Productos adquiridos</h2>
                </div>
                <div class="table-responsive">
                    <table class="table table-binance">
                        <thead>
                            <tr>
                                <th>Producto</th>
                                <th class="text-center">Cant.</th>
                                <th class="text-end">Precio Unit.</th>
                                <th class="text-end">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($order->items as $item)
                                <tr>
                                    <td class="text-white">{{ $item->product_name }}</td>
                                    <td class="text-center font-mono-num">{{ $item->quantity }}</td>
                                    <td class="text-end font-mono-num">{{ rtrim(rtrim((string) $item->unit_price_usdt, '0'), '.') }} USDT</td>
                                    <td class="text-end font-mono-num text-warning">{{ rtrim(rtrim((string) $item->subtotal_usdt, '0'), '.') }} USDT</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="bn-card mb-4">
                <div class="bn-card-header">
                    <h2 class="bn-card-title">Transacción oficial de Binance asociada</h2>
                </div>
                <div class="bn-card-body small">
                    @if ($order->payTransaction)
                        @php $tx = $order->payTransaction; $po = $tx->payOrder; @endphp
                        <dl class="row g-2 mb-3">
                            <dt class="col-5 text-secondary">transactionId</dt><dd class="col-7 font-mono-num text-white">{{ $po?->transaction_id_external ?? $tx->external_id }}</dd>
                            <dt class="col-5 text-secondary">Order ID</dt><dd class="col-7 font-mono-num">{{ $po?->merchant_trade_no ?? $tx->order_number ?? '—' }}</dd>
                            <dt class="col-5 text-secondary">Remitente</dt><dd class="col-7">{{ $po?->payerNameDisplay() }} ({{ $po?->payerIdDisplay() }})</dd>
                            <dt class="col-5 text-secondary">Destinatario</dt><dd class="col-7">{{ $po?->receiverIdDisplay() }}</dd>
                            <dt class="col-5 text-secondary">Importe recibido</dt><dd class="col-7 font-mono-num text-success">+{{ number_format((float) $tx->amount, 8) }} {{ $po?->currency ?? $tx->asset?->symbol }}</dd>
                            <dt class="col-5 text-secondary">Fecha Binance</dt><dd class="col-7 font-mono-num">{{ $tx->transaction_date?->format('Y-m-d H:i:s') }}</dd>
                        </dl>
                        <a href="{{ route('admin.transactions.show', $tx) }}" class="btn btn-dark-outline btn-sm">
                            <i class="bi bi-box-arrow-up-right me-1"></i> Ver transacción completa y JSON
                        </a>
                    @else
                        <p class="text-secondary mb-0">Este pedido aún no tiene una transacción verificada asociada.</p>
                    @endif
                </div>
            </div>

            <div class="bn-card mb-4">
                <div class="bn-card-header">
                    <h2 class="bn-card-title">Historial de solicitudes y comprobantes OCR</h2>
                    <span class="badge {{ $order->hasExhaustedVerificationAttempts() ? 'badge-soft-danger' : 'badge-soft-info' }} font-mono-num">
                        {{ $order->verificationAttemptsUsed() }}/{{ $order->maxVerificationAttempts() }} intentos
                    </span>
                </div>
                <div class="bn-card-body">
                    @forelse ($order->verificationRequests as $vr)
                        @php
                            $ocrData = is_array($vr->ocr_extracted_data) ? $vr->ocr_extracted_data : [];
                            $crossAmounts = is_array($vr->verification_payload['cross_amount_validation'] ?? null)
                                ? $vr->verification_payload['cross_amount_validation']
                                : null;
                            $fmtNum = static fn (?string $val, ?string $curr): string => $val !== null
                                ? ((rtrim(rtrim($val, '0'), '.') ?: '0') . ' ' . ($curr ?: 'USDT'))
                                : '—';
                            $ocrCrossLabel = $crossAmounts
                                ? ($crossAmounts['ocr_display'] ?? 'No identificado')
                                : ($ocrData['amount'] ?? 'No identificado');
                            $binanceCrossLabel = $crossAmounts
                                ? $fmtNum($crossAmounts['binance_amount'] ?? null, $crossAmounts['binance_currency'] ?? null)
                                : ($vr->verified_amount !== null ? $fmtNum((string) $vr->verified_amount, $vr->verified_currency) : '—');
                            $orderCrossLabel = $crossAmounts
                                ? $fmtNum($crossAmounts['order_total'] ?? null, $crossAmounts['order_currency'] ?? null)
                                : $fmtNum((string) $order->total_usdt, $order->currency ?: 'USDT');
                            $comparisonLabel = match ($vr->ocr_comparison_result) {
                                'match' => 'Coincide',
                                'mismatch' => 'No coincide',
                                'no_payments' => 'Sin pagos recientes',
                                'unidentified' => 'No identificado',
                                'duplicate' => 'Transacción duplicada',
                                'amount_mismatch' => 'Importe diferente',
                                'currency_mismatch' => 'Moneda diferente',
                                'receiver_mismatch' => 'Destinatario distinto',
                                'unconfirmed' => 'Aún no confirmado',
                                'api_error' => 'Error de conexión Binance',
                                default => $vr->verification_outcome ?? 'Pendiente',
                            };
                        @endphp
                        <div class="p-3 rounded border border-secondary mb-2" style="background: #12161c;">
                            <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                <span class="font-mono-num small text-white">
                                    {{ $vr->ocr_order_id ?: ($vr->submitted_code ?: 'ID de orden no identificado') }}
                                </span>
                                <div class="d-flex align-items-center gap-2">
                                    @if ($vr->hasReceiptImage() || ! empty($ocrData) || ! empty($vr->ocr_raw_text))
                                        <button type="button"
                                            class="btn btn-dark-outline btn-sm py-0 px-2"
                                            data-bs-toggle="modal"
                                            data-bs-target="#receiptInspectionModal{{ $vr->id }}">
                                            <i class="bi bi-eye me-1"></i> Ver comprobante
                                        </button>
                                    @endif
                                    <x-admin.status-badge :status="$vr->status" />
                                </div>
                            </div>
                            <div class="small text-secondary">
                                Intento #{{ $vr->attempt_number }} · Solicitado: <span class="font-mono-num">{{ $vr->created_at?->format('Y-m-d H:i:s') }}</span>
                                @if ($vr->checked_at)
                                    · Revisado: <span class="font-mono-num">{{ $vr->checked_at->format('Y-m-d H:i:s') }}</span>
                                @endif
                            </div>
                            @if ($vr->ocr_comparison_result || $vr->binance_source)
                                <div class="small text-secondary mt-1">
                                    Resultado OCR/API: <span class="text-white">{{ $comparisonLabel }}</span>
                                    @if ($vr->binance_source)
                                        · Fuente: <span class="font-mono-num">{{ $vr->binance_source }}</span>
                                    @endif
                                </div>
                            @endif
                            @if ($crossAmounts)
                                <div class="small font-mono-num text-secondary mt-1">
                                    Importes → OCR: <span class="text-white">{{ $ocrCrossLabel }}</span> · Binance: <span class="text-white">{{ $binanceCrossLabel }}</span> · Pedido: <span class="text-warning">{{ $orderCrossLabel }}</span>
                                </div>
                            @endif
                            @if ($vr->failure_reason)
                                <div class="small text-warning mt-1">{{ $vr->failure_reason }}</div>
                            @endif
                        </div>

                        @if ($vr->hasReceiptImage() || ! empty($ocrData) || ! empty($vr->ocr_raw_text))
                            <div class="modal fade" id="receiptInspectionModal{{ $vr->id }}" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <div>
                                                <h5 class="modal-title fw-bold text-white">Comprobante e Información OCR · Intento #{{ $vr->attempt_number }}</h5>
                                                <div class="small text-secondary font-mono-num">Pedido {{ $order->order_number }} · {{ $vr->receipt_original_name ?: 'Captura privada' }}</div>
                                            </div>
                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="row g-4">
                                                <div class="col-12 col-lg-5 text-center">
                                                    <div class="p-3 rounded border border-secondary h-100" style="background: #12161c;">
                                                        <div class="small fw-semibold text-white mb-2">Captura original recibida</div>
                                                        @if ($vr->hasReceiptImage())
                                                            <img src="{{ route('admin.orders.receipt', [$order, $vr]) }}"
                                                                alt="Comprobante del pedido {{ $order->order_number }}"
                                                                class="img-fluid rounded border border-secondary"
                                                                style="max-height: 460px; object-fit: contain;">
                                                        @else
                                                            <p class="small text-secondary mb-0">Sin archivo de imagen adjunto.</p>
                                                        @endif
                                                    </div>
                                                </div>
                                                <div class="col-12 col-lg-7">
                                                    <div class="p-3 rounded border border-secondary mb-3" style="background: #12161c;">
                                                        <h6 class="fw-semibold text-warning mb-2">Datos extraídos por OCR</h6>
                                                        <dl class="row g-2 small mb-0">
                                                            <dt class="col-4 text-secondary">Estado</dt><dd class="col-8 text-white">{{ $ocrData['status'] ?? 'No identificado' }}</dd>
                                                            <dt class="col-4 text-secondary">Importe</dt><dd class="col-8 font-mono-num text-warning">{{ $ocrData['amount'] ?? 'No identificado' }}</dd>
                                                            <dt class="col-4 text-secondary">Moneda</dt><dd class="col-8 font-mono-num">{{ $ocrData['currency'] ?? 'No identificado' }}</dd>
                                                            <dt class="col-4 text-secondary">Alias</dt><dd class="col-8">{{ $ocrData['alias'] ?? 'No identificado' }}</dd>
                                                            <dt class="col-4 text-secondary">UID</dt><dd class="col-8 font-mono-num">{{ $ocrData['uid'] ?? 'No identificado' }}</dd>
                                                            <dt class="col-4 text-secondary">ID de orden</dt><dd class="col-8 font-mono-num fw-bold text-white">{{ $vr->ocr_order_id ?? ($ocrData['order_id'] ?? 'No identificado') }}</dd>
                                                            <dt class="col-4 text-secondary">Método de pago</dt><dd class="col-8">{{ $ocrData['payment_method'] ?? 'No identificado' }}</dd>
                                                            <dt class="col-4 text-secondary">Pagado con</dt><dd class="col-8">{{ $ocrData['paid_with'] ?? 'No identificado' }}</dd>
                                                        </dl>
                                                    </div>

                                                    <div class="p-3 rounded border border-secondary mb-3" style="background: #12161c;">
                                                        <h6 class="fw-semibold text-warning mb-2">Conciliación con Binance</h6>
                                                        <dl class="row g-2 small mb-0">
                                                            <dt class="col-4 text-secondary">Resultado</dt><dd class="col-8 text-white">{{ $comparisonLabel }}</dd>
                                                            <dt class="col-4 text-secondary">Estado final</dt><dd class="col-8"><x-admin.status-badge :status="$vr->status" /></dd>
                                                            <dt class="col-4 text-secondary">Fuente consultada</dt><dd class="col-8 font-mono-num">{{ $vr->binance_source ?? '—' }}</dd>
                                                            <dt class="col-4 text-secondary">Order ID Binance</dt><dd class="col-8 font-mono-num">{{ $vr->binance_order_id ?? '—' }}</dd>
                                                            <dt class="col-4 text-secondary">Transaction ID</dt><dd class="col-8 font-mono-num">{{ $vr->binance_transaction_id ?? '—' }}</dd>
                                                            <dt class="col-4 text-secondary">Importe OCR (comprobante)</dt><dd class="col-8 font-mono-num">{{ $ocrCrossLabel }}</dd>
                                                            <dt class="col-4 text-secondary">Importe Binance (API)</dt><dd class="col-8 font-mono-num">{{ $binanceCrossLabel }}</dd>
                                                            <dt class="col-4 text-secondary">Importe Pedido (Laravel)</dt><dd class="col-8 font-mono-num text-warning">{{ $orderCrossLabel }}</dd>
                                                            <dt class="col-4 text-secondary">Validación 3 importes</dt><dd class="col-8">
                                                                @if ($crossAmounts)
                                                                    <span class="badge {{ ($crossAmounts['all_three_match'] ?? false) ? 'badge-soft-success' : 'badge-soft-danger' }}">
                                                                        {{ ($crossAmounts['all_three_match'] ?? false) ? 'Coinciden los 3 importes (USDT)' : 'No coinciden' }}
                                                                    </span>
                                                                @else
                                                                    —
                                                                @endif
                                                            </dd>
                                                            <dt class="col-4 text-secondary">Fecha verificación</dt><dd class="col-8 font-mono-num">{{ $vr->verified_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
                                                        </dl>
                                                    </div>

                                                    <div class="p-3 rounded border border-secondary" style="background: #12161c;">
                                                        <h6 class="fw-semibold text-secondary mb-2">Texto original reconocido por OCR</h6>
                                                        <pre class="small font-mono-num text-secondary mb-0 p-2 rounded" style="background: #0b0e11; max-height: 180px; overflow-y: auto; white-space: pre-wrap;">{{ $vr->ocr_raw_text ?: 'Sin texto OCR registrado.' }}</pre>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-dark-outline btn-sm" data-bs-dismiss="modal">Cerrar</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    @empty
                        <p class="small text-secondary mb-0">Sin solicitudes de verificación registradas.</p>
                    @endforelse
                </div>
            </div>

            @if (! $order->isPaid())
                <div class="bn-card">
                    <div class="bn-card-header">
                        <h2 class="bn-card-title text-danger">Acciones administrativas sobre el pedido</h2>
                    </div>
                    <div class="bn-card-body">
                        <form method="POST" action="{{ route('admin.orders.reject', $order) }}" class="mb-3">
                            @csrf
                            <div class="mb-2">
                                <label class="form-label">Motivo de rechazo</label>
                                <input type="text" name="reason" class="form-control form-control-sm" placeholder="Ej. Código inexistente o monto inválido" required>
                            </div>
                            <button type="submit" class="btn btn-outline-danger btn-sm">Marcar como RECHAZADO</button>
                        </form>
                        @if ($order->status !== \App\Models\Order::STATUS_CANCELADO)
                            <div class="border-top border-secondary pt-3">
                                <form method="POST" action="{{ route('admin.orders.cancel', $order) }}" onsubmit="return confirm('¿Cancelar este pedido no pagado?');">
                                    @csrf
                                    <input type="hidden" name="reason" value="Cancelado manualmente por el administrador.">
                                    <button type="submit" class="btn btn-dark-outline btn-sm text-secondary">
                                        <i class="bi bi-slash-circle me-1"></i> Cancelar pedido
                                    </button>
                                </form>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
