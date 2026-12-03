<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('binance_connections', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->text('api_key')->nullable();
            $table->text('api_secret_encrypted')->nullable();
            $table->text('pay_api_key')->nullable();
            $table->text('pay_api_secret_encrypted')->nullable();
            $table->string('environment', 20)->default('production');
            $table->json('enabled_modules')->nullable();
            $table->boolean('enabled')->default(true);
            $table->string('connection_status', 32)->default('unconfigured');
            $table->text('last_error')->nullable();
            $table->timestamp('last_connection_at')->nullable();
            $table->timestamps();

            $table->index(['enabled', 'environment'], 'binance_connections_enabled_env_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('binance_connections');
    }
};
