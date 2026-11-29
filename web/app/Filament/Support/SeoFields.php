<?php

namespace App\Filament\Support;

use App\Support\Seo\SeoData;
use App\Support\Settings;
use Closure;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Illuminate\Database\Eloquent\Model;

/**
 * Meta title / meta description inputs with length counters and a live
 * Google-style snippet + canonical URL preview. Reusable for every model that has
 * `meta_title` / `meta_description` (or prefixed variants such as `rental_meta_*`).
 */
final class SeoFields
{
    public const TITLE_LENGTH = 60;

    public const DESCRIPTION_LENGTH = 155;

    /**
     * @param  Closure(Get, ?Model): ?string  $path  public path of the page ("/ghe-massage/t90"), null while unknown
     * @param  list<string>  $titleFallbacks  form fields used when the meta title is empty
     * @param  list<string>  $descriptionFallbacks  form fields used when the meta description is empty
     * @return list<Component>
     */
    public static function make(
        Closure $path,
        string $titleField = 'meta_title',
        string $descriptionField = 'meta_description',
        array $titleFallbacks = ['name'],
        array $descriptionFallbacks = ['short_description'],
    ): array {
        return [
            TextInput::make($titleField)
                ->label('Thẻ tiêu đề (meta title)')
                ->maxLength(255)
                ->live(debounce: 400)
                ->hint(static fn (?string $state): string => mb_strlen((string) $state).'/'.self::TITLE_LENGTH.' ký tự')
                ->hintColor(static fn (?string $state): string => mb_strlen((string) $state) > self::TITLE_LENGTH ? 'danger' : 'gray')
                ->helperText('Nên dưới '.self::TITLE_LENGTH.' ký tự. Để trống để dùng tên.')
                ->columnSpanFull(),
            Textarea::make($descriptionField)
                ->label('Thẻ mô tả (meta description)')
                ->rows(3)
                ->maxLength(500)
                ->live(debounce: 400)
                ->hint(static fn (?string $state): string => mb_strlen((string) $state).'/'.self::DESCRIPTION_LENGTH.' ký tự')
                ->hintColor(static fn (?string $state): string => mb_strlen((string) $state) > self::DESCRIPTION_LENGTH ? 'danger' : 'gray')
                ->helperText('Nên dưới '.self::DESCRIPTION_LENGTH.' ký tự. Để trống để dùng mô tả ngắn.')
                ->columnSpanFull(),
            View::make('filament.forms.seo-preview')
                ->viewData(static function (Get $get, ?Model $record) use ($path, $titleField, $descriptionField, $titleFallbacks, $descriptionFallbacks): array {
                    $title = self::firstFilled($get, [$titleField, ...$titleFallbacks]);
                    $description = self::firstFilled($get, [$descriptionField, ...$descriptionFallbacks]);
                    $publicPath = $path($get, $record);
                    $siteName = (string) Settings::get('site.name', config('app.name'));

                    return [
                        'title' => $title === '' ? '' : $title.' | '.$siteName,
                        'description' => SeoData::excerpt($description, 160),
                        'url' => $publicPath === null ? null : url($publicPath),
                        'siteName' => $siteName,
                    ];
                })
                ->columnSpanFull(),
        ];
    }

    /**
     * @param  list<string>  $fields
     */
    private static function firstFilled(Get $get, array $fields): string
    {
        foreach ($fields as $field) {
            $value = $get($field);

            if (is_string($value) && trim(strip_tags($value)) !== '') {
                return trim($value);
            }
        }

        return '';
    }
}
