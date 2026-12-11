<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payment_settings') && ! Schema::hasColumn('payment_settings', 'user_id')) {
            Schema::table('payment_settings', function (Blueprint $table) {
                $table->foreignId('user_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('users')
                    ->nullOnDelete();

                $table->unique('user_id', 'payment_settings_user_id_unique');
            });

            // Preservar configuración existente asignándola al administrador que la registró (sin borrar ni sobrescribir datos)
            $fallbackAdminId = DB::table('users')
                ->join('roles', 'users.role_id', '=', 'roles.id')
                ->where('roles.name', 'super_admin')
                ->orderBy('users.id')
                ->value('users.id');

            $existingRows = DB::table('payment_settings')->orderBy('id')->get();
            $assignedUserIds = [];

            foreach ($existingRows as $row) {
                $ownerId = $row->updated_by ?: $fallbackAdminId;
                if ($ownerId && ! in_array((int) $ownerId, $assignedUserIds, true)) {
                    DB::table('payment_settings')
                        ->where('id', $row->id)
                        ->update(['user_id' => $ownerId]);
                    $assignedUserIds[] = (int) $ownerId;
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payment_settings') && Schema::hasColumn('payment_settings', 'user_id')) {
            Schema::table('payment_settings', function (Blueprint $table) {
                $table->dropForeign(['user_id']);
                $table->dropUnique('payment_settings_user_id_unique');
                $table->dropColumn('user_id');
            });
        }
    }
};
