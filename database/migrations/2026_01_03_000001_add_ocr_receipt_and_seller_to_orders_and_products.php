<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'user_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->foreignId('user_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('users')
                    ->nullOnDelete();
                $table->index('user_id', 'products_user_id_idx');
            });
        }

        if (! Schema::hasColumn('orders', 'seller_id')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->foreignId('seller_id')
                    ->nullable()
                    ->after('user_id')
                    ->constrained('users')
                    ->nullOnDelete();
                $table->foreignId('binance_connection_id')
                    ->nullable()
                    ->after('seller_id')
                    ->constrained('binance_connections')
                    ->nullOnDelete();
                $table->index(['seller_id', 'status'], 'orders_seller_status_idx');
            });
        }

        Schema::table('payment_verification_requests', function (Blueprint $table) {
            // Permitir registrar intentos donde el OCR no pudo extraer el ID de orden
            $table->string('submitted_code', 128)->nullable()->change();

            if (! Schema::hasColumn('payment_verification_requests', 'receipt_image_path')) {
                $table->string('receipt_image_path', 255)->nullable()->after('submitted_code');
            }
            if (! Schema::hasColumn('payment_verification_requests', 'receipt_original_name')) {
                $table->string('receipt_original_name', 255)->nullable()->after('receipt_image_path');
            }
            if (! Schema::hasColumn('payment_verification_requests', 'ocr_raw_text')) {
                $table->longText('ocr_raw_text')->nullable()->after('receipt_original_name');
            }
            if (! Schema::hasColumn('payment_verification_requests', 'ocr_extracted_data')) {
                $table->json('ocr_extracted_data')->nullable()->after('ocr_raw_text');
            }
            if (! Schema::hasColumn('payment_verification_requests', 'ocr_order_id')) {
                $table->string('ocr_order_id', 128)->nullable()->after('ocr_extracted_data');
                $table->index('ocr_order_id', 'pvr_ocr_order_id_idx');
            }
            if (! Schema::hasColumn('payment_verification_requests', 'ocr_comparison_result')) {
                $table->string('ocr_comparison_result', 40)->nullable()->after('ocr_order_id');
            }
            if (! Schema::hasColumn('payment_verification_requests', 'binance_source')) {
                $table->string('binance_source', 120)->nullable()->after('verified_receiver_id');
            }
        });

        // Preservar los registros y productos existentes asignándolos al administrador principal sin eliminar datos.
        $primaryConn = DB::table('binance_connections')
            ->whereNotNull('user_id')
            ->where('enabled', true)
            ->orderBy('id')
            ->first(['id', 'user_id']);

        $primaryUserId = $primaryConn?->user_id
            ?? DB::table('payment_settings')->whereNotNull('user_id')->orderBy('id')->value('user_id')
            ?? DB::table('users')
                ->join('roles', 'users.role_id', '=', 'roles.id')
                ->where('roles.name', 'super_admin')
                ->orderBy('users.id')
                ->value('users.id');

        if ($primaryUserId) {
            DB::table('products')
                ->whereNull('user_id')
                ->update(['user_id' => $primaryUserId]);

            DB::table('orders')
                ->whereNull('seller_id')
                ->update([
                    'seller_id' => $primaryUserId,
                    'binance_connection_id' => $primaryConn?->id,
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('payment_verification_requests', function (Blueprint $table) {
            if (Schema::hasColumn('payment_verification_requests', 'ocr_order_id')) {
                $table->dropIndex('pvr_ocr_order_id_idx');
            }

            $cols = array_values(array_filter([
                'receipt_image_path',
                'receipt_original_name',
                'ocr_raw_text',
                'ocr_extracted_data',
                'ocr_order_id',
                'ocr_comparison_result',
                'binance_source',
            ], fn (string $c) => Schema::hasColumn('payment_verification_requests', $c)));

            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        if (Schema::hasColumn('orders', 'seller_id')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropIndex('orders_seller_status_idx');
                $table->dropConstrainedForeignId('binance_connection_id');
                $table->dropConstrainedForeignId('seller_id');
            });
        }

        if (Schema::hasColumn('products', 'user_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropIndex('products_user_id_idx');
                $table->dropConstrainedForeignId('user_id');
            });
        }
    }
};
