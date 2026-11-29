<?php

namespace App\Services\Perf;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Throwable;

/**
 * Fills the page cache by sending the most visited storefront pages through the
 * HTTP kernel: the home page, every active root category, every rental landing and
 * the most viewed active products.
 *
 * Requests are built on `config('app.url')`, so the cached keys match real traffic
 * only when APP_URL is the public scheme + host of the site.
 */
final class PageCacheWarmer
{
    public function __construct(private readonly Kernel $kernel) {}

    /**
     * Paths to warm, home first, without duplicates.
     *
     * @return list<string>
     */
    public function paths(int $products = 50): array
    {
        $paths = ['/'];

        $roots = Category::query()->active()->roots()->ordered()->get();

        foreach ($roots as $category) {
            $paths[] = $category->url;

            if ($category->rental_url !== null) {
                $paths[] = $category->rental_url;
            }
        }

        if ($products > 0) {
            $top = Product::query()->active()
                ->with('category.parent')
                ->orderByDesc('view_count')
                ->orderBy('id')
                ->limit($products)
                ->get();

            foreach ($top as $product) {
                $paths[] = $product->url;
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * Request every path once. The callback receives (path, status, cache state,
     * milliseconds) after each request.
     *
     * @param  list<string>  $paths
     * @param  callable(string, int, string, float): void  $report
     */
    public function warm(array $paths, callable $report): void
    {
        // Warm-up visits must not leave a session row (database driver) behind per page.
        config(['session.driver' => 'array']);
        app('session')->forgetDrivers();

        foreach ($paths as $path) {
            $request = Request::create(url($path), 'GET', server: [
                'HTTP_USER_AGENT' => 'ToshikoPageCacheWarmer/1.0',
                'HTTP_ACCEPT' => 'text/html',
            ]);

            $started = hrtime(true);

            try {
                $response = $this->kernel->handle($request);
                $status = $response->getStatusCode();
                $state = (string) $response->headers->get('X-Page-Cache', '-');
                $this->kernel->terminate($request, $response);
            } catch (Throwable $e) {
                report($e);
                $status = 0;
                $state = 'ERROR';
            }

            $report($path, $status, $state, (hrtime(true) - $started) / 1e6);
        }
    }
}
