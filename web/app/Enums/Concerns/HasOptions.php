<?php

namespace App\Enums\Concerns;

/**
 * Shared helpers for the string-backed enums: Filament label + option lists.
 *
 * @mixin \BackedEnum
 */
trait HasOptions
{
    /**
     * Filament\Support\Contracts\HasLabel.
     */
    public function getLabel(): string
    {
        return $this->label();
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * value => Vietnamese label, ready for a <select> or a validation message.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
