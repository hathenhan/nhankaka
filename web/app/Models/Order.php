<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentOption;
use App\Enums\PaymentStatus;
use App\Events\OrderStatusChanged;
use App\Models\Concerns\GeneratesCodes;
use App\Models\Concerns\HasAttribution;
use App\Models\Concerns\PreparesForSave;
use App\Models\Concerns\SyncsWithCrm;
use App\Services\Sales\OrderReservations;
use App\Support\Vn;
use Database\Factories\OrderFactory;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A placed order: sale lines, rental lines or both. Amounts follow
 * docs/ARCHITECTURE.md §6 and are all int VND.
 *
 * @property-read string $url
 */
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use GeneratesCodes, HasAttribution, HasFactory, PreparesForSave, SyncsWithCrm;

    public const CODE_PREFIX = 'DH';

    public const ACCESS_TOKEN_LENGTH = 40;

    protected $fillable = [
        'code',
        'customer_id',
        'status',
        'payment_status',
        'payment_method',
        'payment_option',
        'customer_name',
        'customer_phone',
        'customer_email',
        'province_code',
        'province_name',
        'ward',
        'address_line',
        'note',
        'wants_vat_invoice',
        'company_name',
        'company_tax_code',
        'company_address',
        'subtotal',
        'rental_total',
        'discount_total',
        'shipping_fee',
        'deposit_total',
        'grand_total',
        'amount_due_now',
        'paid_total',
        'coupon_code',
        'installment',
        'source',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_content',
        'utm_term',
        'gclid',
        'fbclid',
        'referrer',
        'landing_page',
        'ip',
        'user_agent',
        'crm_order_id',
        'crm_synced_at',
        'crm_sync_error',
        'crm_sync_attempts',
        'placed_at',
        'confirmed_at',
        'completed_at',
        'cancelled_at',
        'cancel_reason',
    ];

    /**
     * The guest access token never leaves the server through serialisation.
     */
    protected $hidden = [
        'access_token',
    ];

    protected $attributes = [
        'status' => 'pending',
        'payment_status' => 'unpaid',
        'payment_option' => 'full',
        'wants_vat_invoice' => false,
        'subtotal' => 0,
        'rental_total' => 0,
        'discount_total' => 0,
        'shipping_fee' => 0,
        'deposit_total' => 0,
        'grand_total' => 0,
        'amount_due_now' => 0,
        'paid_total' => 0,
        'source' => 'web',
        'crm_sync_attempts' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'payment_option' => PaymentOption::class,
            'wants_vat_invoice' => 'boolean',
            'subtotal' => 'integer',
            'rental_total' => 'integer',
            'discount_total' => 'integer',
            'shipping_fee' => 'integer',
            'deposit_total' => 'integer',
            'grand_total' => 'integer',
            'amount_due_now' => 'integer',
            'paid_total' => 'integer',
            'installment' => 'array',
            'crm_synced_at' => 'datetime',
            'crm_sync_attempts' => 'integer',
            'placed_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reservations_released_at' => 'datetime',
        ];
    }

    protected function prepareForSave(): void
    {
        if (! $this->exists) {
            if (blank($this->code)) {
                $this->code = self::generateCode();
            }

            // Never mass-assignable: always minted here.
            if (blank($this->access_token)) {
                $this->access_token = Str::random(self::ACCESS_TOKEN_LENGTH);
            }

            if ($this->placed_at === null) {
                $this->placed_at = $this->freshTimestamp();
            }
        }

        $this->clampAttribution();
    }

    /**
     * A fresh unique order code such as "DH251129-4F7K2".
     */
    public static function generateCode(): string
    {
        return self::uniqueDatedCode(self::CODE_PREFIX);
    }

    // -----------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    /**
     * @return HasMany<OrderStatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return HasMany<RentalContract, $this>
     */
    public function rentalContracts(): HasMany
    {
        return $this->hasMany(RentalContract::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<Coupon, $this>
     */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'coupon_code', 'code');
    }

    // -----------------------------------------------------------------
    // Accessors & mutators
    // -----------------------------------------------------------------

    /**
     * Absolute path of the order page: "/don-hang/DH251129-4F7K2".
     *
     * @return Attribute<string, never>
     */
    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => '/don-hang/'.$this->code);
    }

    /**
     * @return Attribute<string, string>
     */
    protected function customerPhone(): Attribute
    {
        return Attribute::set(static fn (?string $value): string => (string) Vn::normalizePhone($value));
    }

    /**
     * Order page path a guest can open without logging in ("…?t={access_token}").
     */
    public function signedUrl(): string
    {
        return $this->url.'?t='.$this->access_token;
    }

    /**
     * Constant-time check of the `t` query parameter of a guest link.
     */
    public function hasValidAccessToken(?string $token): bool
    {
        return is_string($token)
            && $token !== ''
            && filled($this->access_token)
            && hash_equals((string) $this->access_token, $token);
    }

    // -----------------------------------------------------------------
    // Money (docs/ARCHITECTURE.md §6)
    // -----------------------------------------------------------------

    /**
     * What has to be collected through this order before it counts as paid.
     *
     * With `payment_option = full` that is `amount_due_now` (for month rentals only
     * the first period is collected up front; later periods are billed through the
     * rental contract). With a deposit it is everything: grand total plus deposits.
     */
    public function payableTotal(): int
    {
        return $this->payment_option === PaymentOption::Full
            ? $this->amount_due_now
            : $this->grand_total + $this->deposit_total;
    }

    /**
     * Still to be collected before the order counts as paid (never negative).
     */
    public function amountOutstanding(): int
    {
        return max(0, $this->payableTotal() - $this->paid_total);
    }

    /**
     * Still to be collected to confirm the order (the deposit, or everything).
     */
    public function amountDueNowOutstanding(): int
    {
        return max(0, $this->amount_due_now - $this->paid_total);
    }

    public function isPaid(): bool
    {
        return $this->payment_status === PaymentStatus::Paid;
    }

    /**
     * The payment status that `paid_total` implies: paid, deposit_paid or unpaid.
     * `refunded` and `failed` are set explicitly by the flows that cause them.
     */
    public function paymentStatusFromTotals(): PaymentStatus
    {
        if ($this->paid_total <= 0) {
            return PaymentStatus::Unpaid;
        }

        return $this->paid_total >= $this->payableTotal()
            ? PaymentStatus::Paid
            : PaymentStatus::DepositPaid;
    }

    // -----------------------------------------------------------------
    // Lifecycle
    // -----------------------------------------------------------------

    public function canTransitionTo(OrderStatus $to): bool
    {
        if (! $this->status->canTransitionTo($to)) {
            return false;
        }

        // Nothing to give back for an order that was cancelled before any payment.
        return ! ($this->status === OrderStatus::Cancelled && $to === OrderStatus::Refunded && $this->paid_total <= 0);
    }

    public function canBeCancelled(): bool
    {
        return $this->canTransitionTo(OrderStatus::Cancelled);
    }

    /**
     * Move the order to another status: validates the move, stamps the lifecycle
     * columns, writes the history row and fires OrderStatusChanged once committed.
     *
     * A refund also sets `payment_status` to refunded; a cancellation keeps `$note`
     * as the cancel reason when none was recorded.
     *
     * @throws DomainException when the transition is not allowed
     */
    public function transitionTo(OrderStatus $to, ?string $note = null, ?int $userId = null): static
    {
        $connection = $this->getConnection();

        $from = $connection->transaction(function () use ($to, $note, $userId): OrderStatus {
            // Decide on the stored status, under a row lock, not on a possibly stale instance.
            $current = static::query()->whereKey($this->getKey())->lockForUpdate()->value('status');

            if ($current instanceof OrderStatus && $current !== $this->status) {
                $this->status = $current;
                $this->syncOriginalAttribute('status');
            }

            $from = $this->status;

            if (! $this->canTransitionTo($to)) {
                throw new DomainException(sprintf(
                    'Không thể chuyển đơn hàng %s từ "%s" sang "%s".',
                    $this->code,
                    $from->label(),
                    $to->label(),
                ));
            }

            $now = $this->freshTimestamp();
            $this->status = $to;

            if ($to === OrderStatus::Confirmed) {
                $this->confirmed_at ??= $now;
            } elseif ($to === OrderStatus::Completed) {
                $this->completed_at = $now;
            } elseif ($to === OrderStatus::Cancelled) {
                $this->cancelled_at = $now;
                $this->cancel_reason ??= $note === null ? null : Str::limit($note, 497);
            } elseif ($to === OrderStatus::Refunded) {
                $this->payment_status = PaymentStatus::Refunded;
            }

            $this->save();

            // Same transaction, same row lock: the stock, flash-sale quota and coupon use taken at
            // placement come back exactly when the cancellation is stored, and only once. A refund
            // releases nothing: after a cancellation it is already done, and a refunded completed
            // order's goods are physically out (staff restock by hand if they come back).
            if ($to === OrderStatus::Cancelled) {
                app(OrderReservations::class)->release($this);
            }

            $this->statusHistories()->create([
                'from_status' => $from,
                'to_status' => $to,
                'note' => $note,
                'user_id' => $userId,
            ]);

            return $from;
        });

        // Listeners send mail and push to the CRM: only once the change is really stored,
        // also when the caller wraps this in a transaction of its own.
        $connection->afterCommit(function () use ($from, $to): void {
            OrderStatusChanged::dispatch($this, $from, $to);
        });

        return $this;
    }

    // -----------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------

    public function scopeWithStatus(Builder $query, OrderStatus ...$statuses): void
    {
        $query->whereIn(
            $query->qualifyColumn('status'),
            array_map(static fn (OrderStatus $status): string => $status->value, $statuses),
        );
    }

    public function scopePaid(Builder $query): void
    {
        $query->where($query->qualifyColumn('payment_status'), PaymentStatus::Paid->value);
    }

    /**
     * Orders placed with a phone number, whatever format it is typed in.
     */
    public function scopeForPhone(Builder $query, ?string $phone): void
    {
        $query->where($query->qualifyColumn('customer_phone'), (string) Vn::normalizePhone($phone));
    }
}
