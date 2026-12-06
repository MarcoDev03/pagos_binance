<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payment_verification_requests', 'verification_outcome')) {
            Schema::table('payment_verification_requests', function (Blueprint $table) {
                $table->string('verification_outcome', 32)->nullable()->after('status');
                $table->index('verification_outcome', 'pvr_outcome_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payment_verification_requests', 'verification_outcome')) {
            Schema::table('payment_verification_requests', function (Blueprint $table) {
                $table->dropIndex('pvr_outcome_idx');
                $table->dropColumn('verification_outcome');
            });
        }
    }
};
