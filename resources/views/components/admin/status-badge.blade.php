@props(['status'])

@php
    $upper = mb_strtoupper((string) $status, 'UTF-8');
    $badgeClass = match (true) {
        in_array($upper, ['COMPLETED', 'SUCCESS', 'CONNECTED', 'FILLED', 'PAID', 'CONFIRMED', 'ACTIVO', '1', 'PAGADO', 'PAGO VERIFICADO', 'VERIFICADO', 'COMPLETADO', 'APROBADA', 'DISPONIBLE'], true) => 'badge-soft-success',
        in_array($upper, ['PENDING', 'RUNNING', 'INITIAL', 'TRADING', 'NEW', 'PARTIALLY_FILLED', 'PROCESSING', 'PENDING_TEST', 'PENDIENTE DE PAGO', 'PENDIENTE DE VERIFICACIÓN', 'PENDIENTE', 'CREDITED_CANNOT_WITHDRAW', 'WAITING_USER_CONFIRM', 'NO CONFIRMADO (SIN PAGO)', 'PAGO AÚN NO CONFIRMADO'], true) => 'badge-soft-warning',
        in_array($upper, ['CANCELLED', 'CANCELED', 'FAILED', 'ERROR', 'REJECTED', 'FAILURE', 'EXPIRED', 'INACTIVO', '0', 'RECHAZADO', 'RECHAZADA', 'NO VERIFICADO', 'CANCELADO', 'AGOTADO', 'WRONG_DEPOSIT'], true) => 'badge-soft-danger',
        in_array($upper, ['BUY', 'IN', 'DEPOSIT', 'PAY_INCOME', 'PRODUCTION', 'VERIFICANDO', 'VERIFICANDO PAGO', 'PAGO RECIBIDO'], true) => 'badge-soft-info',
        default => 'badge-soft-muted',
    };
@endphp

<span class="badge {{ $badgeClass }} fw-semibold">{{ $upper }}</span>
