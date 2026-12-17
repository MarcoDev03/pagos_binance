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
    <div
        data-live-channel="{{ \App\Services\LiveUpdates\AdminLiveStateService::CHANNEL_ORDERS_INDEX }}"
        data-live-url="{{ route('admin.live-updates.snapshot') }}"
        data-live-version="{{ app(\App\Services\LiveUpdates\AdminLiveStateService::class)->versionForChannel(auth()->user(), \App\Services\LiveUpdates\AdminLiveStateService::CHANNEL_ORDERS_INDEX) }}"
    >
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Total pedidos" :value="number_format($counts['total'])" value-id="ordersCountTotal" icon="bi-cart-check" tone="blue" />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Pend. verificación" :value="number_format($counts['pending_verification'])" value-id="ordersCountPendingVerification" icon="bi-hourglass-split" tone="amber" />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Verificados" :value="number_format($counts['paid'])" value-id="ordersCountPaid" icon="bi-patch-check" tone="green" />
        </div>
        <div class="col-6 col-md-3">
            <x-admin.stat-card label="Rechazados / Pend. pago" :value="number_format($counts['rejected'] + $counts['pending_payment'])" value-id="ordersCountRejectedPending" icon="bi-x-octagon" tone="red" />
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

    <x-admin.data-table title="Listado de pedidos" :top-scroll="true" tbody-id="ordersTableBody" footer-id="ordersTableFooter">
        <x-slot:head>
            <tr>
                <th>Nº Pedido</th>
                <th>Usuario</th>
                <th>Productos adquiridos</th>
                <th class="text-end">Total</th>
                <th>Código enviado</th>
                <th>Estado pedido</th>
                <th>Estado pago</th>
                <th>Intentos</th>
                <th>Fecha compra</th>
                <th>Fecha verificación</th>
                <th class="text-end">Acción</th>
            </tr>
        </x-slot:head>
        @include('admin.orders.partials.table-rows', ['orders' => $orders])
        <x-slot:footer>
            <x-admin.pagination :paginator="$orders" />
        </x-slot:footer>
    </x-admin.data-table>
    </div>

    <div class="modal fade" id="deleteOrderModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered modal-sm" style="max-width: 420px;">
            <div class="modal-content border-secondary" style="background: #161a21;">
                <form id="deleteOrderForm" method="POST" action="">
                    @csrf
                    @method('DELETE')
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold text-white">¿Eliminar este pedido?</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-secondary mb-1">Esta acción no se puede deshacer.</p>
                        <div class="small font-mono-num text-warning" id="deleteOrderModalNumber"></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" id="cancelDeleteOrderBtn" class="btn btn-dark-outline btn-sm" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" id="confirmDeleteOrderBtn" class="btn btn-danger btn-sm">
                            <i class="bi bi-trash me-1"></i> Eliminar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const deleteModal = document.getElementById('deleteOrderModal');
    const deleteForm = document.getElementById('deleteOrderForm');
    const orderNumberLabel = document.getElementById('deleteOrderModalNumber');
    const confirmBtn = document.getElementById('confirmDeleteOrderBtn');
    const cancelBtn = document.getElementById('cancelDeleteOrderBtn');
    if (!deleteModal || !deleteForm || !confirmBtn) return;

    let isSubmittingDelete = false;

    const resetDeleteControls = () => {
        isSubmittingDelete = false;
        confirmBtn.disabled = false;
        confirmBtn.innerHTML = '<i class="bi bi-trash me-1"></i> Eliminar';
        if (cancelBtn) cancelBtn.disabled = false;
    };

    deleteModal.addEventListener('show.bs.modal', (event) => {
        const trigger = event.relatedTarget;
        if (!trigger) return;
        const url = trigger.getAttribute('data-delete-url') || '';
        const orderNum = trigger.getAttribute('data-order-number') || '';
        deleteForm.setAttribute('action', url);
        if (orderNumberLabel) {
            orderNumberLabel.textContent = orderNum ? 'Pedido: ' + orderNum : '';
        }
        resetDeleteControls();
    });

    deleteModal.addEventListener('hidden.bs.modal', () => {
        if (!isSubmittingDelete) {
            deleteForm.setAttribute('action', '');
        }
    });

    deleteForm.addEventListener('submit', (e) => {
        if (isSubmittingDelete || !deleteForm.getAttribute('action')) {
            e.preventDefault();
            return;
        }
        isSubmittingDelete = true;
        confirmBtn.disabled = true;
        confirmBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Eliminando...';
        if (cancelBtn) cancelBtn.disabled = true;
    });
});
</script>
@endpush
