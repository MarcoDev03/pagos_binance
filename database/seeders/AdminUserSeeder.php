<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\BinanceConnection;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $superAdminRole = Role::query()->where('name', 'super_admin')->firstOrFail();

        $email = env('ADMIN_EMAIL', 'admin@binanceadmin.local');
        $name = env('ADMIN_NAME', 'Administrador Principal');
        $password = env('ADMIN_PASSWORD');

        if (empty($password)) {
            throw new \RuntimeException(
                'Define ADMIN_PASSWORD en el archivo .env antes de ejecutar AdminUserSeeder.'
            );
        }

        $primaryAdmin = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Hash::make($password),
                'role_id' => $superAdminRole->id,
                'is_active' => true,
                'must_change_password' => false,
            ]
        );

        $defaultAssets = [
            ['symbol' => 'USDT', 'name' => 'Tether USD', 'precision' => 8],
            ['symbol' => 'USDC', 'name' => 'USD Coin', 'precision' => 8],
            ['symbol' => 'FDUSD', 'name' => 'First Digital USD', 'precision' => 8],
            ['symbol' => 'BTC', 'name' => 'Bitcoin', 'precision' => 8],
            ['symbol' => 'ETH', 'name' => 'Ethereum', 'precision' => 8],
            ['symbol' => 'BNB', 'name' => 'BNB', 'precision' => 8],
            ['symbol' => 'SOL', 'name' => 'Solana', 'precision' => 8],
            ['symbol' => 'XRP', 'name' => 'Ripple', 'precision' => 8],
            ['symbol' => 'TRX', 'name' => 'TRON', 'precision' => 8],
        ];

        foreach ($defaultAssets as $asset) {
            Asset::query()->firstOrCreate(
                ['symbol' => $asset['symbol']],
                [
                    'name' => $asset['name'],
                    'precision' => $asset['precision'],
                    'is_active' => true,
                ]
            );
        }

        BinanceConnection::query()->firstOrCreate(
            ['name' => 'Conexión Principal Binance'],
            [
                'user_id' => $primaryAdmin->id,
                'environment' => config('binance.default_environment', 'production'),
                'enabled_modules' => ['pay', 'p2p', 'spot', 'wallet'],
                'enabled' => false,
                'connection_status' => BinanceConnection::STATUS_UNCONFIGURED,
            ]
        );

        $defaultSettings = [
            [
                'key' => 'system_name',
                'value' => 'Binance Ops Admin',
                'description' => 'Nombre visible en el encabezado del panel administrativo',
            ],
            [
                'key' => 'auto_sync_enabled',
                'value' => '1',
                'description' => 'Habilita o deshabilita la sincronización programada mediante Laravel Scheduler',
            ],
            [
                'key' => 'sync_interval_minutes',
                'value' => '15',
                'description' => 'Intervalo referencial de sincronización automática en minutos',
            ],
            [
                'key' => 'spot_symbols',
                'value' => json_encode(config('binance.default_spot_symbols', ['BTCUSDT', 'ETHUSDT', 'BNBUSDT'])),
                'description' => 'Pares Spot consultados en /api/v3/allOrders y /api/v3/myTrades',
            ],
            [
                'key' => 'sync_lookback_days',
                'value' => '30',
                'description' => 'Ventana predeterminada en días para consultas históricas cuando no existe sincronización previa',
            ],
        ];

        foreach ($defaultSettings as $setting) {
            Setting::query()->firstOrCreate(
                ['key' => $setting['key']],
                [
                    'value' => $setting['value'],
                    'description' => $setting['description'],
                ]
            );
        }
    }
}
