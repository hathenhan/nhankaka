<?php

namespace App\Filament\Pages\Settings;

use App\Enums\UserRole;
use App\Filament\Support\Fields;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class GeneralSettings extends SettingsPage
{
    protected static ?string $slug = 'settings/general';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Cài đặt chung';

    protected static ?string $title = 'Cài đặt chung';

    protected static function roles(): array
    {
        return [UserRole::Manager];
    }

    protected function stringKeys(): array
    {
        return [
            'site.name', 'site.tagline', 'site.legal_name', 'site.tax_code', 'site.address', 'site.hotline_sales',
            'site.hotline_warranty', 'site.email', 'site.opening_hours', 'site.zalo_url', 'site.facebook_url',
            'site.youtube_url', 'site.tiktok_url', 'site.messenger_url', 'site.promo_bar_text',
        ];
    }

    protected function nullableKeys(): array
    {
        return ['site.logo_path', 'site.og_image_path', 'site.promo_bar_url'];
    }

    protected function intKeys(): array
    {
        return ['site.founding_year'];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thương hiệu')->columns(2)->columnSpanFull()->schema([
                TextInput::make('site.name')->label('Tên website')->required()->maxLength(100),
                TextInput::make('site.tagline')->label('Khẩu hiệu')->maxLength(255),
                Fields::image('site.logo_path', 'Logo', 'branding')->helperText('Ảnh nền trong suốt (PNG / WebP), cao khoảng 80 px. Để trống: dùng logo mặc định.'),
                Fields::image('site.og_image_path', 'Ảnh chia sẻ mặc định', 'branding')->helperText('1200×630 px. Dùng khi trang không có ảnh riêng (Facebook, Zalo…).'),
            ]),
            Section::make('Doanh nghiệp & liên hệ')->columns(2)->columnSpanFull()->schema([
                TextInput::make('site.legal_name')->label('Tên pháp lý')->maxLength(255),
                TextInput::make('site.tax_code')->label('Mã số thuế')->maxLength(20),
                Textarea::make('site.address')->label('Địa chỉ')->rows(2)->maxLength(500)->columnSpanFull(),
                TextInput::make('site.hotline_sales')->label('Hotline bán hàng')->tel()->maxLength(30),
                TextInput::make('site.hotline_warranty')->label('Hotline bảo hành')->tel()->maxLength(30),
                TextInput::make('site.email')->label('Email liên hệ')->email()->maxLength(255),
                TextInput::make('site.opening_hours')->label('Giờ làm việc')->maxLength(255),
                TextInput::make('site.founding_year')->label('Năm thành lập')->integer()->minValue(1900)->maxValue((int) date('Y')),
            ]),
            Section::make('Mạng xã hội')->columns(2)->columnSpanFull()->schema([
                TextInput::make('site.zalo_url')->label('Zalo')->url()->maxLength(500),
                TextInput::make('site.messenger_url')->label('Messenger')->url()->maxLength(500),
                TextInput::make('site.facebook_url')->label('Facebook')->url()->maxLength(500),
                TextInput::make('site.youtube_url')->label('YouTube')->url()->maxLength(500),
                TextInput::make('site.tiktok_url')->label('TikTok')->url()->maxLength(500),
            ]),
            Section::make('Thanh thông báo đầu trang')->description('Dòng chữ chạy trên cùng website. Để trống nội dung để ẩn thanh.')->columns(2)->columnSpanFull()->schema([
                TextInput::make('site.promo_bar_text')->label('Nội dung')->maxLength(255)->columnSpanFull(),
                TextInput::make('site.promo_bar_url')->label('Liên kết (không bắt buộc)')->maxLength(500)->placeholder('/khuyen-mai hoặc https://…')
                    ->rule(static fn () => Fields::rule(static fn (string $url): ?string => (str_starts_with($url, '/') && ! str_starts_with($url, '//')) || preg_match('~^https?://~i', $url) === 1
                        ? null
                        : 'Liên kết phải bắt đầu bằng "/" hoặc "https://".')),
            ]),
        ]);
    }
}
