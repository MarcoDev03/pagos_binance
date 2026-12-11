<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['name' => 'dashboard.view', 'description' => 'Ver panel principal y resumen'],
            ['name' => 'pay.view', 'description' => 'Consultar módulo Binance Pay'],
            ['name' => 'binance.internal.view', 'description' => 'Consultar módulo Binance — Transferencias internas'],
            ['name' => 'p2p.view', 'description' => 'Consultar órdenes P2P / C2C'],
            ['name' => 'spot.view', 'description' => 'Consultar órdenes y operaciones Spot'],
            ['name' => 'wallet.view', 'description' => 'Consultar billetera, depósitos, retiros y transferencias'],
            ['name' => 'transactions.view', 'description' => 'Consultar historial unificado de transacciones'],
            ['name' => 'transactions.export', 'description' => 'Exportar transacciones a CSV / Excel'],
            ['name' => 'balances.view', 'description' => 'Consultar balances e instantáneas de activos'],
            ['name' => 'statistics.view', 'description' => 'Ver estadísticas analíticas'],
            ['name' => 'reports.view', 'description' => 'Ver reportes financieros'],
            ['name' => 'reports.export', 'description' => 'Exportar reportes a CSV / Excel'],
            ['name' => 'sync.view', 'description' => 'Consultar estado e historial de sincronización'],
            ['name' => 'sync.run', 'description' => 'Ejecutar sincronizaciones manuales'],
            ['name' => 'binance.configure', 'description' => 'Configurar credenciales y módulos de Binance API'],
            ['name' => 'binance.test', 'description' => 'Probar conexión con Binance API'],
            ['name' => 'users.manage', 'description' => 'Administrar usuarios administrativos'],
            ['name' => 'roles.manage', 'description' => 'Administrar roles y permisos'],
            ['name' => 'settings.manage', 'description' => 'Administrar configuraciones generales del sistema'],
            ['name' => 'logs.view', 'description' => 'Consultar registro de actividad y auditoría'],
            ['name' => 'shop.view', 'description' => 'Acceder a la tienda Compras y carrito'],
            ['name' => 'shop.orders.own', 'description' => 'Consultar pedidos propios y enviar códigos de verificación'],
            ['name' => 'products.manage', 'description' => 'Crear, editar, activar/desactivar y eliminar productos'],
            ['name' => 'orders.manage', 'description' => 'Gestionar pedidos de compras y revisar verificaciones'],
        ];

        foreach ($permissions as $perm) {
            Permission::query()->updateOrCreate(
                ['name' => $perm['name']],
                ['description' => $perm['description']]
            );
        }

        $allPermissionIds = Permission::query()->pluck('id')->all();

        $superAdmin = Role::query()->updateOrCreate(
            ['name' => 'super_admin'],
            ['description' => 'Administrador Principal con acceso completo al sistema']
        );
        $superAdmin->permissions()->sync($allPermissionIds);

        $operatorPermissions = Permission::query()->whereIn('name', [
            'dashboard.view',
            'pay.view',
            'binance.internal.view',
            'p2p.view',
            'spot.view',
            'wallet.view',
            'transactions.view',
            'transactions.export',
            'balances.view',
            'statistics.view',
            'reports.view',
            'reports.export',
            'sync.view',
            'sync.run',
            'binance.test',
        ])->pluck('id')->all();

        $operator = Role::query()->updateOrCreate(
            ['name' => 'operator'],
            ['description' => 'Operador Administrativo para consulta, sincronización y reportes']
        );
        $operator->permissions()->sync($operatorPermissions);

        $auditorPermissions = Permission::query()->whereIn('name', [
            'dashboard.view',
            'pay.view',
            'binance.internal.view',
            'p2p.view',
            'spot.view',
            'wallet.view',
            'transactions.view',
            'balances.view',
            'statistics.view',
            'reports.view',
            'sync.view',
            'logs.view',
        ])->pluck('id')->all();

        $auditor = Role::query()->updateOrCreate(
            ['name' => 'auditor'],
            ['description' => 'Auditor de solo lectura para revisión de movimientos y logs']
        );
        $auditor->permissions()->sync($auditorPermissions);

        $customerPermissions = Permission::query()->whereIn('name', [
            'shop.view',
            'shop.orders.own',
        ])->pluck('id')->all();

        $customer = Role::query()->updateOrCreate(
            ['name' => 'customer'],
            ['description' => 'Usuario de Compras con acceso exclusivo al catálogo, carrito y sus pedidos']
        );
        $customer->permissions()->sync($customerPermissions);
    }
}
