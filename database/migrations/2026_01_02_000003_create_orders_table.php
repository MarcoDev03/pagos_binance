<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 40)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('total_usdt', 24, 8)->default(0);
            $table->string('currency', 16)->default('USDT');
            $table->string('status', 40)->default('PENDIENTE DE PAGO');
            $table->string('submitted_transaction_code', 128)->nullable();
            $table->foreignId('pay_transaction_id')->nullable()->unique()->constrained('transactions')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->text('verification_notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status'], 'orders_user_status_idx');
            $table->index('submitted_transaction_code', 'orders_submitted_code_idx');
            $table->index('status', 'orders_status_idx');
            $table->index('created_at', 'orders_created_at_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
