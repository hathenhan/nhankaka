<?php

namespace App\Filament\Resources\FilterGroups\Schemas;

use App\Filament\Support\CategoryOptions;
use App\Filament\Support\Fields;
use App\Models\FilterGroup;
use App\Support\Vn;
use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class FilterGroupForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(2)->components(self::components());
    }

    /**
     * @param  Closure(Get): ?int|null  $categoryId  owner category when the form is used in the
     *                                               category relation manager (no category select then)
     * @return list<Component>
     */
    public static function components(?Closure $categoryId = null): array
    {
        $resolveCategoryId = $categoryId ?? static fn (Get $get): ?int => is_numeric($get('category_id')) ? (int) $get('category_id') : null;

        return [
            ...($categoryId === null ? [
                Select::make('category_id')
                    ->label('Danh mục')
                    ->helperText('Để trống: nhóm lọc dùng chung cho mọi danh mục.')
                    ->options(static fn (): array => CategoryOptions::tree())
                    ->searchable()
                    ->exists('categories', 'id')
                    ->columnSpanFull(),
            ] : []),
            TextInput::make('name')->label('Tên nhóm lọc')->placeholder('Con lăn massage')->required()->maxLength(255),
            TextInput::make('code')
                ->label('Mã trên URL')
                ->placeholder('con-lan')
                ->helperText('Tên tham số trên đường dẫn, ví dụ ?con-lan=4d.')
                ->required()
                ->maxLength(100)
                ->regex(Fields::SLUG_PATTERN)
                ->notIn(['page', 'sort', 'q', 'gia', 'price', 'brand', 'thuong-hieu'])
                ->validationMessages([
                    'regex' => 'Mã chỉ gồm chữ thường không dấu, số và dấu gạch ngang.',
                    'not_in' => 'Mã này đã được hệ thống sử dụng, hãy chọn mã khác.',
                ])
                ->rule(static fn (Get $get, ?Model $record) => Fields::rule(static function (string $code) use ($get, $record, $resolveCategoryId): ?string {
                    $categoryId = $resolveCategoryId($get);

                    $taken = FilterGroup::query()
                        ->where('code', $code)
                        ->where(static fn ($query) => $categoryId === null ? $query->whereNull('category_id') : $query->where('category_id', $categoryId))
                        ->when($record instanceof FilterGroup, static fn ($query) => $query->whereKeyNot($record->getKey()))
                        ->exists();

                    return $taken ? 'Danh mục này đã có nhóm lọc dùng mã này.' : null;
                })),
            TextInput::make('sort_order')->label('Thứ tự')->integer()->minValue(0)->maxValue(65535)->default(0)->required(),
            Toggle::make('is_active')->label('Đang dùng')->default(true)->inline(false),
            Repeater::make('options')
                ->label('Giá trị lọc')
                ->relationship()
                ->orderColumn('sort_order')
                ->reorderable()
                ->columns(2)
                ->defaultItems(0)
                ->addActionLabel('Thêm giá trị')
                ->itemLabel(static fn (array $state): ?string => $state['name'] ?? null)
                ->mutateRelationshipDataBeforeCreateUsing(self::withOptionSlug(...))
                ->mutateRelationshipDataBeforeSaveUsing(self::withOptionSlug(...))
                ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                    $slugs = array_map(
                        static fn (mixed $item): string => self::optionSlug(is_array($item) ? $item : []),
                        is_array($value) ? $value : [],
                    );

                    if (count($slugs) !== count(array_unique($slugs))) {
                        $fail('Các giá trị lọc trong một nhóm phải có mã khác nhau.');
                    }
                })
                ->schema([
                    TextInput::make('name')->label('Tên hiển thị')->placeholder('Con lăn 4D')->required()->maxLength(255),
                    TextInput::make('slug')
                        ->label('Mã trên URL')
                        ->placeholder('4d')
                        ->helperText('Để trống để tự tạo từ tên.')
                        ->maxLength(150)
                        ->regex(Fields::SLUG_PATTERN)
                        ->validationMessages(['regex' => 'Mã chỉ gồm chữ thường không dấu, số và dấu gạch ngang.']),
                ])
                ->columnSpanFull(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withOptionSlug(array $data): array
    {
        $data['slug'] = self::optionSlug($data);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function optionSlug(array $data): string
    {
        $slug = trim((string) ($data['slug'] ?? ''));

        return $slug !== '' ? $slug : Vn::slug((string) ($data['name'] ?? ''));
    }
}
