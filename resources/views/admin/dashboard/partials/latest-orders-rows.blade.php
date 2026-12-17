@forelse ($latestOrders as $ord)
    <tr>
        <td class="font-mono-num small">
            @can('orders.manage')
                <a href="{{ route('admin.orders.show', $ord) }}" class="text-white text-decoration-none fw-semibold">
                    {{ $ord->order_number }}
                </a>
            @else
                <span class="text-white fw-semibold">{{ $ord->order_number }}</span>
            @endcan
            <div class="text-secondary" style="font-size: 0.72rem;">{{ $ord->created_at?->format('Y-m-d H:i') }}</div>
        </td>
        <td class="small">
            <div class="text-white">{{ $ord->user?->name ?? 'Cliente' }}</div>
            <div class="text-secondary" style="font-size: 0.72rem;">{{ $ord->items->count() }} producto(s)</div>
        </td>
        <td class="text-end font-mono-num text-warning fw-semibold small">
            {{ rtrim(rtrim((string) $ord->total_usdt, '0'), '.') }} {{ $ord->currency ?: 'USDT' }}
        </td>
        <td><x-admin.status-badge :status="$ord->status" /></td>
    </tr>
@empty
    <x-admin.empty-state colspan="4" title="Sin pedidos recientes" message="Aún no hay pedidos registrados en la tienda." />
@endforelse
