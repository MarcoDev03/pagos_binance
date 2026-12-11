<?php

namespace Database\Seeders;

use App\Models\BinanceConnection;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SecondAdminSeeder extends Seeder
{
    public function run(): void
    {
        $adminRole = Role::query()->where('name', 'super_admin')->firstOrFail();

        $secondAdmin = User::query()->firstOrCreate(
            ['email' => 'usuario2@gmail.com'],
            [
                'name' => 'Segundo Administrador',
                'password' => Hash::make('usuario2123'),
                'role_id' => $adminRole->id,
                'is_active' => true,
                'must_change_password' => true,
            ]
        );

        BinanceConnection::query()->firstOrCreate(
            ['user_id' => $secondAdmin->id],
            [
                'name' => 'Conexión Binance — Segundo Administrador',
                'environment' => config('binance.default_environment', 'production'),
                'enabled_modules' => ['pay', 'p2p', 'spot', 'wallet'],
                'enabled' => false,
                'connection_status' => BinanceConnection::STATUS_UNCONFIGURED,
            ]
        );

        // Si existen otros administradores sin conexión propia (ej. admin@gmail.com), asegurar una conexión propia vacía
        // sin modificar ni compartir la conexión del administrador principal.
        $otherAdmins = User::query()
            ->where('role_id', $adminRole->id)
            ->where('id', '!=', $secondAdmin->id)
            ->orderBy('id')
            ->get();

        foreach ($otherAdmins as $adminUser) {
            if (! BinanceConnection::query()->where('user_id', $adminUser->id)->exists()) {
                BinanceConnection::query()->create([
                    'user_id' => $adminUser->id,
                    'name' => 'Conexión Binance — ' . $adminUser->name,
                    'environment' => config('binance.default_environment', 'production'),
                    'enabled_modules' => ['pay', 'p2p', 'spot', 'wallet'],
                    'enabled' => false,
                    'connection_status' => BinanceConnection::STATUS_UNCONFIGURED,
                ]);
            }
        }
    }
}
