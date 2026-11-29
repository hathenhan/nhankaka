<?php

namespace App\Providers;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * The storefront is Vietnamese only.
     */
    public const LOCALE = 'vi';

    public const THROTTLE_MESSAGE = 'Bạn thao tác quá nhanh. Vui lòng thử lại sau ít phút.';

    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureModels();
        $this->configureLocale();
        $this->configurePasswords();
        $this->configureRateLimiters();
        $this->configureUrls();
        $this->configurePagination();
        $this->configureVite();
    }

    /**
     * Strict Eloquent everywhere but production: lazy loading, silently discarded
     * attributes and reads of attributes that were not selected all throw, so the
     * mistake is found in development and in the tests instead of in the query log.
     */
    private function configureModels(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
    }

    private function configureLocale(): void
    {
        $this->app->setLocale(self::LOCALE);

        Carbon::setLocale(self::LOCALE);
        CarbonImmutable::setLocale(self::LOCALE);
    }

    private function configurePasswords(): void
    {
        Password::defaults(static fn (): Password => Password::min(8));
    }

    /**
     * Named limiters, used as `throttle:<name>`:
     * forms 6/min, leads 5/min, payment-ipn 120/min per IP; login 5/min per IP + identifier.
     */
    private function configureRateLimiters(): void
    {
        $tooMany = static function (Request $request, array $headers) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => self::THROTTLE_MESSAGE], 429, $headers);
            }

            throw new ThrottleRequestsException(self::THROTTLE_MESSAGE, null, $headers);
        };

        RateLimiter::for('forms', static fn (Request $request): Limit => Limit::perMinute(6)
            ->by('forms|'.$request->ip())
            ->response($tooMany));

        RateLimiter::for('leads', static fn (Request $request): Limit => Limit::perMinute(5)
            ->by('leads|'.$request->ip())
            ->response($tooMany));

        RateLimiter::for('login', static fn (Request $request): Limit => Limit::perMinute(5)
            ->by('login|'.$request->ip().'|'.self::loginIdentifier($request))
            ->response($tooMany));

        RateLimiter::for('payment-ipn', static fn (Request $request): Limit => Limit::perMinute(120)
            ->by('payment-ipn|'.$request->ip()));
    }

    /**
     * What the visitor is trying to log in as (field `login`, `email` or `phone`),
     * normalised so that case and spacing do not open extra attempts.
     */
    private static function loginIdentifier(Request $request): string
    {
        foreach (['login', 'email', 'phone', 'username'] as $field) {
            $value = $request->input($field);

            if (is_string($value) && trim($value) !== '') {
                return sha1(Str::lower(Str::transliterate(trim($value))));
            }
        }

        return '-';
    }

    /**
     * Behind a TLS-terminating proxy the generated URLs must still be https.
     */
    private function configureUrls(): void
    {
        if (str_starts_with(strtolower((string) config('app.url')), 'https://')) {
            URL::forceScheme('https');
        }
    }

    /**
     * The design system ships the pagination markup as <x-ui.pagination>; use it
     * for `$paginator->links()` as soon as it exists.
     */
    private function configurePagination(): void
    {
        if ($this->app['view']->exists('components.ui.pagination')) {
            Paginator::defaultView('components.ui.pagination');
        }
    }

    /**
     * VITE_BUILD_DIRECTORY (see config/kernel.php and vite.config.js) lets several
     * checkouts build their assets side by side under public/.
     */
    private function configureVite(): void
    {
        $directory = config('kernel.vite_build_directory');

        if (is_string($directory) && trim($directory, " /\t\n") !== '') {
            Vite::useBuildDirectory(trim($directory, " /\t\n"));
        }
    }
}
