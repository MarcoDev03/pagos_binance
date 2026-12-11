@extends('layouts.admin')

@section('title', 'Pedidos de Compras')
@section('page-title', 'Pedidos de Compras y Verificaciones')
@section('page-subtitle', 'Control administrativo de pedidos, códigos enviados y conciliación automática con Binance Pay')

@section('page-actions')
    @can('orders.manage')
        <a href="{{ route('admin.sales.index') }}" class="btn btn-dark-outline btn-sm">
            <i class="bi bi-bag-check me-1"></i> Ventas confirmadas
        </a>
    @endcan
    @can('sync.run')
        <form method="POST" action="{{ route('admin.pay.sync') }}" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-binance btn-sm">
                <i class="bi bi-arrow-repeat me-1"></i> Sincronizar pagos Binance
            </button>
        </form>
    @endcan
@endsection

@section('content')
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Total pedidos" :value="number_format($counts['total'])" icon="bi-cart-check" tone="blue" />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Pend. verificación" :value="number_format($counts['pending_verification'])" icon="bi-hourglass-split" tone="amber" />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Verificados" :value="number_format($counts['paid'])" icon="bi-patch-check" tone="green" />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Rechazados / Pend. pago" :value="number_format($counts['rejected'] + $counts['pending_payment'])" icon="bi-x-octagon" tone="red" />
        </div>
    </div>

    <div class="bn-card mb-4">
        <div class="bn-card-body py-3">
            <form method="GET" action="{{ route('admin.orders.index') }}" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Buscar</label>
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Nº pedido, código, usuario...">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Estado</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach (['PENDIENTE DE PAGO', 'PENDIENTE DE VERIFICACIÓN', 'VERIFICANDO', 'PAGO RECIBIDO', 'VERIFICADO', 'COMPLETADO', 'RECHAZADO', 'CANCELADO'] as $st)
                            <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ $st }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">Desde</label>
                    <input type="date" name="date_from" value="{{ request('date_from') }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">Hasta</label>
                    <input type="date" name="date_to" value="{{ request('date_to') }}" class="form-control form-control-sm">
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-binance btn-sm">Filtrar</button>
                    <a href="{{ route('admin.orders.index') }}" class="btn btn-dark-outline btn-sm">Limpiar</a>
                </div>
            </form>
        </div>
    </div>

    <x-admin.data-table title="Listado de pedidos">
        <x-slot:head>
            <tr>
                <th>Nº Pedido</th>
                <th>Usuario</th>
                <th>Productos adquiridos</th>
                <th class="text-end">Total</th>
                <th>Código enviado</th>
                <th>Estado pedido</th>
                <th>Estado pago</th>
                <th>Fecha compra</th>
                <th>Fecha verificación</th>
                <th class="text-end">Acción</th>
            </tr>
        </x-slot:head>
        @forelse ($orders as $order)
            <tr>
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
                <td class="font-mono-num small text-secondary">{{ $order->created_at?->format('Y-m-d H:i:s') }}</td>
                <td class="font-mono-num small text-secondary">{{ $order->verified_at?->format('Y-m-d H:i:s') ?? '—' }}</td>
                <td class="text-end">
                    <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-dark-outline btn-sm">
                        <i class="bi bi-eye me-1"></i> Detalle
                    </a>
                </td>
            </tr>
        @empty
            <x-admin.empty-state colspan="10" title="Sin pedidos registrados" message="Aún no se han realizado compras desde la tienda." />
        @endforelse
        <x-slot:footer>
            <x-admin.pagination :paginator="$orders" />
        </x-slot:footer>
    </x-admin.data-table>
@endsection
