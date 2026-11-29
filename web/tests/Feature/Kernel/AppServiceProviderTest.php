<?php

namespace Tests\Feature\Kernel;

use App\Models\Category;
use App\Models\Product;
use App\Providers\AppServiceProvider;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\MissingAttributeException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Vite;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\Rules\Password;
use ReflectionProperty;
use Tests\TestCase;

class AppServiceProviderTest extends TestCase
{
    use RefreshDatabase;

    private ?string $temporaryViews = null;

    protected function tearDown(): void
    {
        Paginator::defaultView('pagination::tailwind');

        if ($this->temporaryViews !== null) {
            File::deleteDirectory($this->temporaryViews);
        }

        parent::tearDown();
    }

    private function reboot(): void
    {
        (new AppServiceProvider($this->app))->boot();
    }

    public function test_models_are_strict_in_tests_without_any_per_test_switch(): void
    {
        $this->assertTrue(Model::preventsLazyLoading());
        $this->assertTrue(Model::preventsSilentlyDiscardingAttributes());
        $this->assertTrue(Model::preventsAccessingMissingAttributes());

        $root = Category::factory()->create();
        Product::factory()->for($root)->count(2)->create();

        try {
            Product::query()->get()->each(fn (Product $product) => $product->category);
            $this->fail('lazy loading must throw');
        } catch (LazyLoadingViolationException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(MissingAttributeException::class);
        Product::query()->select('id')->first()->name;
    }

    public function test_models_are_not_strict_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->reboot();

        $this->assertFalse(Model::preventsLazyLoading());
        $this->assertFalse(Model::preventsSilentlyDiscardingAttributes());
        $this->assertFalse(Model::preventsAccessingMissingAttributes());

        $this->app['env'] = 'testing';
        $this->reboot();

        $this->assertTrue(Model::preventsLazyLoading());
    }

    public function test_locale_is_vietnamese(): void
    {
        $this->assertSame('vi', $this->app->getLocale());
        $this->assertSame('vi', Carbon::getLocale());
        $this->assertSame('1 giờ trước', Carbon::now()->subHour()->diffForHumans());
        $this->assertSame('tháng 11', CarbonImmutable::parse('2025-11-29')->translatedFormat('F'));
    }

    public function test_default_password_rule_needs_eight_characters(): void
    {
        $passes = fn (string $password): bool => Validator::make(
            ['password' => $password],
            ['password' => ['required', Password::defaults()]],
        )->passes();

        $this->assertFalse($passes('1234567'));
        $this->assertTrue($passes('12345678'));
        $this->assertTrue($passes('mật khẩu'));
    }

    public function test_forms_limiter_allows_six_per_minute_per_ip(): void
    {
        Route::middleware(['web', 'throttle:forms'])->post('/_form', fn () => 'ok');

        for ($i = 0; $i < 6; $i++) {
            $this->post('/_form')->assertOk();
        }

        $this->post('/_form')->assertStatus(429);
        $this->postJson('/_form')->assertStatus(429)
            ->assertExactJson(['ok' => false, 'message' => AppServiceProvider::THROTTLE_MESSAGE])
            ->assertHeader('Retry-After');

        // Another visitor is not affected.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->post('/_form')->assertOk();
    }

    public function test_leads_limiter_allows_five_per_minute_and_is_separate_from_forms(): void
    {
        Route::middleware(['web', 'throttle:leads'])->post('/_lead', fn () => 'ok');
        Route::middleware(['web', 'throttle:forms'])->post('/_form', fn () => 'ok');

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/_lead')->assertOk();
        }

        $this->postJson('/_lead')->assertStatus(429)->assertJsonPath('ok', false);
        $this->post('/_form')->assertOk();
    }

    public function test_login_limiter_counts_per_ip_and_identifier(): void
    {
        Route::middleware(['web', 'throttle:login'])->post('/_login', fn () => 'ok');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/_login', ['login' => 'An@Example.com'])->assertOk();
        }

        $this->post('/_login', ['login' => ' an@example.com '])->assertStatus(429);
        $this->post('/_login', ['login' => 'binh@example.com'])->assertOk();
        $this->post('/_login', ['phone' => '0901234567'])->assertOk();
        $this->post('/_login', ['login' => ['array']])->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->post('/_login', ['login' => 'an@example.com'])->assertOk();
    }

    public function test_payment_ipn_limiter_allows_120_per_minute(): void
    {
        Route::middleware(['web', 'throttle:payment-ipn'])->post('/_ipn', fn () => 'ok');

        for ($i = 0; $i < 120; $i++) {
            $this->post('/_ipn')->assertOk();
        }

        $this->post('/_ipn')->assertStatus(429);
    }

    public function test_https_is_forced_when_app_url_is_https(): void
    {
        $this->assertStringStartsWith('http://', url('/ghe-massage'));

        config(['app.url' => 'https://toshiko.example']);
        $this->reboot();

        $this->assertStringStartsWith('https://', url('/ghe-massage'));
    }

    public function test_vite_build_directory_follows_the_config_value(): void
    {
        $this->assertArrayHasKey('vite_build_directory', config('kernel'));

        $this->withVite();
        $directory = new ReflectionProperty(Vite::class, 'buildDirectory');

        $this->reboot();
        $this->assertSame('build', $directory->getValue($this->app->make(Vite::class)));

        config(['kernel.vite_build_directory' => ' /build-alice/ ']);
        $this->reboot();
        $this->assertSame('build-alice', $directory->getValue($this->app->make(Vite::class)));

        $this->withoutVite();
    }

    public function test_vite_config_and_gitignore_support_side_by_side_builds(): void
    {
        $this->assertStringContainsString(
            "buildDirectory: process.env.VITE_BUILD_DIRECTORY || 'build'",
            (string) file_get_contents(base_path('vite.config.js')),
        );
        $this->assertContains('/public/build-*', file(base_path('.gitignore'), FILE_IGNORE_NEW_LINES));
    }

    public function test_pagination_view_is_the_design_system_component_once_it_exists(): void
    {
        $this->temporaryViews = storage_path('framework/testing/kernel-views-'.bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($this->temporaryViews.'/components/ui');
        File::put($this->temporaryViews.'/components/ui/pagination.blade.php', '<nav>phân trang</nav>');

        View::addLocation($this->temporaryViews);
        $this->reboot();

        $this->assertSame('components.ui.pagination', Paginator::$defaultView);
    }
}
