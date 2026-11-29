<?php

namespace App\Filament\Support;

use App\Support\Media\ImageUrl;
use App\Support\Money;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Illuminate\Database\Eloquent\Model;

/**
 * Table columns shared by the admin resources.
 */
final class Columns
{
    /**
     * Thumbnail of a stored image path in any form App\Support\Media\ImageUrl knows.
     */
    public static function image(string $name, string $label): ImageColumn
    {
        return ImageColumn::make($name)
            ->label($label)
            ->getStateUsing(static fn (Model $record): string => url(ImageUrl::for(data_get($record, $name), 120)))
            ->imageSize(48)
            ->extraImgAttributes(['loading' => 'lazy', 'style' => 'object-fit:contain;border-radius:6px;']);
    }

    /**
     * VND amount ("27.990.000đ").
     */
    public static function money(string $name, string $label): TextColumn
    {
        return TextColumn::make($name)
            ->label($label)
            ->formatStateUsing(static fn (mixed $state): string => Money::format((int) $state))
            ->sortable()
            ->alignEnd();
    }

    /**
     * Inline on/off switch. Inline columns are not covered by the policy on their
     * own, so the switch is disabled (and refused server-side) without `update`.
     */
    public static function toggle(string $name, string $label): ToggleColumn
    {
        return ToggleColumn::make($name)
            ->label($label)
            ->sortable()
            ->disabled(static fn (Model $record): bool => ! (RoleAccess::user()?->can('update', $record) ?? false));
    }

    public static function updatedAt(): TextColumn
    {
        return TextColumn::make('updated_at')
            ->label('Cập nhật')
            ->dateTime('d/m/Y H:i')
            ->sortable()
            ->toggleable();
    }
}
