<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_orders', function (Blueprint $table) {
            $table->string('order_type', 32)->nullable()->after('transaction_id_external');
            $table->string('payer_name', 255)->nullable()->after('product_name');
            $table->string('payer_identifier', 128)->nullable()->after('payer_name');
            $table->string('receiver_name', 255)->nullable()->after('payer_identifier');
            $table->string('receiver_identifier', 128)->nullable()->after('receiver_name');
            $table->string('wallet_type', 64)->nullable()->after('currency');
            $table->decimal('total_payment_fee', 24, 8)->nullable()->after('amount');
            $table->text('note')->nullable()->after('total_payment_fee');
            $table->json('extra_info')->nullable()->after('note');
            $table->string('order_status', 64)->nullable()->change();

            $table->index('order_type', 'pay_orders_order_type_idx');
        });
    }

    public function down(): void
    {
        Schema::table('pay_orders', function (Blueprint $table) {
            $table->dropIndex('pay_orders_order_type_idx');
            $table->dropColumn([
                'order_type',
                'payer_name',
                'payer_identifier',
                'receiver_name',
                'receiver_identifier',
                'wallet_type',
                'total_payment_fee',
                'note',
                'extra_info',
            ]);
            $table->string('order_status', 64)->nullable(false)->change();
        });
    }
};
