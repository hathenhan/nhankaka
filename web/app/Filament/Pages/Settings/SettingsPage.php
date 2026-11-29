<?php

namespace App\Filament\Pages\Settings;

use App\Enums\UserRole;
use App\Filament\Support\RoleAccess;
use App\Providers\Filament\AdminPanelProvider;
use App\Support\Settings;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Support\Arr;
use UnitEnum;

/**
 * Base of the "Cấu hình" pages: a form whose fields are App\Support\Settings keys.
 *
 * The form state is nested by the dotted setting key (`data.site.name`), so a field named
 * `site.name` reads and writes the setting of the same name. Subclasses declare the keys by
 * kind and their form; this class loads the current values, validates, and writes through
 * Settings (which also drops the cached map).
 *
 * Secrets are never loaded into the form: their inputs stay empty, show a "đã lưu"
 * placeholder, and a blank submit keeps the stored value.
 *
 * Access is admin only unless a subclass lists more roles in {@see self::roles()}.
 */
abstract class SettingsPage extends Page
{
    protected static string|UnitEnum|null $navigationGroup = AdminPanelProvider::GROUP_SYSTEM;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /**
     * Roles besides the administrator who may open the page.
     *
     * @return list<UserRole>
     */
    protected static function roles(): array
    {
        return [];
    }

    /**
     * Text settings: a cleared field stores '' so it overrides a non-empty default.
     *
     * @return list<string>
     */
    protected function stringKeys(): array
    {
        return [];
    }

    /**
     * Settings that fall back to the default / .env value when cleared (null is stored).
     *
     * @return list<string>
     */
    protected function nullableKeys(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    protected function boolKeys(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    protected function intKeys(): array
    {
        return [];
    }

    /**
     * Encrypted settings (gateway secrets, CRM password).
     *
     * @return list<string>
     */
    protected function secretKeys(): array
    {
        return [];
    }

    abstract public function form(Schema $schema): Schema;

    public static function canAccess(): bool
    {
        return RoleAccess::has(...static::roles());
    }

    public function mount(): void
    {
        $this->form->fill($this->currentValues());
    }

    #[Unexposed]
    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(2);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Lưu cấu hình')->submit('save')->keyBindings(['mod+s']),
                    ]),
                ]),
        ]);
    }

    /**
     * Page-level actions (header), e.g. a connection test.
     *
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->persist($this->form->getState());

        // Secrets typed this time must not stay in the component state or in the next render.
        $this->form->fill($this->currentValues());

        Notification::make()->title('Đã lưu cấu hình')->success()->send();
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected function persist(array $state): void
    {
        foreach ($this->stringKeys() as $key) {
            Settings::set($key, trim((string) Arr::get($state, $key)));
        }

        foreach ($this->nullableKeys() as $key) {
            $value = trim((string) Arr::get($state, $key));
            Settings::set($key, $value === '' ? null : $value);
        }

        foreach ($this->boolKeys() as $key) {
            Settings::set($key, (bool) Arr::get($state, $key));
        }

        foreach ($this->intKeys() as $key) {
            $value = Arr::get($state, $key);
            Settings::set($key, is_numeric($value) ? (int) $value : 0);
        }

        foreach ($this->secretKeys() as $key) {
            $value = trim((string) Arr::get($state, $key));

            if ($value !== '') {
                Settings::set($key, $value, encrypted: true);
            }
        }
    }

    /**
     * Current values for the form (secrets excluded).
     *
     * @return array<string, mixed>
     */
    protected function currentValues(): array
    {
        $values = [];

        foreach ([...$this->stringKeys(), ...$this->nullableKeys()] as $key) {
            Arr::set($values, $key, Settings::get($key));
        }

        foreach ($this->boolKeys() as $key) {
            Arr::set($values, $key, $this->boolValue($key));
        }

        foreach ($this->intKeys() as $key) {
            Arr::set($values, $key, (int) Settings::get($key, 0));
        }

        return $values;
    }

    /**
     * Current value of a switch; subclasses fall back to .env for payment gateways.
     */
    protected function boolValue(string $key): bool
    {
        return Settings::bool($key);
    }

    /**
     * Placeholder of a secret input: tells whether a value is stored without revealing it.
     */
    protected static function secretPlaceholder(string $key, ?string $configKey = null): string
    {
        if (Settings::has($key)) {
            return '•••••••• đã lưu — để trống để giữ nguyên';
        }

        if ($configKey !== null && filled(config($configKey))) {
            return 'Đang dùng giá trị trong file .env — nhập để thay thế';
        }

        return 'Chưa cấu hình';
    }
}
