<?php

namespace App\Models;

use App\Enums\PaymentPurpose;
use App\Enums\PaymentTxnStatus;
use App\Models\Concerns\GeneratesCodes;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One payment attempt of an order through a gateway. `txn_ref` is our own unique
 * reference sent to the gateway; `gateway_txn_id` is theirs.
 */
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use GeneratesCodes, HasFactory;

    protected $fillable = [
        'order_id',
        'gateway',
        'purpose',
        'amount',
        'status',
        'txn_ref',
        'gateway_txn_id',
        'bank_code',
        'pay_url',
        'request_payload',
        'response_payload',
        'ipn_payload',
        'failure_reason',
        'paid_at',
        'expires_at',
    ];

    protected $attributes = [
        'purpose' => 'full',
        'status' => 'pending',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => PaymentPurpose::class,
            'amount' => 'integer',
            'status' => PaymentTxnStatus::class,
            'request_payload' => 'array',
            'response_payload' => 'array',
            'ipn_payload' => 'array',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * A unique reference for a new payment of the order.
     *
     * Default: letters and digits only (accepted by every gateway as an order id),
     * e.g. "DH2511294F7K2P8XQ3" = order code without the dash + "P" + 4 random chars.
     * With `numeric: true`: 15 digits (yymmdd + 9 random), for gateways whose order
     * code must be an integer (PayOS); it never starts with 0 and fits a JS safe integer.
     */
    public static function generateTxnRef(Order $order, bool $numeric = false): string
    {
        do {
            $ref = $numeric
                ? now()->format('ymd').str_pad((string) random_int(0, 999_999_999), 9, '0', STR_PAD_LEFT)
                : preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $order->code)).'P'.self::randomCodeSuffix(4);
        } while (static::query()->where('txn_ref', $ref)->exists());

        return $ref;
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function isPending(): bool
    {
        return $this->status === PaymentTxnStatus::Pending;
    }

    public function isSucceeded(): bool
    {
        return $this->status === PaymentTxnStatus::Succeeded;
    }

    /**
     * A pending payment whose gateway session has run out.
     */
    public function hasExpired(): bool
    {
        return $this->isPending() && $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function scopeSucceeded(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), PaymentTxnStatus::Succeeded->value);
    }

    public function scopePending(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), PaymentTxnStatus::Pending->value);
    }
}
