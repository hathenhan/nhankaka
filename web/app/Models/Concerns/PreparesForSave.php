<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Runs the model's prepareForSave() right before every save.
 *
 * This deliberately does not use the `saving` / `creating` model events: columns
 * the row cannot exist without (order codes, slugs, search text…) must also be
 * filled when events are muted, e.g. under Event::fake() in a test or with
 * saveQuietly(). Bulk writes through the query builder still bypass it.
 *
 * @mixin Model
 */
trait PreparesForSave
{
    /**
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        $this->prepareForSave();

        return parent::save($options);
    }

    /**
     * Fill or normalise attributes that must be in place before the row is written.
     */
    abstract protected function prepareForSave(): void;
}
