<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spot_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->unique()->constrained('transactions')->cascadeOnDelete();
            $table->string('symbol', 32);
            $table->string('order_id_external', 64);
            $table->string('order_type', 32);
            $table->string('side', 16);
            $table->decimal('price', 24, 8)->default(0);
            $table->decimal('quantity', 24, 8)->default(0);
            $table->decimal('executed_quantity', 24, 8)->default(0);
            $table->decimal('commission', 24, 8)->default(0);
            $table->string('order_status', 64);
            $table->timestamp('order_time')->nullable();
            $table->timestamps();

            $table->index('symbol', 'spot_orders_symbol_idx');
            $table->index('order_id_external', 'spot_orders_ext_id_idx');
            $table->index(['side', 'order_status'], 'spot_orders_side_status_idx');
            $table->index('order_time', 'spot_orders_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spot_orders');
    }
};
