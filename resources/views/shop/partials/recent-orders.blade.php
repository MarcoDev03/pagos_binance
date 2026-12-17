@foreach ($recentOrders as $ord)
    <a href="{{ route('compras.orders.show', $ord) }}" class="list-group-item list-group-item-action bg-transparent border-secondary px-3 py-2">
        <div class="d-flex justify-content-between align-items-center">
            <span class="font-mono-num small text-white">{{ $ord->order_number }}</span>
            <x-admin.status-badge :status="$ord->status" />
        </div>
        <div class="small text-secondary mt-1 d-flex justify-content-between">
            <span class="font-mono-num text-warning">{{ rtrim(rtrim((string) $ord->total_usdt, '0'), '.') ?: '0' }} USDT</span>
            <span class="font-mono-num">{{ $ord->created_at?->format('d/m H:i') }}</span>
        </div>
    </a>
@endforeach
