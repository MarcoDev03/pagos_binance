<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('binance_connection_id')->constrained('binance_connections')->cascadeOnDelete();
            $table->foreignId('asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->string('module', 32);
            $table->string('external_id', 128);
            $table->string('order_number', 128)->nullable();
            $table->string('transaction_type', 64);
            $table->string('direction', 16)->default('IN');
            $table->decimal('amount', 24, 8)->default(0);
            $table->decimal('price', 24, 8)->nullable();
            $table->decimal('total', 24, 8)->nullable();
            $table->string('fiat_currency', 16)->nullable();
            $table->decimal('fiat_amount', 24, 8)->nullable();
            $table->decimal('fee', 24, 8)->default(0);
            $table->string('status', 32)->default('PENDING');
            $table->timestamp('transaction_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->json('raw_data')->nullable();
            $table->timestamps();

            $table->unique(['binance_connection_id', 'module', 'external_id'], 'transactions_conn_module_ext_unique');
            $table->index(['module', 'status', 'transaction_date'], 'transactions_mod_status_date_idx');
            $table->index(['asset_id', 'transaction_date'], 'transactions_asset_date_idx');
            $table->index('transaction_type', 'transactions_type_idx');
            $table->index('order_number', 'transactions_order_number_idx');
            $table->index('transaction_date', 'transactions_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
