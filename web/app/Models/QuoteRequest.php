<?php

namespace App\Models;

use App\Enums\QuoteNeed;
use App\Enums\QuoteStatus;
use App\Models\Concerns\GeneratesCodes;
use App\Models\Concerns\HasAttribution;
use App\Models\Concerns\PreparesForSave;
use App\Models\Concerns\SyncsWithCrm;
use App\Support\Vn;
use Database\Factories\QuoteRequestFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * B2B quote request (forklift, battery, ice machine, bulk purchase or rental).
 */
class QuoteRequest extends Model
{
    /** @use HasFactory<QuoteRequestFactory> */
    use GeneratesCodes, HasAttribution, HasFactory, PreparesForSave, SyncsWithCrm;

    public const CODE_PREFIX = 'BG-';

    protected $fillable = [
        'code',
        'customer_name',
        'phone',
        'email',
        'company_name',
        'tax_code',
        'province_code',
        'need',
        'product_id',
        'quantity',
        'rental_duration',
        'message',
        'status',
        'quoted_amount',
        'assigned_user_id',
        'internal_note',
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
    ];

    protected $attributes = [
        'quantity' => 1,
        'status' => 'new',
        'source' => 'web',
        'crm_sync_attempts' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'need' => QuoteNeed::class,
            'quantity' => 'integer',
            'status' => QuoteStatus::class,
            'quoted_amount' => 'integer',
            'crm_synced_at' => 'datetime',
            'crm_sync_attempts' => 'integer',
        ];
    }

    protected function prepareForSave(): void
    {
        if (! $this->exists && blank($this->code)) {
            $this->code = self::generateCode();
        }

        $this->clampAttribution();
    }

    /**
     * A fresh unique quote code such as "BG-251129-Q4M8Z".
     */
    public static function generateCode(): string
    {
        return self::uniqueDatedCode(self::CODE_PREFIX);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /**
     * @return Attribute<string, string>
     */
    protected function phone(): Attribute
    {
        return Attribute::set(static fn (?string $value): string => (string) Vn::normalizePhone($value));
    }
}
