@forelse ($sales as $sale)
    <tr data-sale-id="{{ $sale->id }}">
        <td class="font-mono-num small text-white">{{ $sale->order_number }}</td>
        <td class="small">
            <div class="text-white">{{ $sale->user?->name ?? 'Cliente' }}</div>
            <div class="text-secondary" style="font-size: 0.74rem;">{{ $sale->user?->email }}</div>
        </td>
        <td class="small">
            @foreach ($sale->items as $item)
                <div>{{ $item->quantity }}x {{ $item->product_name }}</div>
            @endforeach
        </td>
        <td class="text-end font-mono-num fw-semibold text-success">
            {{ rtrim(rtrim((string) $sale->total_usdt, '0'), '.') }} {{ $sale->currency ?: 'USDT' }}
        </td>
        <td class="small">
            <x-admin.status-badge :status="$sale->paymentStatusLabel()" />
            @if ($sale->submitted_transaction_code)
                <div class="font-mono-num text-secondary mt-1" style="font-size: 0.72rem;">
                    {{ $sale->submitted_transaction_code }}
                </div>
            @endif
        </td>
        <td><x-admin.status-badge :status="$sale->status" /></td>
        <td class="font-mono-num small text-secondary">{{ $sale->verified_at?->format('Y-m-d H:i') ?? $sale->paid_at?->format('Y-m-d H:i') ?? '—' }}</td>
        <td class="text-end text-nowrap">
            @if ($sale->status === \App\Models\Order::STATUS_VERIFICADO)
                <form method="POST" action="{{ route('admin.orders.complete', $sale) }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-success btn-sm">
                        <i class="bi bi-check2-circle me-1"></i> Completar
                    </button>
                </form>
            @endif
            <a href="{{ route('admin.orders.show', $sale) }}" class="btn btn-dark-outline btn-sm">
                <i class="bi bi-eye me-1"></i> Ver pedido
            </a>
        </td>
    </tr>
@empty
    <x-admin.empty-state colspan="8" title="Sin ventas confirmadas aún" message="Las ventas aparecerán aquí automáticamente en cuanto se verifique un pago en Binance." />
@endforelse
