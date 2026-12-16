<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_verification_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('payment_verification_requests', 'result_message')) {
                $table->string('result_message', 255)
                    ->nullable()
                    ->after('verification_outcome');
            }
        });

        DB::table('payment_verification_requests')
            ->whereNull('result_message')
            ->orderBy('id')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $message = match ($row->verification_outcome) {
                        'verified' => 'Pago verificado correctamente.',
                        'amount_mismatch' => 'El monto del pago no coincide.',
                        'no_payments' => 'No se encontraron transferencias al sincronizar con Binance.',
                        'api_error' => 'No se pudo sincronizar con Binance.',
                        'unidentified' => empty(trim((string) ($row->ocr_raw_text ?? '')))
                            ? 'No se pudo leer correctamente el comprobante.'
                            : 'No se pudo identificar la información del comprobante.',
                        default => $row->status === 'APROBADA'
                            ? 'Pago verificado correctamente.'
                            : 'El ID de orden no coincide.',
                    };

                    DB::table('payment_verification_requests')
                        ->where('id', $row->id)
                        ->update(['result_message' => $message]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('payment_verification_requests', function (Blueprint $table) {
            if (Schema::hasColumn('payment_verification_requests', 'result_message')) {
                $table->dropColumn('result_message');
            }
        });
    }
};
