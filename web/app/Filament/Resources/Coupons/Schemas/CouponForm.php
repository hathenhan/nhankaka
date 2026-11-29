<?php

namespace App\Filament\Resources\Coupons\Schemas;

use App\Enums\CouponScope;
use App\Enums\CouponType;
use App\Filament\Support\CategoryOptions;
use App\Filament\Support\Fields;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class CouponForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('code')
                    ->label('Mã giảm giá')
                    ->placeholder('TOSHIKO500K')
                    ->helperText('Không phân biệt chữ hoa / thường, được lưu dạng chữ in hoa.')
                    ->required()
                    ->maxLength(50)
                    ->regex('/^\s*[A-Za-z0-9_-]+\s*$/')
                    ->validationMessages(['regex' => 'Mã chỉ gồm chữ không dấu, số, dấu gạch ngang hoặc gạch dưới.'])
                    ->dehydrateStateUsing(static fn (?string $state): string => Coupon::normalizeCode((string) $state))
                    ->rule(static fn (?Model $record) => Fields::rule(static function (string $code) use ($record): ?string {
                        $taken = Coupon::query()
                            ->where('code', Coupon::normalizeCode($code))
                            ->when($record instanceof Coupon, static fn ($query) => $query->whereKeyNot($record->getKey()))
                            ->exists();

                        return $taken ? 'Mã giảm giá này đã tồn tại.' : null;
                    })),
                TextInput::make('description')->label('Mô tả')->maxLength(255),
                Select::make('type')
                    ->label('Loại giảm giá')
                    ->options(CouponType::class)
                    ->default(CouponType::Fixed->value)
                    ->required()
                    ->live(),
                Fields::money('value', 'Mức giảm')
                    ->required()
                    ->minValue(1)
                    ->maxValue(static fn (Get $get): int => self::isPercent($get) ? 100 : Fields::MONEY_MAX)
                    ->suffix(static fn (Get $get): string => self::isPercent($get) ? '%' : 'đ'),
                Fields::money('max_discount', 'Giảm tối đa')
                    ->helperText('Chỉ áp dụng cho mã phần trăm. Để trống: không giới hạn.')
                    ->visible(static fn (Get $get): bool => self::isPercent($get)),
                Fields::money('min_order_amount', 'Giá trị đơn tối thiểu')->default(0)->required(),
                TextInput::make('usage_limit')
                    ->label('Số lượt dùng tối đa')
                    ->helperText(static fn (?Coupon $record): string => 'Để trống: không giới hạn.'.($record !== null ? ' Đã dùng: '.$record->used_count.' lượt.' : ''))
                    ->integer()
                    ->minValue(1)
                    ->maxValue(4_294_967_295),
                DateTimePicker::make('starts_at')->label('Bắt đầu')->seconds(false)->native(false)->displayFormat('d/m/Y H:i'),
                DateTimePicker::make('ends_at')
                    ->label('Kết thúc')
                    ->seconds(false)
                    ->native(false)
                    ->displayFormat('d/m/Y H:i')
                    ->after('starts_at')
                    ->validationMessages(['after' => 'Thời điểm kết thúc phải sau thời điểm bắt đầu.']),
                Select::make('scope')
                    ->label('Áp dụng cho')
                    ->options(CouponScope::class)
                    ->default(CouponScope::All->value)
                    ->required()
                    ->live()
                    ->afterStateUpdated(static fn (Set $set) => $set('scope_ids', [])),
                Select::make('scope_ids')
                    ->label(static fn (Get $get): string => self::scope($get) === CouponScope::Products ? 'Sản phẩm áp dụng' : 'Danh mục áp dụng')
                    ->helperText(static fn (Get $get): ?string => self::scope($get) === CouponScope::Categories ? 'Bao gồm cả các danh mục con.' : null)
                    ->multiple()
                    ->searchable()
                    ->required()
                    ->visible(static fn (Get $get): bool => self::scope($get) !== CouponScope::All)
                    ->options(static fn (Get $get): array => self::scope($get) === CouponScope::Categories ? CategoryOptions::tree() : [])
                    ->getSearchResultsUsing(static fn (Get $get, string $search): array => self::scope($get) === CouponScope::Products
                        ? Product::query()->search($search)->limit(50)->pluck('name', 'id')->all()
                        : array_filter(CategoryOptions::tree(), static fn (string $label): bool => mb_stripos($label, $search) !== false))
                    ->getOptionLabelsUsing(static fn (Get $get, array $values): array => self::scope($get) === CouponScope::Products
                        ? Product::query()->whereKey($values)->pluck('name', 'id')->all()
                        : array_intersect_key(CategoryOptions::tree(), array_flip($values)))
                    ->rule(static fn (Get $get): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        $ids = array_values(array_unique(array_map('intval', is_array($value) ? $value : [])));
                        $model = self::scope($get) === CouponScope::Products ? Product::class : Category::class;

                        if ($model::query()->whereKey($ids)->count() !== count($ids)) {
                            $fail('Có mục đã chọn không còn tồn tại.');
                        }
                    })
                    ->dehydrateStateUsing(static fn (mixed $state): array => array_values(array_unique(array_map('intval', is_array($state) ? $state : []))))
                    ->columnSpanFull(),
                Toggle::make('is_active')->label('Đang bật')->default(true)->inline(false),
            ]);
    }

    /**
     * Clean up values that do not belong to the chosen type / scope.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        $type = $data['type'] ?? null;
        $scope = $data['scope'] ?? null;

        if (($type instanceof CouponType ? $type : CouponType::tryFrom((string) $type)) !== CouponType::Percent) {
            $data['max_discount'] = null;
        }

        if (($scope instanceof CouponScope ? $scope : CouponScope::tryFrom((string) $scope)) === CouponScope::All) {
            $data['scope_ids'] = null;
        }

        return $data;
    }

    private static function isPercent(Get $get): bool
    {
        $type = $get('type');

        return $type === CouponType::Percent || $type === CouponType::Percent->value;
    }

    private static function scope(Get $get): CouponScope
    {
        $scope = $get('scope');

        return $scope instanceof CouponScope ? $scope : (CouponScope::tryFrom((string) $scope) ?? CouponScope::All);
    }
}
