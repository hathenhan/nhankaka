<?php

namespace App\Services\Seo\Audit;

use App\Support\Routing\SlugResolver;
use Closure;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use ReflectionException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders storefront pages through the HTTP kernel (no network) and checks what
 * search engines read: status, title, description, h1, canonical, robots,
 * JSON-LD, image attributes, a sample of internal links and the HTML size.
 *
 * A page whose module is not built yet (HTTP 501, or a controller class that
 * does not exist) is reported as skipped, not as a failure.
 */
class SeoAuditor
{
    /** Distinct internal links requested per audit, over all pages. */
    public const LINK_BUDGET = 100;

    /** Links taken from one page. */
    public const LINKS_PER_PAGE = 12;

    /** Paths that are not storefront pages. */
    private const NOT_PAGES = '#^/(backend|livewire|storage|img|build|css|js|fonts|images|feed|sitemap|api|gio-hang|thanh-toan|tai-khoan|payment|webhooks)(/|$)|\.(xml|txt|jpg|jpeg|png|webp|svg|gif|css|js|pdf|ico)$#i';

    /** @var array<string, array{int, ?string}> */
    private array $linkCache = [];

    public function __construct(
        private readonly HtmlInspector $inspector,
        private readonly AuditTargets $targets,
    ) {}

    /**
     * @param  Closure(PageReport): void|null  $progress  called after each page
     * @return list<PageReport>
     */
    public function run(int $limit, ?Closure $progress = null): array
    {
        $reports = [];
        $this->linkCache = [];

        foreach ($this->targets->collect($limit) as $target) {
            $reports[] = $report = $this->audit($target['url'], $target['kind']);

            if ($progress !== null) {
                $progress($report);
            }
        }

        $this->flagDuplicates($reports, 'title', 'Title');
        $this->flagDuplicates($reports, 'description', 'Meta description');

        return $reports;
    }

    public function audit(string $path, string $kind): PageReport
    {
        $report = new PageReport($path, $kind);
        $response = $this->fetch($path);
        $report->status = $response->getStatusCode();

        if ($this->isNotBuilt($response, $path)) {
            $report->skipped = $report->status === 404 ? 'chưa có route (module chưa triển khai)' : 'chưa triển khai (HTTP '.$report->status.')';

            return $report;
        }

        if ($report->status >= 300 && $report->status < 400) {
            $report->warn('Chuyển hướng '.$report->status.' tới '.$response->headers->get('Location'));

            return $report;
        }

        if ($report->status !== 200) {
            $report->error('HTTP '.$report->status);

            return $report;
        }

        $links = $this->inspector->inspect($report, (string) $response->getContent(), $this->siteUrl());
        $this->checkLinks($report, $links);

        return $report;
    }

    /**
     * @param  list<string>  $links
     */
    private function checkLinks(PageReport $report, array $links): void
    {
        $checked = 0;

        foreach (array_unique($links) as $link) {
            if ($checked >= self::LINKS_PER_PAGE || preg_match(self::NOT_PAGES, (string) parse_url($link, PHP_URL_PATH)) === 1) {
                continue;
            }

            if (! isset($this->linkCache[$link]) && count($this->linkCache) >= self::LINK_BUDGET) {
                continue;
            }

            $checked++;
            [$status, $skipped] = $this->linkCache[$link] ??= $this->probe($link);

            if ($skipped === null && $status >= 400) {
                $report->brokenLinks[] = $link;
                $report->error("Liên kết nội bộ lỗi {$status}: {$link}");
            }
        }
    }

    /**
     * @return array{int, ?string}
     */
    private function probe(string $link): array
    {
        $response = $this->fetch($link);

        return [$response->getStatusCode(), $this->isNotBuilt($response, $link) ? 'not built' : null];
    }

    /**
     * @param  list<PageReport>  $reports
     */
    private function flagDuplicates(array $reports, string $field, string $label): void
    {
        $groups = [];

        foreach ($reports as $report) {
            $value = $report->{$field};

            if (! $report->isSkipped() && $value !== null && $value !== '' && $report->status === 200) {
                $groups[mb_strtolower($value)][] = $report;
            }
        }

        foreach ($groups as $group) {
            if (count($group) > 1) {
                foreach ($group as $report) {
                    $report->warn("{$label} trùng với ".(count($group) - 1).' trang khác');
                }
            }
        }
    }

    protected function fetch(string $path): Response
    {
        $kernel = app(Kernel::class);
        $request = Request::create(rtrim($this->siteUrl(), '/').'/'.ltrim($path, '/'), 'GET', [], [], [], [
            'HTTP_USER_AGENT' => 'toshiko-seo-audit',
            'HTTP_ACCEPT' => 'text/html',
        ]);

        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        return $response;
    }

    /**
     * 501 from a controller stub, a controller class that does not exist yet, or a 404 for a
     * path under a reserved prefix (`/tin-tuc/...`) that only the catch-all route answered:
     * the module that owns the prefix has not registered its routes.
     */
    private function isNotBuilt(Response $response, string $path): bool
    {
        if ($response->getStatusCode() === 501) {
            return true;
        }

        if ($response->getStatusCode() === 404 && $this->isUnroutedReservedPath($path)) {
            return true;
        }

        $exception = $response->exception ?? null;

        if (! $exception instanceof Throwable) {
            return false;
        }

        if ($exception instanceof HttpExceptionInterface) {
            return $exception->getStatusCode() === 501;
        }

        return $exception instanceof BindingResolutionException
            || ($exception instanceof ReflectionException && str_contains($exception->getMessage(), 'does not exist'));
    }

    private function isUnroutedReservedPath(string $path): bool
    {
        $segment = explode('/', ltrim((string) parse_url($path, PHP_URL_PATH), '/'))[0];

        if ($segment === '' || ! app(SlugResolver::class)->isReserved($segment)) {
            return false;
        }

        try {
            $route = app('router')->getRoutes()->match(Request::create($this->siteUrl().'/'.ltrim($path, '/')));
        } catch (HttpExceptionInterface) {
            return true;
        }

        return $route->isFallback;
    }

    private function siteUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }
}
