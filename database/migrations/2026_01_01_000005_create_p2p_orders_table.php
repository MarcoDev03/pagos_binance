<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('p2p_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->unique()->constrained('transactions')->cascadeOnDelete();
            $table->string('order_number', 64);
            $table->string('trade_type', 16);
            $table->string('asset', 32);
            $table->string('fiat', 16);
            $table->decimal('amount', 24, 8)->default(0);
            $table->decimal('unit_price', 24, 8)->default(0);
            $table->decimal('total_price', 24, 8)->default(0);
            $table->string('payment_method', 128)->nullable();
            $table->string('counterparty_reference', 128)->nullable();
            $table->string('order_status', 64);
            $table->timestamp('created_at_external')->nullable();
            $table->timestamp('completed_at_external')->nullable();
            $table->timestamps();

            $table->index('order_number', 'p2p_orders_order_number_idx');
            $table->index(['trade_type', 'order_status'], 'p2p_orders_type_status_idx');
            $table->index('asset', 'p2p_orders_asset_idx');
            $table->index('created_at_external', 'p2p_orders_created_ext_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('p2p_orders');
    }
};
