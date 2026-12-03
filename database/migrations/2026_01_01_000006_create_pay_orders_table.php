<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->unique()->constrained('transactions')->cascadeOnDelete();
            $table->string('merchant_trade_no', 128)->nullable();
            $table->string('prepay_id', 128)->nullable();
            $table->string('transaction_id_external', 128)->nullable();
            $table->string('product_name', 255)->nullable();
            $table->string('currency', 32);
            $table->decimal('amount', 24, 8)->default(0);
            $table->string('order_status', 64);
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index('merchant_trade_no', 'pay_orders_merchant_trade_idx');
            $table->index('prepay_id', 'pay_orders_prepay_id_idx');
            $table->index('transaction_id_external', 'pay_orders_ext_id_idx');
            $table->index('order_status', 'pay_orders_status_idx');
            $table->index('paid_at', 'pay_orders_paid_at_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_orders');
    }
};
