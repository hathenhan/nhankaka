<?php

namespace App\Filament\Exports;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Header action "Xuất CSV" with an optional date range, shared by the list pages.
 */
final class ExportActions
{
    /**
     * @param  class-string<Model>  $model
     * @param  string  $column  the date column the range applies to
     * @param  Closure(Builder, string): mixed  $download  receives the filtered query and the file name
     */
    public static function dateRange(string $model, string $column, string $prefix, Closure $download): Action
    {
        return Action::make('exportCsv')
            ->label('Xuất CSV')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->authorize('viewAny', $model)
            ->modalHeading('Xuất CSV')
            ->modalDescription('Để trống ngày để xuất toàn bộ. File UTF-8 mở được trực tiếp bằng Excel.')
            ->modalSubmitActionLabel('Tải file')
            ->schema([
                DatePicker::make('from')->label('Từ ngày')->native(false)->displayFormat('d/m/Y')->maxDate(now()),
                DatePicker::make('until')->label('Đến ngày')->native(false)->displayFormat('d/m/Y')->afterOrEqual('from'),
            ])
            ->action(static function (array $data) use ($model, $column, $prefix, $download) {
                $query = $model::query()
                    ->when($data['from'] ?? null, static fn (Builder $q, string $from) => $q->where($column, '>=', $from.' 00:00:00'))
                    ->when($data['until'] ?? null, static fn (Builder $q, string $until) => $q->where($column, '<=', $until.' 23:59:59'));

                return $download($query, $prefix.'-'.now()->format('Ymd-His').'.csv');
            });
    }
}
