<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'currency')) {
                $table->string('currency', 16)->default('USDT')->after('price_usdt');
            }
            if (! Schema::hasColumn('products', 'is_available')) {
                $table->boolean('is_available')->default(true)->after('is_active');
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'is_available')) {
                $table->dropColumn('is_available');
            }
            if (Schema::hasColumn('products', 'currency')) {
                $table->dropColumn('currency');
            }
        });
    }
};
