@forelse ($transfers as $transfer)
    <tr data-transfer-id="{{ $transfer->id }}">
        <td class="text-end font-mono-num fw-semibold text-success">
            +{{ rtrim(rtrim((string) $transfer->amount, '0'), '.') }}
        </td>
        <td class="fw-semibold text-white">{{ $transfer->coin }}</td>
        <td>
            <x-admin.status-badge :status="$transfer->status_label" />
            <div class="small text-secondary mt-1" style="font-size: 0.72rem;">
                {{ $transfer->statusDisplayLabel() }} ({{ $transfer->status_code }})
            </div>
        </td>
        <td class="font-mono-num small text-secondary text-nowrap">
            {{ $transfer->transferred_at?->format('Y-m-d H:i:s') ?? '—' }}
        </td>
        <td class="font-mono-num small text-secondary text-nowrap">
            {{ $transfer->completed_at?->format('Y-m-d H:i:s') ?? '—' }}
        </td>
        <td class="font-mono-num small text-white">{{ $transfer->binance_deposit_id }}</td>
        <td class="small font-mono-num text-white">{{ $transfer->network ?: '—' }}</td>
        <td class="small">
            <div class="font-mono-num text-white">{{ $transfer->tx_id ?? '—' }}</div>
            @if ($transfer->hasVerifiableReference())
                <div class="font-mono-num text-success" style="font-size: 0.74rem;">Ref: {{ $transfer->verifiable_reference }}</div>
            @endif
        </td>
        <td class="small">
            <span class="{{ $transfer->source_address ? 'text-white font-mono-num' : 'text-secondary' }}">
                {{ $transfer->senderDisplay() }}
            </span>
        </td>
    </tr>
@empty
    <x-admin.empty-state
        colspan="9"
        title="No se encontraron transferencias en Binance"
        message="Pulsa «Actualizar transferencias (USDT · 90d)» para consultar GET /sapi/v1/capital/deposit/hisrec (últimos 90 días, coin=USDT)."
    />
@endforelse
