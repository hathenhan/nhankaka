<?php

namespace App\Filament\Resources\System\Users;

use App\Enums\UserRole;
use App\Filament\Resources\System\Users\Pages\ManageUsers;
use App\Filament\Support\SentenceCaseTitles;
use App\Models\User;
use App\Providers\Filament\AdminPanelProvider;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Password;
use UnitEnum;

/**
 * Back-office accounts. Administrators only. Accounts are deactivated, never deleted, so order
 * history and quote assignments stay attributable.
 */
class UserResource extends Resource
{
    use SentenceCaseTitles;

    protected static ?string $model = User::class;

    protected static ?string $slug = 'users';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = AdminPanelProvider::GROUP_SYSTEM;

    protected static ?int $navigationSort = 80;

    protected static ?string $modelLabel = 'người dùng';

    protected static ?string $pluralModelLabel = 'người dùng';

    protected static ?string $navigationLabel = 'Người dùng';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Họ tên')->required()->maxLength(255),
            TextInput::make('email')->label('Email đăng nhập')->email()->required()->maxLength(255)->unique(ignoreRecord: true),
            Select::make('role')->label('Vai trò')->options(UserRole::class)->required()->native(false)->default(UserRole::Content->value)
                ->helperText('Quản lý: mọi thứ trừ người dùng và khoá thanh toán. Kinh doanh: đơn hàng, khách, báo giá. Biên tập: nội dung và SEO.')
                ->rule(static fn (?Model $record, Get $get) => static fn (string $attribute, mixed $value, \Closure $fail) => ($error = self::guardError($record, $value, (bool) $get('is_active'))) ? $fail($error) : null),
            Toggle::make('is_active')->label('Đang hoạt động')->default(true)->inline(false)
                ->helperText('Tài khoản bị khoá không đăng nhập được.')
                ->rule(static fn (?Model $record, Get $get) => static fn (string $attribute, mixed $value, \Closure $fail) => ($error = self::guardError($record, $get('role'), (bool) $value)) ? $fail($error) : null),
            TextInput::make('password')
                ->label(static fn (string $operation): string => $operation === 'create' ? 'Mật khẩu' : 'Đổi mật khẩu (để trống nếu giữ nguyên)')
                ->password()
                ->revealable()
                ->autocomplete('new-password')
                ->required(static fn (string $operation): bool => $operation === 'create')
                ->rule(Password::min(8))
                ->confirmed()
                ->dehydrated(static fn (?string $state): bool => filled($state)),
            TextInput::make('password_confirmation')->label('Nhập lại mật khẩu')->password()->revealable()->autocomplete('new-password')->dehydrated(false),
        ]);
    }

    /**
     * Error text when saving this role / active flag on $record would break the account safety rules.
     */
    public static function guardError(?Model $record, mixed $role, bool $active): ?string
    {
        if (! $record instanceof User) {
            return null;
        }

        $newRole = $role instanceof UserRole ? $role : UserRole::tryFrom((string) $role);

        return $newRole === null ? null : UserGuard::check(auth()->user(), $record, $newRole, $active);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Họ tên')->searchable()->sortable()->weight('bold'),
                TextColumn::make('email')->label('Email')->searchable()->copyable(),
                TextColumn::make('role')->label('Vai trò')->badge()->sortable(),
                IconColumn::make('is_active')->label('Hoạt động')->boolean(),
                TextColumn::make('created_at')->label('Tạo lúc')->dateTime('d/m/Y')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('role')->label('Vai trò')->options(UserRole::class),
                TernaryFilter::make('is_active')->label('Hoạt động'),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    self::toggleActiveAction(),
                    self::resetPasswordAction(),
                ]),
            ]);
    }

    public static function toggleActiveAction(): Action
    {
        return Action::make('toggleActive')
            ->label(static fn (User $record): string => $record->is_active ? 'Khoá tài khoản' : 'Mở khoá')
            ->icon(static fn (User $record): Heroicon => $record->is_active ? Heroicon::OutlinedLockClosed : Heroicon::OutlinedLockOpen)
            ->color(static fn (User $record): string => $record->is_active ? 'danger' : 'success')
            ->authorize('update')
            ->requiresConfirmation()
            ->action(static function (User $record): void {
                $error = self::guardError($record, $record->role, ! $record->is_active);

                if ($error !== null) {
                    Notification::make()->title('Không thực hiện được')->body($error)->danger()->send();

                    return;
                }

                $record->update(['is_active' => ! $record->is_active]);
                Notification::make()->title($record->is_active ? 'Đã mở khoá tài khoản' : 'Đã khoá tài khoản')->success()->send();
            });
    }

    public static function resetPasswordAction(): Action
    {
        return Action::make('resetPassword')
            ->label('Đặt lại mật khẩu')
            ->icon(Heroicon::OutlinedKey)
            ->authorize('update')
            ->requiresConfirmation()
            ->modalHeading('Đặt lại mật khẩu')
            ->modalDescription('Mật khẩu mới có hiệu lực ngay. Hãy gửi cho người dùng qua kênh an toàn.')
            ->schema([
                TextInput::make('password')->label('Mật khẩu mới')->password()->revealable()->required()->rule(Password::min(8))->confirmed()->autocomplete('new-password'),
                TextInput::make('password_confirmation')->label('Nhập lại mật khẩu mới')->password()->revealable()->required()->autocomplete('new-password'),
            ])
            ->action(static function (User $record, array $data): void {
                $record->update(['password' => $data['password']]);
                Notification::make()->title('Đã đặt lại mật khẩu')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ManageUsers::route('/')];
    }
}
