@extends('layouts.admin')

@section('title', 'Binance Pay')
@section('page-title', 'Binance Pay')
@section('page-subtitle', 'Historial de transacciones (/sapi/v1/pay/transactions) y consultas Merchant (/binancepay/openapi/v2/order/query)')

@section('page-actions')
    @can('sync.view')
        <a href="{{ route('admin.synchronization.index') }}" class="btn btn-dark-outline btn-sm">
            <i class="bi bi-arrow-repeat me-1"></i> Sincronizar Pay
        </a>
    @endcan
@endsection

@section('content')
    <x-admin.connection-notice :connection="$connection" module-name="Binance Pay" />

    @if ($connection?->hasPayMerchantCredentials())
        <div class="bn-card mb-4">
            <div class="bn-card-header">
                <h2 class="bn-card-title">Consultar orden específica de Binance Pay Merchant</h2>
                <span class="badge badge-soft-yellow">HMAC-SHA512 · v2/order/query</span>
            </div>
            <div class="bn-card-body">
                <form method="POST" action="{{ route('admin.pay.query') }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-4">
                        <label class="form-label">Merchant Trade No</label>
                        <input type="text" name="merchant_trade_no" value="{{ old('merchant_trade_no') }}" class="form-control form-control-sm" placeholder="Ej. 9825382937292">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">o Prepay ID</label>
                        <input type="text" name="prepay_id" value="{{ old('prepay_id') }}" class="form-control form-control-sm" placeholder="Ej. 293847293847">
                    </div>
                    <div class="col-md-auto">
                        <button type="submit" class="btn btn-binance btn-sm">
                            <i class="bi bi-search me-1"></i> Consultar y guardar orden
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @else
        <div class="alert border-0 small mb-4" style="background: rgba(59,130,246,0.12); color: #60a5fa;">
            <i class="bi bi-info-circle me-1"></i>
            El historial general se sincroniza con <code>GET /sapi/v1/pay/transactions</code>. Si deseas consultar órdenes Merchant específicas por <code>merchantTradeNo</code> o <code>prepayId</code>, configura las credenciales Binance Pay Merchant en <a href="{{ route('admin.binance.configuration') }}" class="text-warning">Configuración API</a>.
        </div>
    @endif

    <x-admin.table-filters
        :action="route('admin.pay.index')"
        :filter-options="$filterOptions"
        :export-csv-url="route('admin.pay.export.csv')"
    />

    <x-admin.data-table title="Transacciones Binance Pay">
        <x-slot:head>
            <tr>
                <th>ID Externo</th>
                <th>Merchant Trade / Orden</th>
                <th>Prepay ID</th>
                <th>Producto / Nota</th>
                <th>Moneda</th>
                <th class="text-end">Importe</th>
                <th>Estado</th>
                <th>Fecha</th>
                <th class="text-end">Detalles</th>
            </tr>
        </x-slot:head>
        @forelse ($transactions as $tx)
            <tr>
                <td class="font-mono-num small">{{ $tx->external_id }}</td>
                <td class="font-mono-num small">{{ $tx->payOrder?->merchant_trade_no ?? $tx->order_number ?? '-' }}</td>
                <td class="font-mono-num small text-secondary">{{ $tx->payOrder?->prepay_id ?? '-' }}</td>
                <td>{{ $tx->payOrder?->product_name ?? '-' }}</td>
                <td class="fw-semibold">{{ $tx->payOrder?->currency ?? $tx->asset?->symbol }}</td>
                <td class="text-end font-mono-num">{{ number_format((float) $tx->amount, 6) }}</td>
                <td><x-admin.status-badge :status="$tx->payOrder?->order_status ?? $tx->status" /></td>
                <td class="font-mono-num small text-secondary">{{ $tx->transaction_date?->format('Y-m-d H:i') }}</td>
                <td class="text-end">
                    <a href="{{ route('admin.transactions.show', $tx) }}" class="btn btn-dark-outline btn-sm">Ver</a>
                </td>
            </tr>
        @empty
            <x-admin.empty-state colspan="9" title="Sin órdenes Binance Pay" message="No hay registros de Binance Pay almacenados con los filtros actuales." />
        @endforelse
        <x-slot:footer>
            <x-admin.pagination :paginator="$transactions" />
        </x-slot:footer>
    </x-admin.data-table>
@endsection
