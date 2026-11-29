<?php

namespace App\Filament\Pages\Settings;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Throwable;

/**
 * Login of the Toshiko CRM. Whether orders are pushed at all is the server switch CRM_ENABLED.
 */
class CrmSettings extends SettingsPage
{
    protected static ?string $slug = 'settings/crm';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static ?int $navigationSort = 60;

    protected static ?string $navigationLabel = 'CRM';

    protected static ?string $title = 'Kết nối CRM Toshiko';

    protected function nullableKeys(): array
    {
        return ['crm.email'];
    }

    protected function secretKeys(): array
    {
        return ['crm.password'];
    }

    public function form(Schema $schema): Schema
    {
        $enabled = (bool) config('crm.enabled');

        return $schema->components([
            Callout::make($enabled ? 'CRM đang BẬT' : 'CRM đang TẮT')
                ->description($enabled
                    ? 'Đơn hàng, khách tiềm năng và yêu cầu báo giá mới được đẩy sang '.config('crm.base_url').' qua hàng đợi.'
                    : 'Chưa gửi dữ liệu nào sang CRM. Bật bằng biến môi trường CRM_ENABLED=true trên máy chủ (không đổi được từ trang quản trị).')
                ->color($enabled ? 'success' : 'gray')
                ->columnSpanFull(),
            Section::make('Tài khoản đăng nhập CRM')->description('Để trống email để dùng TOSHIKO_CRM_EMAIL trong file .env.')->columns(2)->columnSpanFull()->schema([
                TextInput::make('crm.email')->label('Email CRM')->email()->maxLength(255)->placeholder((string) config('crm.email')),
                TextInput::make('crm.password')->label('Mật khẩu CRM')->password()->autocomplete('new-password')->maxLength(255)
                    ->placeholder(static fn (): string => static::secretPlaceholder('crm.password', 'crm.password')),
            ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('ping')
                ->label('Kiểm tra kết nối')
                ->icon(Heroicon::OutlinedSignal)
                ->color('gray')
                ->action(function (): void {
                    try {
                        $code = Artisan::call('crm:ping');
                        $output = trim(Str::limit(Artisan::output(), 300));
                    } catch (Throwable $e) {
                        report($e);
                        $code = 1;
                        $output = 'Không thực hiện được phép thử.';
                    }

                    $notification = Notification::make()->title($code === 0 ? 'Kết nối CRM thành công' : 'Kết nối CRM thất bại')->body($output);
                    ($code === 0 ? $notification->success() : $notification->danger())->send();
                }),
        ];
    }
}
