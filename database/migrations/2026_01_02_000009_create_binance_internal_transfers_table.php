<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('binance_internal_transfers')) {
            Schema::create('binance_internal_transfers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('binance_connection_id')->constrained('binance_connections')->cascadeOnDelete();
                $table->string('binance_deposit_id', 128);
                $table->string('tx_id', 255)->nullable();
                $table->string('verifiable_reference', 128)->nullable();
                $table->unsignedTinyInteger('transfer_type')->nullable();
                $table->boolean('is_internal')->default(true);
                $table->string('coin', 24);
                $table->decimal('amount', 24, 8);
                $table->string('network', 48)->nullable();
                $table->string('address', 255)->nullable();
                $table->string('address_tag', 128)->nullable();
                $table->string('source_address', 255)->nullable();
                $table->unsignedTinyInteger('wallet_type')->nullable();
                $table->unsignedSmallInteger('status_code')->default(0);
                $table->string('status_label', 48)->default('PENDING');
                $table->string('confirm_times', 32)->nullable();
                $table->timestamp('transferred_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->foreignId('used_for_order_id')->nullable()->constrained('orders')->nullOnDelete();
                $table->timestamp('used_at')->nullable();
                $table->json('raw_data')->nullable();
                $table->timestamps();

                $table->unique(['binance_connection_id', 'binance_deposit_id'], 'bit_conn_dep_id_unique');
                $table->index('coin', 'bit_coin_idx');
                $table->index('status_label', 'bit_status_idx');
                $table->index('transferred_at', 'bit_transferred_at_idx');
                $table->index('verifiable_reference', 'bit_verifiable_ref_idx');
                $table->index('tx_id', 'bit_tx_id_idx');
            });
        }

        // Registrar permiso independiente para el nuevo módulo sin alterar permisos de Binance Pay
        if (Schema::hasTable('permissions') && Schema::hasTable('roles') && Schema::hasTable('role_permission')) {
            $now = now();
            $permissionId = DB::table('permissions')->where('name', 'binance.internal.view')->value('id');

            if (! $permissionId) {
                $permissionId = DB::table('permissions')->insertGetId([
                    'name' => 'binance.internal.view',
                    'description' => 'Consultar módulo Binance — Transferencias internas',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $roleIds = DB::table('roles')
                ->whereIn('name', ['super_admin', 'operator', 'auditor'])
                ->pluck('id');

            foreach ($roleIds as $roleId) {
                $exists = DB::table('role_permission')
                    ->where('role_id', $roleId)
                    ->where('permission_id', $permissionId)
                    ->exists();

                if (! $exists) {
                    DB::table('role_permission')->insert([
                        'role_id' => $roleId,
                        'permission_id' => $permissionId,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('permissions')) {
            $permId = DB::table('permissions')->where('name', 'binance.internal.view')->value('id');
            if ($permId) {
                DB::table('role_permission')->where('permission_id', $permId)->delete();
                DB::table('permissions')->where('id', $permId)->delete();
            }
        }

        Schema::dropIfExists('binance_internal_transfers');
    }
};
