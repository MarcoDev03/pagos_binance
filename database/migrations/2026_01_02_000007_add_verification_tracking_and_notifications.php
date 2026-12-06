<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'admin_result_modal_shown')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->boolean('admin_result_modal_shown')->default(false)->after('verification_notes');
            });
        }

        Schema::table('payment_verification_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('payment_verification_requests', 'attempt_number')) {
                $table->unsignedInteger('attempt_number')->default(1)->after('submitted_code');
            }
            if (! Schema::hasColumn('payment_verification_requests', 'admin_toast_seen_at')) {
                $table->timestamp('admin_toast_seen_at')->nullable()->after('verified_at');
                $table->index('admin_toast_seen_at', 'pvr_admin_toast_idx');
            }
            if (! Schema::hasColumn('payment_verification_requests', 'admin_modal_seen_at')) {
                $table->timestamp('admin_modal_seen_at')->nullable()->after('admin_toast_seen_at');
            }
        });

        DB::table('orders')
            ->where('status', 'PAGADO')
            ->update(['status' => 'VERIFICADO']);
    }

    public function down(): void
    {
        Schema::table('payment_verification_requests', function (Blueprint $table) {
            if (Schema::hasColumn('payment_verification_requests', 'admin_modal_seen_at')) {
                $table->dropColumn('admin_modal_seen_at');
            }
            if (Schema::hasColumn('payment_verification_requests', 'admin_toast_seen_at')) {
                $table->dropIndex('pvr_admin_toast_idx');
                $table->dropColumn('admin_toast_seen_at');
            }
            if (Schema::hasColumn('payment_verification_requests', 'attempt_number')) {
                $table->dropColumn('attempt_number');
            }
        });

        if (Schema::hasColumn('orders', 'admin_result_modal_shown')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('admin_result_modal_shown');
            });
        }
    }
};
