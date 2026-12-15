<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'verification_attempts')) {
                $table->unsignedInteger('verification_attempts')
                    ->default(0)
                    ->after('status');
            }

            if (! Schema::hasColumn('orders', 'max_verification_attempts')) {
                $table->unsignedInteger('max_verification_attempts')
                    ->default(3)
                    ->after('verification_attempts');
            }
        });

        // Sincronizar pedidos históricos que ya tengan intentos registrados
        $counts = DB::table('payment_verification_requests')
            ->select('order_id', DB::raw('COUNT(*) as total_attempts'))
            ->groupBy('order_id')
            ->get();

        foreach ($counts as $row) {
            DB::table('orders')
                ->where('id', $row->order_id)
                ->update([
                    'verification_attempts' => (int) $row->total_attempts,
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'max_verification_attempts')) {
                $table->dropColumn('max_verification_attempts');
            }

            if (Schema::hasColumn('orders', 'verification_attempts')) {
                $table->dropColumn('verification_attempts');
            }
        });
    }
};
