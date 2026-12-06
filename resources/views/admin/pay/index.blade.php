@extends('layouts.admin')

@section('title', 'Binance Pay')
@section('page-title', 'Binance Pay — Historial de Cuenta')
@section('page-subtitle', 'Movimientos reales obtenidos directamente desde GET https://api.binance.com/sapi/v1/pay/transactions')

@section('page-actions')
    @can('sync.run')
        <form method="POST" action="{{ route('admin.pay.sync') }}" id="syncPayForm" class="d-inline">
            @csrf
            <button type="submit" id="syncPayBtn" class="btn btn-binance btn-sm">
                <i class="bi bi-arrow-repeat me-1"></i> Sincronizar desde Binance
            </button>
        </form>
    @endcan
@endsection

@section('content')
    <x-admin.connection-notice :connection="$connection" module-name="Binance Pay" />

    @if ($connection && $connection->environment === 'testnet')
        <div class="alert border-0 small mb-4" style="background: rgba(245,158,11,0.14); color: #fbbf24;">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            La conexión actual está en entorno <strong>Testnet</strong>. El endpoint <code>GET /sapi/v1/pay/transactions</code> solo está disponible en entorno <strong>Production</strong> según la documentación oficial de Binance.
        </div>
    @endif

    @if ($lastPaySync && $lastPaySync->status === 'failed' && ! session('error'))
        <div class="bn-card p-3 mb-4" style="border-color: rgba(246,70,93,0.45) !important; background: rgba(246,70,93,0.07);">
            <div class="small fw-semibold text-danger">
                <i class="bi bi-exclamation-octagon me-1"></i>Última sincronización de Binance Pay rechazada ({{ $lastPaySync->started_at?->format('Y-m-d H:i:s') }})
            </div>
            <div class="small text-secondary mt-1">{{ $lastPaySync->error_message }}</div>
        </div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Total movimientos Pay" :value="number_format($summary['total_count'])" sub="Almacenados en MySQL" icon="bi-qr-code-scan" tone="yellow" />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Recibidos (IN)" :value="number_format($summary['in_count'])" sub="Importe positivo" icon="bi-arrow-down-left-circle" tone="green" />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Enviados (OUT)" :value="number_format($summary['out_count'])" sub="Importe negativo" icon="bi-arrow-up-right-circle" tone="red" />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card
                label="Última consulta Pay"
                :value="$lastPaySync ? strtoupper($lastPaySync->status) : 'SIN CONSULTAS'"
                :sub="$lastPaySync?->finished_at ? $lastPaySync->finished_at->format('d/m/Y H:i:s') . ' (' . $lastPaySync->records_found . ' reg.)' : 'Pulsa Sincronizar desde Binance'"
                icon="bi-clock-history"
                :tone="$lastPaySync?->status === 'success' ? 'green' : ($lastPaySync?->status === 'failed' ? 'red' : 'blue')"
            />
        </div>
    </div>

    <x-admin.table-filters
        :action="route('admin.pay.index')"
        :filter-options="$filterOptions"
        :export-csv-url="route('admin.pay.export.csv')"
    >
        <x-slot:extra>
            <div class="col-6 col-md-2">
                <label class="form-label">Tipo operación</label>
                <select name="order_type" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    @foreach ($orderTypes as $ot)
                        <option value="{{ $ot }}" {{ request('order_type') === $ot ? 'selected' : '' }}>{{ $ot }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-1">
                <label class="form-label">Flujo</label>
                <select name="direction" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    <option value="IN" {{ request('direction') === 'IN' ? 'selected' : '' }}>IN (+)</option>
                    <option value="OUT" {{ request('direction') === 'OUT' ? 'selected' : '' }}>OUT (-)</option>
                </select>
            </div>
        </x-slot:extra>
    </x-admin.table-filters>

    <x-admin.data-table title="Transacciones reales de Binance Pay">
        <x-slot:head>
            <tr>
                <th>Fecha y hora</th>
                <th>Tipo</th>
                <th>Remitente</th>
                <th>Destinatario</th>
                <th class="text-end">Importe</th>
                <th>Moneda</th>
                <th>Estado</th>
                <th>Order ID / transactionId</th>
                <th>Info adicional</th>
                <th class="text-end">Detalle</th>
            </tr>
        </x-slot:head>
        @forelse ($transactions as $tx)
            @php
                $pay = $tx->payOrder;
                $isOut = $tx->direction === 'OUT';
                $extra = $pay?->extra_info ?? [];
                $fundsDetail = $extra['fundsDetail'] ?? null;
            @endphp
            <tr>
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
        <x-slot:footer>
            <x-admin.pagination :paginator="$transactions" />
        </x-slot:footer>
    </x-admin.data-table>
@endsection

@push('scripts')
<script>
document.getElementById('syncPayForm')?.addEventListener('submit', () => {
    const btn = document.getElementById('syncPayBtn');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Consultando Binance...';
    }
});
</script>
@endpush
