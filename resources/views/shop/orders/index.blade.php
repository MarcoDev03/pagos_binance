@extends('layouts.admin')

@section('title', 'Mis Pedidos')
@section('page-title', 'Mis Pedidos y Estado de Pagos')
@section('page-subtitle', 'Consulta exclusivamente tus compras realizadas y el resultado de verificación con Binance Pay')

@section('page-actions')
    <a href="{{ route('compras.index') }}" class="btn btn-binance btn-sm">
        <i class="bi bi-bag-plus me-1"></i> Ir a Compras
    </a>
@endsection

@section('content')
    <div class="bn-card mb-4">
        <div class="bn-card-body py-3">
            <form method="GET" action="{{ route('compras.orders.index') }}" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Estado del pedido</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach (['PENDIENTE DE PAGO', 'PENDIENTE DE VERIFICACIÓN', 'VERIFICANDO', 'VERIFICADO', 'RECHAZADO', 'CANCELADO'] as $st)
                            <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ $st }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-binance btn-sm">Filtrar</button>
                    <a href="{{ route('compras.orders.index') }}" class="btn btn-dark-outline btn-sm">Limpiar</a>
                </div>
            </form>
        </div>
    </div>

    <x-admin.data-table title="Historial de tus pedidos">
        <x-slot:head>
            <tr>
                <th>Nº Pedido</th>
                <th>Productos</th>
                <th class="text-end">Total USDT</th>
                <th>Código enviado</th>
                <th>Estado</th>
                <th>Fecha compra</th>
                <th>Verificado</th>
                <th class="text-end">Acción</th>
            </tr>
        </x-slot:head>
        @forelse ($orders as $order)
            <tr>
                <td class="font-mono-num small text-white">{{ $order->order_number }}</td>
                <td class="small">
                    @foreach ($order->items as $item)
                        <div>{{ $item->quantity }}x {{ $item->product_name }}</div>
                    @endforeach
                </td>
                <td class="text-end font-mono-num fw-semibold text-warning">{{ rtrim(rtrim((string) $order->total_usdt, '0'), '.') }} USDT</td>
                <td class="font-mono-num small text-secondary">{{ $order->submitted_transaction_code ?? '—' }}</td>
                <td>
                    <x-admin.status-badge :status="$order->status" />
                    <div class="text-secondary font-mono-num mt-1" style="font-size: 0.72rem;">
                        Intentos: {{ $order->verificationAttemptsUsed() }}/{{ $order->maxVerificationAttempts() }}
                        @if ($order->hasExhaustedVerificationAttempts())
                            · <span class="text-danger">Agotados</span>
                        @endif
                    </div>
                </td>
                <td class="font-mono-num small text-secondary">{{ $order->created_at?->format('Y-m-d H:i:s') }}</td>
                <td class="font-mono-num small text-secondary">{{ $order->verified_at?->format('Y-m-d H:i:s') ?? '—' }}</td>
                <td class="text-end">
                    <a href="{{ route('compras.orders.show', $order) }}" class="btn btn-dark-outline btn-sm">
                        <i class="bi bi-eye me-1"></i> Ver
                    </a>
                </td>
            </tr>
        @empty
            <x-admin.empty-state colspan="8" title="Aún no tienes pedidos" message="Agrega productos desde la sección Compras para generar tu primer pedido." />
        @endforelse
        <x-slot:footer>
            <x-admin.pagination :paginator="$orders" />
        </x-slot:footer>
    </x-admin.data-table>
@endsection
