@forelse ($orders as $order)
    <tr data-order-id="{{ $order->id }}">
        <td class="font-mono-num small text-white">{{ $order->order_number }}</td>
        <td class="small">
            <div class="text-white">{{ $order->user?->name }}</div>
            <div class="text-secondary" style="font-size: 0.74rem;">{{ $order->user?->email }}</div>
        </td>
        <td class="small">
            @foreach ($order->items as $item)
                <div>{{ $item->quantity }}x {{ $item->product_name }}</div>
            @endforeach
        </td>
        <td class="text-end font-mono-num fw-semibold text-warning">{{ rtrim(rtrim((string) $order->total_usdt, '0'), '.') }} {{ $order->currency ?: 'USDT' }}</td>
        <td class="font-mono-num small">
            {{ $order->submitted_transaction_code ?? '—' }}
            @if ($order->latestVerificationRequest?->hasReceiptImage())
                <span class="badge badge-soft-info ms-1" title="Incluye captura OCR">OCR</span>
            @endif
        </td>
        <td><x-admin.status-badge :status="$order->status" /></td>
        <td><x-admin.status-badge :status="$order->paymentStatusLabel()" /></td>
        <td class="small">
            <div class="font-mono-num text-white">{{ $order->verificationAttemptsUsed() }} / {{ $order->maxVerificationAttempts() }}</div>
            <div class="text-secondary" style="font-size: 0.74rem;">Restantes: {{ $order->remainingVerificationAttempts() }}</div>
            @if ($order->hasExhaustedVerificationAttempts())
                <span class="badge badge-soft-danger mt-1">Agotado</span>
            @endif
        </td>
        <td class="font-mono-num small text-secondary">{{ $order->created_at?->format('Y-m-d H:i:s') }}</td>
        <td class="font-mono-num small text-secondary">{{ $order->verified_at?->format('Y-m-d H:i:s') ?? '—' }}</td>
        <td class="text-end text-nowrap">
            <div class="d-inline-flex align-items-center justify-content-end gap-1">
                <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-dark-outline btn-sm">
                    <i class="bi bi-eye me-1"></i> Detalle
                </a>
                <button type="button"
                    class="btn btn-outline-danger btn-sm btn-delete-order"
                    data-bs-toggle="modal"
                    data-bs-target="#deleteOrderModal"
                    data-delete-url="{{ route('admin.orders.destroy', $order) }}"
                    data-order-number="{{ $order->order_number }}"
                    title="Eliminar pedido"
                    aria-label="Eliminar pedido {{ $order->order_number }}">
                    <i class="bi bi-trash"></i>
                </button>
            </div>
        </td>
    </tr>
@empty
    <x-admin.empty-state colspan="11" title="Sin pedidos registrados" message="Aún no se han realizado compras desde la tienda." />
@endforelse
