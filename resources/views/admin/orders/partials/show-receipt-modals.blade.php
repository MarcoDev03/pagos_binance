@php
    $historyAttempts = $order->verificationRequests->sortBy('attempt_number');
@endphp
@foreach ($historyAttempts as $vr)
    @if ($vr->isApproved())
        @php
            $attemptTimestamp = ($vr->verified_at ?? $vr->checked_at ?? $vr->created_at)?->format('Y-m-d H:i:s') ?? '—';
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
        @endphp

        @if ($vr->hasReceiptImage())
            <div class="modal fade" id="receiptImageModal{{ $vr->id }}" tabindex="-1" aria-hidden="true" data-live-modal="receiptImageModal{{ $vr->id }}">
                <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                    <div class="modal-content">
                        <div class="modal-header">
                            <div>
                                <h5 class="modal-title fw-bold text-white">Comprobante verificado · INTENTO {{ $vr->attempt_number }}</h5>
                                <div class="small text-secondary font-mono-num">Pedido {{ $order->order_number }} · {{ $vr->receipt_original_name ?: 'Captura privada' }} · {{ $attemptTimestamp }}</div>
                            </div>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body text-center">
                            <div class="p-3 rounded border border-secondary" style="background: #12161c;">
                                <img src="{{ route('admin.orders.receipt', [$order, $vr]) }}"
                                    alt="Comprobante verificado del pedido {{ $order->order_number }}"
                                    class="img-fluid rounded border border-secondary"
                                    style="max-height: 560px; object-fit: contain;">
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-dark-outline btn-sm" data-bs-dismiss="modal">Cerrar</button>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <div class="modal fade" id="receiptOcrModal{{ $vr->id }}" tabindex="-1" aria-hidden="true" data-live-modal="receiptOcrModal{{ $vr->id }}">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <div>
                            <h5 class="modal-title fw-bold text-white">Información OCR · INTENTO {{ $vr->attempt_number }}</h5>
                            <div class="small text-secondary font-mono-num">Pedido {{ $order->order_number }} · Verificado: {{ $attemptTimestamp }}</div>
                        </div>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <div class="p-3 rounded border border-secondary mb-3" style="background: #12161c;">
                            <h6 class="fw-semibold text-warning mb-2">Datos recopilados por OCR (Tesseract)</h6>
                            <dl class="row g-2 small mb-0">
                                <dt class="col-5 text-secondary">Estado identificado</dt><dd class="col-7 text-white">{{ $ocrData['status'] ?? 'No identificado' }}</dd>
                                <dt class="col-5 text-secondary">Monto identificado</dt><dd class="col-7 font-mono-num text-warning">{{ $ocrData['amount'] ?? 'No identificado' }}</dd>
                                <dt class="col-5 text-secondary">Order ID identificado</dt><dd class="col-7 font-mono-num fw-bold text-white">{{ $vr->ocr_order_id ?? ($ocrData['order_id'] ?? 'No identificado') }}</dd>
                                <dt class="col-5 text-secondary">Método de pago</dt><dd class="col-7">{{ $ocrData['payment_method'] ?? 'No identificado' }}</dd>
                                <dt class="col-5 text-secondary">Pagado con</dt><dd class="col-7">{{ $ocrData['paid_with'] ?? 'No identificado' }}</dd>
                                <dt class="col-5 text-secondary">Alias</dt><dd class="col-7">{{ $ocrData['alias'] ?? 'No identificado' }}</dd>
                                <dt class="col-5 text-secondary">UID</dt><dd class="col-7 font-mono-num">{{ $ocrData['uid'] ?? 'No identificado' }}</dd>
                            </dl>
                        </div>

                        <div class="p-3 rounded border border-secondary mb-3" style="background: #12161c;">
                            <h6 class="fw-semibold text-warning mb-2">Transacción real confirmada en Binance</h6>
                            <dl class="row g-2 small mb-0">
                                <dt class="col-5 text-secondary">Order ID Binance</dt><dd class="col-7 font-mono-num">{{ $vr->binance_order_id ?? '—' }}</dd>
                                <dt class="col-5 text-secondary">Transaction ID</dt><dd class="col-7 font-mono-num">{{ $vr->binance_transaction_id ?? '—' }}</dd>
                                <dt class="col-5 text-secondary">Importe OCR (comprobante)</dt><dd class="col-7 font-mono-num">{{ $ocrCrossLabel }}</dd>
                                <dt class="col-5 text-secondary">Importe Binance (API)</dt><dd class="col-7 font-mono-num">{{ $binanceCrossLabel }}</dd>
                                <dt class="col-5 text-secondary">Importe Pedido (Laravel)</dt><dd class="col-7 font-mono-num text-warning">{{ $orderCrossLabel }}</dd>
                                <dt class="col-5 text-secondary">Fecha verificación</dt><dd class="col-7 font-mono-num">{{ $vr->verified_at?->format('Y-m-d H:i:s') ?? '—' }}</dd>
                            </dl>
                        </div>

                        <div class="p-3 rounded border border-secondary" style="background: #12161c;">
                            <h6 class="fw-semibold text-secondary mb-2">Texto original reconocido por OCR</h6>
                            <pre class="small font-mono-num text-secondary mb-0 p-2 rounded" style="background: #0b0e11; max-height: 180px; overflow-y: auto; white-space: pre-wrap;">{{ $vr->ocr_raw_text ?: 'Sin texto OCR registrado.' }}</pre>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-dark-outline btn-sm" data-bs-dismiss="modal">Cerrar</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endforeach
