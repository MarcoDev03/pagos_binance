<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentVerificationRequest extends Model
{
    public const STATUS_PENDIENTE = 'PENDIENTE';
    public const STATUS_APROBADA = 'APROBADA';
    public const STATUS_RECHAZADA = 'RECHAZADA';

    public const OUTCOME_VERIFIED = 'verified';
    public const OUTCOME_NO_PAYMENTS = 'no_payments';
    public const OUTCOME_MISMATCH = 'mismatch';
    public const OUTCOME_AMOUNT_MISMATCH = 'amount_mismatch';
    public const OUTCOME_API_ERROR = 'api_error';
    public const OUTCOME_UNIDENTIFIED = 'unidentified';
    public const OUTCOME_UNCONFIRMED = 'unconfirmed';

    protected $fillable = [
        'order_id',
        'user_id',
        'submitted_code',
        'receipt_image_path',
        'receipt_original_name',
        'ocr_raw_text',
        'ocr_extracted_data',
        'ocr_order_id',
        'ocr_comparison_result',
        'attempt_number',
        'status',
        'verification_outcome',
        'matched_transaction_id',
        'matched_pay_order_id',
        'binance_order_id',
        'binance_transaction_id',
        'verified_amount',
        'verified_currency',
        'verified_receiver_id',
        'binance_source',
        'failure_reason',
        'verification_payload',
        'checked_at',
        'verified_at',
        'admin_toast_seen_at',
        'admin_modal_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'verified_amount' => 'decimal:8',
            'ocr_extracted_data' => 'array',
            'verification_payload' => 'array',
            'checked_at' => 'datetime',
            'verified_at' => 'datetime',
            'admin_toast_seen_at' => 'datetime',
            'admin_modal_seen_at' => 'datetime',
        ];
    }

    public function hasReceiptImage(): bool
    {
        return ! empty($this->receipt_image_path);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function matchedTransaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'matched_transaction_id');
    }

    public function matchedPayOrder(): BelongsTo
    {
        return $this->belongsTo(PayOrder::class, 'matched_pay_order_id');
    }
}
