<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'must_change_password')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('must_change_password')->default(false)->after('is_active');
            });
        }

        if (Schema::hasTable('binance_connections') && ! Schema::hasColumn('binance_connections', 'user_id')) {
            Schema::table('binance_connections', function (Blueprint $table) {
                $table->foreignId('user_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('users')
                    ->nullOnDelete();

                $table->index('user_id', 'binance_connections_user_id_idx');
            });

            // Asignar conexiones existentes sin propietario al administrador principal existente sin alterar sus credenciales
            $primaryAdminId = DB::table('users')
                ->join('roles', 'users.role_id', '=', 'roles.id')
                ->where('roles.name', 'super_admin')
                ->orderBy('users.id')
                ->value('users.id');

            if ($primaryAdminId) {
                DB::table('binance_connections')
                    ->whereNull('user_id')
                    ->update(['user_id' => $primaryAdminId]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('binance_connections') && Schema::hasColumn('binance_connections', 'user_id')) {
            Schema::table('binance_connections', function (Blueprint $table) {
                $table->dropForeign(['user_id']);
                $table->dropIndex('binance_connections_user_id_idx');
                $table->dropColumn('user_id');
            });
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'must_change_password')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('must_change_password');
            });
        }
    }
};
