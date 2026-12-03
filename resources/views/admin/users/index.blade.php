@extends('layouts.admin')

@section('title', 'Usuarios')
@section('page-title', 'Usuarios Administrativos')
@section('page-subtitle', 'Gestión de cuentas administrativas, asignación de roles y estado de acceso')

@section('page-actions')
    <button type="button" class="btn btn-binance btn-sm" data-bs-toggle="modal" data-bs-target="#createUserModal">
        <i class="bi bi-person-plus me-1"></i> Nuevo usuario
    </button>
@endsection

@section('content')
    <div class="bn-card mb-4">
        <div class="bn-card-body">
            <form method="GET" action="{{ route('admin.users.index') }}" class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label class="form-label">Buscar usuario</label>
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Nombre o correo...">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Rol</label>
                    <select name="role_id" class="form-select form-select-sm">
                        <option value="">Todos los roles</option>
                        @foreach ($roles as $role)
                            <option value="{{ $role->id }}" {{ (int) request('role_id') === $role->id ? 'selected' : '' }}>{{ $role->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-auto">
                    <button type="submit" class="btn btn-binance btn-sm">Filtrar</button>
                    <a href="{{ route('admin.users.index') }}" class="btn btn-dark-outline btn-sm">Limpiar</a>
                </div>
            </form>
        </div>
    </div>

    <x-admin.data-table title="Usuarios registrados">
        <x-slot:head>
            <tr>
                <th>Nombre</th>
                <th>Correo</th>
                <th>Rol</th>
                <th>Estado</th>
                <th>Último acceso</th>
                <th class="text-end">Acciones</th>
            </tr>
        </x-slot:head>
        @forelse ($users as $usr)
            <tr>
                <td class="fw-semibold text-white">{{ $usr->name }}</td>
                <td class="font-mono-num small">{{ $usr->email }}</td>
                <td><span class="badge badge-soft-yellow">{{ $usr->role?->name ?? 'Sin rol' }}</span></td>
                <td><x-admin.status-badge :status="$usr->is_active ? 'ACTIVO' : 'INACTIVO'" /></td>
                <td class="font-mono-num small text-secondary">{{ $usr->last_login_at?->format('Y-m-d H:i') ?? 'Nunca' }}</td>
                <td class="text-end">
                    <button type="button" class="btn btn-dark-outline btn-sm" data-bs-toggle="modal" data-bs-target="#editUserModal{{ $usr->id }}">Editar</button>
                    @if ($usr->id !== auth()->id())
                        <form method="POST" action="{{ route('admin.users.destroy', $usr) }}" class="d-inline" onsubmit="return confirm('¿Eliminar al usuario {{ $usr->email }}?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger btn-sm">Eliminar</button>
                        </form>
                    @endif
                </td>
            </tr>

            <x-admin.modal :id="'editUserModal' . $usr->id" :title="'Editar usuario: ' . $usr->name">
                <form method="POST" action="{{ route('admin.users.update', $usr) }}">
                    @csrf
                    @method('PUT')
                    <div class="mb-3">
                        <label class="form-label">Nombre completo</label>
                        <input type="text" name="name" value="{{ $usr->name }}" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Correo</label>
                        <input type="email" name="email" value="{{ $usr->email }}" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Rol</label>
                        <select name="role_id" class="form-select" required>
                            @foreach ($roles as $role)
                                <option value="{{ $role->id }}" {{ $usr->role_id === $role->id ? 'selected' : '' }}>{{ $role->name }} — {{ $role->description }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Nueva contraseña (opcional)</label>
                        <input type="password" name="password" class="form-control" placeholder="Dejar vacía para conservar">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Confirmar contraseña</label>
                        <input type="password" name="password_confirmation" class="form-control">
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="active{{ $usr->id }}" {{ $usr->is_active ? 'checked' : '' }} {{ $usr->id === auth()->id() ? 'disabled' : '' }}>
                        <label class="form-check-label" for="active{{ $usr->id }}">Usuario activo</label>
                    </div>
                    <div class="text-end">
                        <button type="submit" class="btn btn-binance">Guardar cambios</button>
                    </div>
                </form>
            </x-admin.modal>
        @empty
            <x-admin.empty-state colspan="6" title="Sin usuarios" message="No se encontraron usuarios con ese criterio." />
        @endforelse
        <x-slot:footer>
            <x-admin.pagination :paginator="$users" />
        </x-slot:footer>
    </x-admin.data-table>

    <x-admin.modal id="createUserModal" title="Crear nuevo usuario administrativo">
        <form method="POST" action="{{ route('admin.users.store') }}">
            @csrf
            <div class="mb-3">
                <label class="form-label">Nombre completo</label>
                <input type="text" name="name" class="form-control" required>
            </div>
            <div class="mb-3">
                <label class="form-label">Correo electrónico</label>
                <input type="email" name="email" class="form-control" required>
            </div>
            <div class="mb-3">
                <label class="form-label">Rol asignado</label>
                <select name="role_id" class="form-select" required>
                    @foreach ($roles as $role)
                        <option value="{{ $role->id }}">{{ $role->name }} — {{ $role->description }}</option>
                    @endforeach
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label">Contraseña (mín. 8 caracteres, letras y números)</label>
                <input type="password" name="password" class="form-control" required>
            </div>
            <div class="mb-3">
                <label class="form-label">Confirmar contraseña</label>
                <input type="password" name="password_confirmation" class="form-control" required>
            </div>
            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="createActive" checked>
                <label class="form-check-label" for="createActive">Cuenta activa</label>
            </div>
            <div class="text-end">
                <button type="submit" class="btn btn-binance">Crear usuario</button>
            </div>
        </form>
    </x-admin.modal>
@endsection
