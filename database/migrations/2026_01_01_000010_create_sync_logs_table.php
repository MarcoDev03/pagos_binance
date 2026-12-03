<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('binance_connection_id')->constrained('binance_connections')->cascadeOnDelete();
            $table->string('module', 32);
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->string('status', 32)->default('running');
            $table->unsignedInteger('records_found')->default(0);
            $table->unsignedInteger('records_inserted')->default(0);
            $table->unsignedInteger('records_updated')->default(0);
            $table->unsignedInteger('records_skipped')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['binance_connection_id', 'module', 'started_at'], 'sync_logs_conn_mod_start_idx');
            $table->index('status', 'sync_logs_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_logs');
    }
};
