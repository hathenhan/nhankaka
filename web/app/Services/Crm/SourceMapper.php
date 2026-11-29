<?php

namespace App\Services\Crm;

use Illuminate\Database\Eloquent\Model;

/**
 * Short CRM source code of an order, lead or quote request.
 *
 * Order of precedence: an explicit `source` of the record that names a known channel
 * ("facebook", "ZALO"), then `utm_source`, then click ids (fbclid, gclid), then the
 * configured default (`crm.source`, "WEB"). The generic values the site itself writes
 * ("web", "product-page", "home") are not channels and fall through. The table lives in
 * config/crm.php (`crm.sources`).
 */
class SourceMapper
{
    public function for(Model $model): string
    {
        $default = (string) config('crm.source', 'WEB');

        return $this->fromChannel($model->getAttribute('source'))
            ?? $this->fromChannel($model->getAttribute('utm_source'))
            ?? $this->fromClickIds($model)
            ?? $default;
    }

    private function fromChannel(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $value = mb_strtolower(trim($value));
        $table = (array) config('crm.sources.utm', []);

        if (isset($table[$value])) {
            return $table[$value];
        }

        // Known codes written as they are ("FB", "zalo").
        foreach (array_unique(array_merge(array_values($table), array_values((array) config('crm.sources.click_ids', [])))) as $code) {
            if ($value === mb_strtolower($code)) {
                return $code;
            }
        }

        // "facebook_ads", "google-search": long keys may appear inside the value.
        foreach ($table as $key => $code) {
            if (mb_strlen((string) $key) >= 4 && str_contains($value, (string) $key)) {
                return $code;
            }
        }

        return null;
    }

    private function fromClickIds(Model $model): ?string
    {
        foreach ((array) config('crm.sources.click_ids', []) as $column => $code) {
            $value = $model->getAttribute($column);

            if (is_string($value) && trim($value) !== '') {
                return $code;
            }
        }

        return null;
    }
}
