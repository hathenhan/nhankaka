<?php

namespace App\Filament\Pages\Settings;

use App\Enums\UserRole;
use App\Filament\Support\Fields;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ShippingSettings extends SettingsPage
{
    protected static ?string $slug = 'settings/shipping';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?int $navigationSort = 40;

    protected static ?string $navigationLabel = 'Vận chuyển & đặt cọc';

    protected static ?string $title = 'Vận chuyển & đặt cọc';

    protected static function roles(): array
    {
        return [UserRole::Manager];
    }

    protected function stringKeys(): array
    {
        return ['shipping.note'];
    }

    protected function nullableKeys(): array
    {
        return ['checkout.order_notify_email', 'checkout.lead_notify_email'];
    }

    protected function boolKeys(): array
    {
        return ['checkout.deposit_enabled'];
    }

    protected function intKeys(): array
    {
        return ['shipping.free_threshold', 'shipping.flat_fee', 'checkout.deposit_percent', 'checkout.deposit_min_order'];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Phí vận chuyển')->description('Danh mục được đánh dấu "miễn phí vận chuyển" luôn có phí 0đ. Các đơn còn lại tính theo bên dưới.')->columns(2)->columnSpanFull()->schema([
                Fields::money('shipping.flat_fee', 'Phí vận chuyển cố định')->helperText('0đ = miễn phí.'),
                Fields::money('shipping.free_threshold', 'Miễn phí khi đơn từ')->helperText('0đ = không có ngưỡng miễn phí.'),
                Textarea::make('shipping.note')->label('Ghi chú hiển thị cho khách')->rows(3)->maxLength(500)->columnSpanFull(),
            ]),
            Section::make('Đặt cọc khi đặt hàng')->columns(2)->columnSpanFull()->schema([
                Toggle::make('checkout.deposit_enabled')->label('Cho phép khách đặt cọc')->inline(false)->columnSpanFull(),
                TextInput::make('checkout.deposit_percent')->label('Tỷ lệ cọc (%)')->integer()->minValue(1)->maxValue(100)->required()->suffix('%'),
                Fields::money('checkout.deposit_min_order', 'Chỉ cho cọc với đơn từ')->helperText('Đơn nhỏ hơn mức này phải thanh toán đủ.'),
            ]),
            Section::make('Email nhận thông báo')->description('Để trống: không gửi thông báo.')->columns(2)->columnSpanFull()->schema([
                TextInput::make('checkout.order_notify_email')->label('Đơn hàng mới')->email()->maxLength(255),
                TextInput::make('checkout.lead_notify_email')->label('Khách tiềm năng và yêu cầu báo giá')->email()->maxLength(255),
            ]),
        ]);
    }
}
