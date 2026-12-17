<div class="bn-card-header">
    <div>
        <h2 class="bn-card-title mb-1">Historial de verificaciones</h2>
        <div class="small text-secondary font-mono-num">
            PEDIDO: {{ $order->order_number }} · Intentos realizados: {{ $order->verificationAttemptsUsed() }}/{{ $order->maxVerificationAttempts() }}
        </div>
    </div>
    <span class="badge {{ $order->hasExhaustedVerificationAttempts() ? 'badge-soft-danger' : 'badge-soft-info' }} font-mono-num">
        {{ $order->verificationAttemptsUsed() }}/{{ $order->maxVerificationAttempts() }}
    </span>
</div>
<div class="bn-card-body">
    @php
        $historyAttempts = $order->verificationRequests->sortBy('attempt_number');
    @endphp
    @forelse ($historyAttempts as $vr)
        @php
            $attemptTimestamp = ($vr->verified_at ?? $vr->checked_at ?? $vr->created_at)?->format('Y-m-d H:i:s') ?? '—';
            $resultText = $vr->displayResultMessage();
        @endphp
        <div class="p-3 rounded border border-secondary mb-2" style="background: #12161c;">
            <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                <span class="font-mono-num small fw-bold text-white">INTENTO {{ $vr->attempt_number }}</span>
                <x-admin.status-badge :status="$vr->status" />
            </div>
            <div class="small {{ $vr->isApproved() ? 'text-success fw-semibold' : 'text-warning' }}">
                {{ $resultText }}
            </div>
            <div class="small text-secondary font-mono-num mt-1">
                {{ $attemptTimestamp }}
            </div>

            @if ($vr->isApproved())
                <div class="d-flex flex-wrap gap-2 mt-2 pt-2 border-top border-secondary">
                    @if ($vr->hasReceiptImage())
                        <button type="button"
                            class="btn btn-dark-outline btn-sm py-1 px-2"
                            data-bs-toggle="modal"
                            data-bs-target="#receiptImageModal{{ $vr->id }}">
                            <i class="bi bi-image me-1"></i> Ver comprobante
                        </button>
                    @endif
                    <button type="button"
                        class="btn btn-dark-outline btn-sm py-1 px-2"
                        data-bs-toggle="modal"
                        data-bs-target="#receiptOcrModal{{ $vr->id }}">
                        <i class="bi bi-file-earmark-text me-1"></i> Ver información OCR
                    </button>
                </div>
            @endif
        </div>
    @empty
        <p class="small text-secondary mb-0">Sin intentos de verificación registrados.</p>
    @endforelse
</div>
