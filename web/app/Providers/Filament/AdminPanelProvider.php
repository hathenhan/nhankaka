<?php

namespace App\Providers\Filament;

use App\Filament\Support\InitialsAvatarProvider;
use App\Filament\Support\SentenceCaseActions;
use App\Http\Middleware\SecurityHeaders;
use App\Support\Settings;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Back-office panel at /backend (config site.admin.path) for the `web` guard
 * (table `users`; App\Models\User::canAccessPanel() lets only active staff in).
 *
 * Resources, pages and widgets under app/Filament are discovered, so a new class
 * needs no change here. Access is decided by model policies (app/Policies/README.md);
 * strict authorization makes a resource without a policy fail loudly instead of
 * being open to every role.
 */
class AdminPanelProvider extends PanelProvider
{
    public const GROUP_SALES = 'Bán hàng';

    public const GROUP_CATALOG = 'Sản phẩm';

    public const GROUP_CONTENT = 'Nội dung';

    public const GROUP_SYSTEM = 'Cấu hình';

    public const BRAND_COLOR = '#4C2A92';

    public function boot(): void
    {
        // Resource titles: SentenceCaseTitles (each resource); prebuilt action modals: here.
        SentenceCaseActions::register();
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path((string) config('site.admin.path', 'backend'))
            ->authGuard('web')
            ->login()
            ->strictAuthorization()
            ->spa(false)
            ->brandName(static fn (): string => Settings::get('site.name', 'Toshiko').' Admin')
            ->favicon(static fn (): string => asset('favicon.svg'))
            ->colors(['primary' => self::brandPalette()])
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->navigationGroups([
                NavigationGroup::make(self::GROUP_SALES),
                NavigationGroup::make(self::GROUP_CATALOG),
                NavigationGroup::make(self::GROUP_CONTENT),
                NavigationGroup::make(self::GROUP_SYSTEM),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->pages([Dashboard::class])
            ->widgets([AccountWidget::class])
            ->middleware([
                // The panel does not use the `web` group: without this it has no X-Frame-Options
                // (clickjacking), nosniff, Referrer-Policy or HSTS. CSP already skips backend/*.
                SecurityHeaders::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class]);
    }

    /**
     * Primary palette anchored on the brand purple: shade 600 (buttons, active links in
     * light mode) is exactly #4C2A92 (oklch 0.393 0.161 292.4), the hover shades are the
     * storefront's darker purples. Color::hex() would put the brand colour near shade 900
     * and render buttons in a pale lilac.
     *
     * @return array<int, string>
     */
    public static function brandPalette(): array
    {
        $shades = [
            50 => [0.977, 0.014], 100 => [0.950, 0.033], 200 => [0.905, 0.063], 300 => [0.840, 0.106],
            400 => [0.700, 0.150], 500 => [0.560, 0.175], 600 => [0.393, 0.161], 700 => [0.335, 0.142],
            800 => [0.290, 0.120], 900 => [0.250, 0.095], 950 => [0.200, 0.070],
        ];

        return array_map(static fn (array $shade): string => "oklch({$shade[0]} {$shade[1]} 292.385)", $shades);
    }
}
