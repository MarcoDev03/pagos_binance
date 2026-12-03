<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 32)->unique();
            $table->string('name', 100)->nullable();
            $table->unsignedTinyInteger('precision')->default(8);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active', 'assets_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assets');
    }
};
