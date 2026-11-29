<?php

namespace App\Filament\Pages\Settings;

use App\Enums\UserRole;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class SeoSettings extends SettingsPage
{
    protected static ?string $slug = 'settings/seo';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'SEO';

    protected static ?string $title = 'Cài đặt SEO';

    protected static function roles(): array
    {
        return [UserRole::Manager];
    }

    protected function stringKeys(): array
    {
        return ['seo.default_description'];
    }

    protected function nullableKeys(): array
    {
        return ['seo.title_suffix', 'seo.google_site_verification'];
    }

    protected function boolKeys(): array
    {
        return ['seo.index_site'];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Toggle::make('seo.index_site')->label('Cho phép Google lập chỉ mục website')->inline(false)->columnSpanFull()
                ->helperText('TẮT khi website còn đang xây dựng: mọi trang sẽ gửi "noindex". Nhớ BẬT lại khi chính thức ra mắt.'),
            Callout::make('Quan trọng')->description('Tắt lập chỉ mục sẽ khiến toàn bộ website biến mất khỏi Google.')->warning()->columnSpanFull(),
            TextInput::make('seo.title_suffix')->label('Hậu tố tiêu đề')->maxLength(100)->helperText('Gắn sau tiêu đề mỗi trang. Để trống: dùng "| Tên website".'),
            TextInput::make('seo.google_site_verification')->label('Mã xác minh Google Search Console')->maxLength(100)->helperText('Chỉ phần nội dung của thẻ meta google-site-verification.'),
            Textarea::make('seo.default_description')->label('Mô tả mặc định')->rows(3)->maxLength(320)->columnSpanFull()
                ->helperText('Dùng khi trang không có mô tả riêng. Nên 120–160 ký tự.'),
        ]);
    }
}
