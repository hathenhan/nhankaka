<?php

namespace Tests\Feature\Integration;

use App\Support\Routing\SlugResolver;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The root-level catch-all shares its namespace with every fixed route of every module and package:
 * each fixed first segment must be reserved, so an admin can never give a category or page that slug.
 */
class ReservedSlugsTest extends TestCase
{
    public function test_the_first_segment_of_every_registered_route_is_reserved(): void
    {
        $resolver = app(SlugResolver::class);
        $missing = [];

        foreach (Route::getRoutes() as $route) {
            $segment = explode('/', trim($route->uri(), '/'))[0];

            if ($segment === '' || str_starts_with($segment, '{')) {
                continue;
            }

            if (! $resolver->isReserved($segment)) {
                $missing[$segment] = true;
            }
        }

        $this->assertSame([], array_keys($missing), 'route segments that a category or page slug could shadow');
    }

    public function test_hashed_asset_and_livewire_prefixes_are_reserved(): void
    {
        $resolver = app(SlugResolver::class);

        // Livewire 4 serves its endpoints under /livewire-{hash}; private Vite builds live in /build-{name}.
        $this->assertTrue($resolver->isReserved('livewire-81123366'));
        $this->assertTrue($resolver->isReserved('build-staging'));
        $this->assertFalse($resolver->isReserved('builder'));
        $this->assertFalse($resolver->isReserved('ghe-massage'));
    }

    public function test_robots_txt_closes_the_hashed_livewire_endpoints(): void
    {
        $livewire = collect(Route::getRoutes()->getRoutes())
            ->map(static fn ($route): string => '/'.ltrim($route->uri(), '/'))
            ->filter(static fn (string $uri): bool => str_starts_with($uri, '/livewire'))
            ->values();

        $this->assertNotEmpty($livewire);

        $disallowed = [];
        preg_match_all('/^Disallow: (\S+)$/m', (string) $this->get('/robots.txt')->assertOk()->getContent(), $matches);
        $disallowed = array_unique($matches[1]);

        foreach ($livewire as $uri) {
            $closed = collect($disallowed)->contains(static fn (string $prefix): bool => str_starts_with($uri, $prefix));
            $this->assertTrue($closed, "$uri is not closed by robots.txt");
        }
    }
}
