<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('binance_connection_id')->constrained('binance_connections')->cascadeOnDelete();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->decimal('free_balance', 24, 8)->default(0);
            $table->decimal('locked_balance', 24, 8)->default(0);
            $table->decimal('total_balance', 24, 8)->default(0);
            $table->timestamp('snapshot_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['binance_connection_id', 'asset_id', 'snapshot_at'], 'account_balances_conn_asset_snap_idx');
            $table->index('snapshot_at', 'account_balances_snapshot_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_balances');
    }
};
