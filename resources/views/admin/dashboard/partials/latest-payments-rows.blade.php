@forelse ($latestVerifiedPayments as $paidOrder)
    <tr>
        <td class="font-mono-num small">
            <span class="text-white fw-semibold">{{ $paidOrder->order_number }}</span>
            <div class="text-secondary" style="font-size: 0.72rem;">{{ $paidOrder->user?->name ?? 'Cliente' }}</div>
        </td>
        <td class="font-mono-num small text-secondary">
            {{ $paidOrder->submitted_transaction_code ?: ($paidOrder->payTransaction?->external_id ?? '—') }}
        </td>
        <td class="text-end font-mono-num text-success fw-semibold small">
            +{{ rtrim(rtrim((string) $paidOrder->total_usdt, '0'), '.') }} {{ $paidOrder->currency ?: 'USDT' }}
        </td>
        <td class="font-mono-num small text-secondary">
            {{ $paidOrder->verified_at?->format('Y-m-d H:i') ?? $paidOrder->paid_at?->format('Y-m-d H:i') ?? '—' }}
        </td>
    </tr>
@empty
    <x-admin.empty-state colspan="4" title="Sin pagos verificados" message="Cuando un pago de cliente coincida en Binance aparecerá aquí." />
@endforelse
