<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('product_name', 150);
            $table->decimal('unit_price_usdt', 24, 8);
            $table->unsignedInteger('quantity');
            $table->decimal('subtotal_usdt', 24, 8);
            $table->timestamps();

            $table->index('order_id', 'order_items_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
