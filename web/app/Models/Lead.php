<?php

namespace App\Models;

use App\Enums\LeadStatus;
use App\Enums\LeadType;
use App\Models\Concerns\HasAttribution;
use App\Models\Concerns\PreparesForSave;
use App\Models\Concerns\SyncsWithCrm;
use App\Support\Vn;
use Database\Factories\LeadFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A sales lead: callback request, consultation, contact form, instalment
 * enquiry or showroom booking.
 */
class Lead extends Model
{
    /** @use HasFactory<LeadFactory> */
    use HasAttribution, HasFactory, PreparesForSave, SyncsWithCrm;

    protected $fillable = [
        'type',
        'name',
        'phone',
        'email',
        'message',
        'product_id',
        'page_url',
        'status',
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
            'type' => LeadType::class,
            'status' => LeadStatus::class,
            'crm_synced_at' => 'datetime',
            'crm_sync_attempts' => 'integer',
        ];
    }

    protected function prepareForSave(): void
    {
        $this->clampAttribution();
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return Attribute<string, string>
     */
    protected function phone(): Attribute
    {
        return Attribute::set(static fn (?string $value): string => (string) Vn::normalizePhone($value));
    }
}
