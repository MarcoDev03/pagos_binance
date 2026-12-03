<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->unique()->constrained('transactions')->cascadeOnDelete();
            $table->string('movement_type', 32);
            $table->string('coin', 32);
            $table->decimal('amount', 24, 8)->default(0);
            $table->string('network', 64)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('txid', 255)->nullable();
            $table->string('wallet_type', 64)->nullable();
            $table->string('movement_status', 64);
            $table->timestamp('created_at_external')->nullable();
            $table->timestamps();

            $table->index(['movement_type', 'movement_status'], 'wallet_movements_type_status_idx');
            $table->index('coin', 'wallet_movements_coin_idx');
            $table->index('txid', 'wallet_movements_txid_idx');
            $table->index('created_at_external', 'wallet_movements_created_ext_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_movements');
    }
};
