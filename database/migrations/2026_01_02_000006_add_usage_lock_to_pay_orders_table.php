<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_orders', function (Blueprint $table) {
            $table->foreignId('used_for_order_id')
                ->nullable()
                ->unique('pay_orders_used_for_order_unique')
                ->after('paid_at')
                ->constrained('orders')
                ->nullOnDelete();
            $table->timestamp('used_at')->nullable()->after('used_for_order_id');
        });
    }

    public function down(): void
    {
        Schema::table('pay_orders', function (Blueprint $table) {
            $table->dropForeign(['used_for_order_id']);
            $table->dropUnique('pay_orders_used_for_order_unique');
            $table->dropColumn(['used_for_order_id', 'used_at']);
        });
    }
};
