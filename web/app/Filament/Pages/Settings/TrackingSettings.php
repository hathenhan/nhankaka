<?php

namespace App\Filament\Pages\Settings;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Analytics / ad pixel IDs and raw HTML injected into every storefront page. Administrators only:
 * the HTML boxes run on every visitor's browser, which makes them as powerful as the code itself.
 */
class TrackingSettings extends SettingsPage
{
    protected static ?string $slug = 'settings/tracking';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 30;

    protected static ?string $navigationLabel = 'Tracking';

    protected static ?string $title = 'Mã theo dõi (Tracking)';

    /** Upper bound of a pasted head / body snippet. */
    private const HTML_LIMIT = 20000;

    protected function stringKeys(): array
    {
        return ['tracking.gtm_id', 'tracking.ga4_id', 'tracking.meta_pixel_id', 'tracking.tiktok_pixel_id', 'tracking.head_html', 'tracking.body_html'];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Mã theo dõi')->description('Chỉ nhập ID, không dán cả đoạn script. Các mã được nạp sau khi trang tải xong để không làm chậm website.')->columns(2)->columnSpanFull()->schema([
                TextInput::make('tracking.gtm_id')->label('Google Tag Manager')->placeholder('GTM-XXXXXXX')->maxLength(20)->regex('/^GTM-[A-Z0-9]{4,12}$/')
                    ->validationMessages(['regex' => 'Mã GTM có dạng GTM-XXXXXXX.']),
                TextInput::make('tracking.ga4_id')->label('Google Analytics 4')->placeholder('G-XXXXXXXXXX')->maxLength(20)->regex('/^G-[A-Z0-9]{4,14}$/')
                    ->validationMessages(['regex' => 'Mã GA4 có dạng G-XXXXXXXXXX.']),
                TextInput::make('tracking.meta_pixel_id')->label('Meta (Facebook) Pixel')->placeholder('1234567890123456')->maxLength(20)->regex('/^\d{8,20}$/')
                    ->validationMessages(['regex' => 'Mã Pixel chỉ gồm chữ số.']),
                TextInput::make('tracking.tiktok_pixel_id')->label('TikTok Pixel')->placeholder('CXXXXXXXXXXXXXXXXXXX')->maxLength(30)->regex('/^[A-Z0-9]{8,30}$/')
                    ->validationMessages(['regex' => 'Mã TikTok Pixel gồm chữ in hoa và chữ số.']),
            ]),
            Section::make('Mã HTML tuỳ chỉnh')->columnSpanFull()->schema([
                Callout::make('Cảnh báo bảo mật')
                    ->description('Nội dung bên dưới được chèn NGUYÊN VĂN vào mọi trang của website, không qua kiểm duyệt. Chỉ dán mã từ nguồn bạn tin cậy (Google, Meta, TikTok…). Mã độc hoặc lỗi cú pháp có thể làm hỏng website, đánh cắp thông tin khách hàng hoặc làm mất thứ hạng Google.')
                    ->danger(),
                Textarea::make('tracking.head_html')->label('Chèn vào <head>')->rows(6)->maxLength(self::HTML_LIMIT)->extraInputAttributes(['spellcheck' => 'false', 'style' => 'font-family:ui-monospace,monospace;font-size:13px'])
                    ->helperText('Ví dụ: thẻ meta xác minh tên miền, script đo lường.'),
                Textarea::make('tracking.body_html')->label('Chèn cuối <body>')->rows(6)->maxLength(self::HTML_LIMIT)->extraInputAttributes(['spellcheck' => 'false', 'style' => 'font-family:ui-monospace,monospace;font-size:13px'])
                    ->helperText('Ví dụ: widget chat, noscript.'),
            ]),
        ]);
    }
}
