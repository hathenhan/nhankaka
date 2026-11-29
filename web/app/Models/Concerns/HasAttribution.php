<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Marketing attribution columns shared by orders, quote requests and leads.
 *
 * The values come straight from query strings and headers, so the bounded string
 * columns are clamped before saving: an over-long click id must never make
 * placing an order fail on a strict database (see clampAttribution()).
 *
 * @mixin Model
 */
trait HasAttribution
{
    /**
     * Column => maximum length in the schema. `referrer`, `landing_page` and
     * `user_agent` are TEXT columns and need no clamp.
     */
    public const ATTRIBUTION_LIMITS = [
        'source' => 50,
        'utm_source' => 255,
        'utm_medium' => 255,
        'utm_campaign' => 255,
        'utm_content' => 255,
        'utm_term' => 255,
        'gclid' => 255,
        'fbclid' => 255,
        'ip' => 45,
    ];

    /**
     * Every attribution column, in schema order (what App\Support\Attribution::toArray() fills).
     */
    public const ATTRIBUTION_COLUMNS = [
        'source', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term',
        'gclid', 'fbclid', 'referrer', 'landing_page', 'ip', 'user_agent',
    ];

    /**
     * Cut the bounded attribution columns down to their schema length.
     * Called from the model's prepareForSave() (see PreparesForSave).
     */
    protected function clampAttribution(): void
    {
        $attributes = $this->getAttributes();

        foreach (self::ATTRIBUTION_LIMITS as $column => $limit) {
            $value = $attributes[$column] ?? null;

            if (is_string($value) && mb_strlen($value) > $limit) {
                $this->setAttribute($column, mb_substr($value, 0, $limit));
            }
        }
    }
}
