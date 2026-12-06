<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_verification_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('submitted_code', 128);
            $table->string('status', 40)->default('PENDIENTE');
            $table->foreignId('matched_transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->foreignId('matched_pay_order_id')->nullable()->constrained('pay_orders')->nullOnDelete();
            $table->string('binance_order_id', 128)->nullable();
            $table->string('binance_transaction_id', 128)->nullable();
            $table->decimal('verified_amount', 24, 8)->nullable();
            $table->string('verified_currency', 16)->nullable();
            $table->string('verified_receiver_id', 128)->nullable();
            $table->text('failure_reason')->nullable();
            $table->json('verification_payload')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'pvr_status_created_idx');
            $table->index('submitted_code', 'pvr_submitted_code_idx');
            $table->index(['order_id', 'status'], 'pvr_order_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_verification_requests');
    }
};
