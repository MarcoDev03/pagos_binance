@extends('layouts.admin')

@section('title', 'Gestión de Productos')
@section('page-title', 'Catálogo de Productos')
@section('page-subtitle', 'Administra los productos disponibles en el módulo Compras, sus precios en USDT e imágenes')

@section('page-actions')
    <button type="button" class="btn btn-binance btn-sm" data-bs-toggle="modal" data-bs-target="#createProductModal">
        <i class="bi bi-plus-circle me-1"></i> Nuevo producto
    </button>
@endsection

@section('content')
    <div class="bn-card mb-4">
        <div class="bn-card-body py-3">
            <form method="GET" action="{{ route('admin.products.index') }}" class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label class="form-label">Buscar producto</label>
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Nombre...">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Estado</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        <option value="1" {{ request('status') === '1' ? 'selected' : '' }}>Activos</option>
                        <option value="0" {{ request('status') === '0' ? 'selected' : '' }}>Inactivos</option>
                    </select>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-binance btn-sm">Filtrar</button>
                    <a href="{{ route('admin.products.index') }}" class="btn btn-dark-outline btn-sm">Limpiar</a>
                </div>
            </form>
        </div>
    </div>

    <x-admin.data-table title="Productos registrados">
        <x-slot:head>
            <tr>
                <th>Imagen</th>
                <th>Nombre</th>
                <th>Descripción</th>
                <th class="text-end">Precio</th>
                <th>Moneda</th>
                <th>Disponibilidad</th>
                <th>Estado</th>
                <th class="text-end">Acciones</th>
            </tr>
        </x-slot:head>
        @forelse ($products as $product)
            <tr>
                <td style="width: 72px;">
                    @if ($product->imageUrl())
                        <img src="{{ $product->imageUrl() }}" alt="{{ $product->name }}" class="rounded border border-secondary" style="width: 56px; height: 42px; object-fit: cover;">
                    @else
                        <span class="badge badge-soft-muted">Sin img</span>
                    @endif
                </td>
                <td class="fw-semibold text-white">{{ $product->name }}</td>
                <td class="small text-secondary" style="max-width: 280px;">{{ \Illuminate\Support\Str::limit($product->description, 90) ?: '—' }}</td>
                <td class="text-end font-mono-num text-warning fw-semibold">{{ rtrim(rtrim((string) $product->price_usdt, '0'), '.') }}</td>
                <td><span class="badge badge-soft-muted font-mono-num">{{ $product->currency ?: 'USDT' }}</span></td>
                <td><x-admin.status-badge :status="($product->is_available ?? true) ? 'DISPONIBLE' : 'AGOTADO'" /></td>
                <td><x-admin.status-badge :status="$product->is_active ? 'ACTIVO' : 'INACTIVO'" /></td>
                <td class="text-end text-nowrap">
                    <form method="POST" action="{{ route('admin.products.toggle', $product) }}" class="d-inline">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="btn btn-dark-outline btn-sm">
                            {{ $product->is_active ? 'Desactivar' : 'Activar' }}
                        </button>
                    </form>
                    <button type="button" class="btn btn-dark-outline btn-sm" data-bs-toggle="modal" data-bs-target="#editProductModal{{ $product->id }}">Editar</button>
                    <form method="POST" action="{{ route('admin.products.destroy', $product) }}" class="d-inline" onsubmit="return confirm('¿Eliminar el producto {{ $product->name }}?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger btn-sm">Eliminar</button>
                    </form>
                </td>
            </tr>

            <x-admin.modal :id="'editProductModal' . $product->id" :title="'Editar producto: ' . $product->name">
                <form method="POST" action="{{ route('admin.products.update', $product) }}" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')
                    <div class="mb-3">
                        <label class="form-label">Nombre</label>
                        <input type="text" name="name" value="{{ $product->name }}" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Descripción</label>
                        <textarea name="description" rows="3" class="form-control">{{ $product->description }}</textarea>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-8">
                            <label class="form-label">Precio</label>
                            <input type="number" step="0.00000001" min="0.00000001" name="price_usdt" value="{{ rtrim(rtrim((string) $product->price_usdt, '0'), '.') }}" class="form-control font-mono-num" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label">Moneda</label>
                            <select name="currency" class="form-select">
                                @foreach (['USDT', 'USDC', 'BUSD'] as $curr)
                                    <option value="{{ $curr }}" {{ ($product->currency ?: 'USDT') === $curr ? 'selected' : '' }}>{{ $curr }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Nueva imagen (opcional)</label>
                        <input type="file" name="image" accept="image/png,image/jpeg,image/webp" class="form-control">
                    </div>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="prodActive{{ $product->id }}" {{ $product->is_active ? 'checked' : '' }}>
                        <label class="form-check-label" for="prodActive{{ $product->id }}">Publicado en tienda</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input type="hidden" name="has_availability_toggle" value="1">
                        <input class="form-check-input" type="checkbox" name="is_available" value="1" id="prodAvail{{ $product->id }}" {{ ($product->is_available ?? true) ? 'checked' : '' }}>
                        <label class="form-check-label" for="prodAvail{{ $product->id }}">Disponible para compra</label>
                    </div>
                    <div class="text-end">
                        <button type="submit" class="btn btn-binance">Guardar cambios</button>
                    </div>
                </form>
            </x-admin.modal>
        @empty
            <x-admin.empty-state colspan="8" title="Sin productos registrados" message="Crea el primer producto para habilitar el módulo Compras." />
        @endforelse
        <x-slot:footer>
            <x-admin.pagination :paginator="$products" />
        </x-slot:footer>
    </x-admin.data-table>

    <x-admin.modal id="createProductModal" title="Crear nuevo producto">
        <form method="POST" action="{{ route('admin.products.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="mb-3">
                <label class="form-label">Nombre del producto</label>
                <input type="text" name="name" class="form-control" required>
            </div>
            <div class="mb-3">
                <label class="form-label">Descripción</label>
                <textarea name="description" rows="3" class="form-control"></textarea>
            </div>
            <div class="row g-2 mb-3">
                <div class="col-8">
                    <label class="form-label">Precio</label>
                    <input type="number" step="0.00000001" min="0.00000001" name="price_usdt" value="1" class="form-control font-mono-num" required>
                </div>
                <div class="col-4">
                    <label class="form-label">Moneda</label>
                    <select name="currency" class="form-select">
                        <option value="USDT" selected>USDT</option>
                        <option value="USDC">USDC</option>
                        <option value="BUSD">BUSD</option>
                    </select>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label">Imagen del producto (PNG, JPG, WEBP)</label>
                <input type="file" name="image" accept="image/png,image/jpeg,image/webp" class="form-control">
            </div>
            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="prodCreateActive" checked>
                <label class="form-check-label" for="prodCreateActive">Publicado en tienda</label>
            </div>
            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" name="is_available" value="1" id="prodCreateAvail" checked>
                <label class="form-check-label" for="prodCreateAvail">Disponible para compra</label>
            </div>
            <div class="text-end">
                <button type="submit" class="btn btn-binance">Crear producto</button>
            </div>
        </form>
    </x-admin.modal>
@endsection
