<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateRolePermissionsRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SystemLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function index(): View
    {
        $roles = Role::query()->with('permissions')->withCount('users')->orderBy('id')->get();
        $permissions = Permission::query()->orderBy('name')->get();

        return view('admin.roles.index', [
            'roles' => $roles,
            'permissions' => $permissions,
        ]);
    }

    public function update(UpdateRolePermissionsRequest $request, Role $role): RedirectResponse
    {
        $validated = $request->validated();

        if (isset($validated['description'])) {
            $role->update(['description' => $validated['description']]);
        }

        if ($role->name !== 'super_admin') {
            $role->permissions()->sync($validated['permissions'] ?? []);
        }

        SystemLog::record(
            'update_role_permissions',
            'roles',
            "Permisos actualizados para el rol {$role->name}",
            $request
        );

        return redirect()->route('admin.roles.index')->with('success', "Permisos del rol {$role->name} actualizados.");
    }
}
