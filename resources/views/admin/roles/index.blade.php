@extends('layouts.admin')

@section('title', 'Roles y Permisos')
@section('page-title', 'Roles y Permisos')
@section('page-subtitle', 'Control granular de acceso por rol administrativo')

@section('content')
    <div class="row g-4">
        @foreach ($roles as $role)
            <div class="col-12 col-xl-4">
                <div class="bn-card h-100">
                    <div class="bn-card-header">
                        <div>
                            <h2 class="bn-card-title text-warning">{{ $role->name }}</h2>
                            <div class="small text-secondary">{{ $role->users_count }} usuario(s) asignado(s)</div>
                        </div>
                        @if ($role->name === 'super_admin')
                            <span class="badge badge-soft-success">Acceso total</span>
                        @endif
                    </div>
                    <div class="bn-card-body">
                        <form method="POST" action="{{ route('admin.roles.update', $role) }}">
                            @csrf
                            @method('PUT')
                            <div class="mb-3">
                                <label class="form-label">Descripción</label>
                                <input type="text" name="description" value="{{ $role->description }}" class="form-control form-control-sm">
                            </div>

                            <label class="form-label d-block">Permisos habilitados</label>
                            <div class="border border-secondary rounded p-2 mb-3" style="max-height: 290px; overflow-y: auto;">
                                @php $assigned = $role->permissions->pluck('id')->all(); @endphp
                                @foreach ($permissions as $perm)
                                    <div class="form-check mb-1">
                                        <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $perm->id }}"
                                            id="role_{{ $role->id }}_perm_{{ $perm->id }}"
                                            {{ ($role->name === 'super_admin' || in_array($perm->id, $assigned, true)) ? 'checked' : '' }}
                                            {{ $role->name === 'super_admin' ? 'disabled' : '' }}>
                                        <label class="form-check-label small" for="role_{{ $role->id }}_perm_{{ $perm->id }}">
                                            <span class="text-white font-mono-num">{{ $perm->name }}</span>
                                            <span class="d-block text-secondary" style="font-size: 0.72rem;">{{ $perm->description }}</span>
                                        </label>
                                    </div>
                                @endforeach
                            </div>

                            <button type="submit" class="btn btn-binance btn-sm w-100">
                                <i class="bi bi-check2-square me-1"></i> Guardar rol
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
