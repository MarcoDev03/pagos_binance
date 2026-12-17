@forelse ($transactions as $tx)
    @php
        $pay = $tx->payOrder;
        $isOut = $tx->direction === 'OUT';
        $extra = $pay?->extra_info ?? [];
        $fundsDetail = $extra['fundsDetail'] ?? null;
    @endphp
    <tr data-tx-id="{{ $tx->id }}">
        <td class="font-mono-num small text-secondary text-nowrap">
            {{ $tx->transaction_date?->format('Y-m-d H:i:s') ?? '—' }}
        </td>
        <td>
            <span class="badge badge-soft-yellow">{{ $pay?->order_type ?? $tx->transaction_type }}</span>
            <span class="d-block small text-secondary mt-1">{{ $isOut ? 'Enviado' : 'Recibido' }}</span>
        </td>
        <td>
            <div class="small text-white">{{ $pay?->payerNameDisplay() ?? '—' }}</div>
            @if ($pay?->payer_identifier)
                <div class="font-mono-num text-secondary" style="font-size: 0.74rem;">ID: {{ $pay->payer_identifier }}</div>
            @endif
        </td>
        <td>
            <div class="small text-white">{{ $pay?->receiverNameDisplay() ?? '—' }}</div>
            @if ($pay?->receiver_identifier)
                <div class="font-mono-num text-secondary" style="font-size: 0.74rem;">ID: {{ $pay->receiver_identifier }}</div>
            @endif
        </td>
        <td class="text-end font-mono-num fw-semibold {{ $isOut ? 'text-danger' : 'text-success' }}">
            {{ $isOut ? '-' : '+' }}{{ number_format((float) $tx->amount, 8) }}
        </td>
        <td class="fw-semibold text-white">{{ $pay?->currency ?? $tx->asset?->symbol ?? '—' }}</td>
        <td>
            @if ($pay?->order_status)
                <x-admin.status-badge :status="$pay->order_status" />
            @else
                <span class="badge badge-soft-muted" title="El endpoint GET /sapi/v1/pay/transactions no devuelve campo status para este movimiento">No informado</span>
            @endif
        </td>
        <td>
            <div class="font-mono-num small text-white" title="transactionId">
                {{ $pay?->transaction_id_external ?? $tx->external_id }}
            </div>
            @if ($pay?->merchant_trade_no || $tx->order_number)
                <div class="font-mono-num text-secondary" style="font-size: 0.74rem;" title="Order ID">
                    Order: {{ $pay?->merchant_trade_no ?? $tx->order_number }}
                </div>
            @endif
        </td>
        <td class="small text-secondary" style="max-width: 220px;">
            @if ($pay?->wallet_type)
                <div><span class="text-white">Billetera:</span> {{ $pay->wallet_type }}</div>
            @endif
            @if ($pay?->note ?: $pay?->product_name)
                <div class="text-truncate" title="{{ $pay?->note ?: $pay?->product_name }}">
                    <span class="text-white">Nota:</span> {{ $pay?->note ?: $pay?->product_name }}
                </div>
            @endif
            @if (is_array($fundsDetail) && count($fundsDetail) > 0)
                <div class="font-mono-num" style="font-size: 0.73rem;">
                    Fondos:
                    @foreach ($fundsDetail as $fd)
                        {{ ($fd['amount'] ?? '') . ' ' . ($fd['currency'] ?? '') }}@if (! $loop->last), @endif
                    @endforeach
                </div>
            @endif
            @if (! $pay?->wallet_type && ! ($pay?->note ?: $pay?->product_name) && empty($fundsDetail))
                —
            @endif
        </td>
        <td class="text-end">
            <a href="{{ route('admin.transactions.show', $tx) }}" class="btn btn-dark-outline btn-sm">
                <i class="bi bi-eye me-1"></i> Ver
            </a>
        </td>
    </tr>
@empty
    <x-admin.empty-state
        colspan="10"
        title="Sin transacciones de Binance Pay almacenadas"
        message="Pulsa «Sincronizar desde Binance» para consultar GET /sapi/v1/pay/transactions con tus credenciales configuradas."
    />
@endforelse
