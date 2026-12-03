@props(['status'])

@php
    $upper = strtoupper((string) $status);
    $badgeClass = match (true) {
        in_array($upper, ['COMPLETED', 'SUCCESS', 'CONNECTED', 'FILLED', 'PAID', 'CONFIRMED', 'ACTIVO', '1'], true) => 'badge-soft-success',
        in_array($upper, ['PENDING', 'RUNNING', 'INITIAL', 'TRADING', 'NEW', 'PARTIALLY_FILLED', 'PROCESSING', 'PENDING_TEST'], true) => 'badge-soft-warning',
        in_array($upper, ['CANCELLED', 'CANCELED', 'FAILED', 'ERROR', 'REJECTED', 'FAILURE', 'EXPIRED', 'INACTIVO', '0'], true) => 'badge-soft-danger',
        in_array($upper, ['BUY', 'IN', 'DEPOSIT', 'PAY_INCOME', 'PRODUCTION'], true) => 'badge-soft-info',
        default => 'badge-soft-muted',
    };
@endphp

<span class="badge {{ $badgeClass }} fw-semibold">{{ $upper }}</span>
