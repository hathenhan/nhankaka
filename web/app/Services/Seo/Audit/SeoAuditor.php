<?php

namespace App\Services\Seo\Audit;

use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders storefront pages through the HTTP kernel (no network) and checks what
 * search engines read: status, title, description, h1, canonical, robots,
 * JSON-LD, image attributes, a sample of internal links and the HTML size.
 *
 * Every page that does not answer 200 is a finding: a redirect is a warning, anything
 * else (404, 500, a 501 stub) an error.
 */
class SeoAuditor
{
    /** Distinct internal links requested per audit, over all pages. */
    public const LINK_BUDGET = 100;

    /** Links taken from one page. */
    public const LINKS_PER_PAGE = 12;

    /** Paths that are not storefront pages. */
    private const NOT_PAGES = '#^/(backend|livewire|storage|img|build|css|js|fonts|images|feed|sitemap|api|gio-hang|thanh-toan|tai-khoan|payment|webhooks)(/|$)|\.(xml|txt|jpg|jpeg|png|webp|svg|gif|css|js|pdf|ico)$#i';

    /** @var array<string, int> status per probed link */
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
            $status = $this->linkCache[$link] ??= $this->fetch($link)->getStatusCode();

            if ($status >= 400) {
                $report->brokenLinks[] = $link;
                $report->error("Liên kết nội bộ lỗi {$status}: {$link}");
            }
        }
    }

    /**
     * @param  list<PageReport>  $reports
     */
    private function flagDuplicates(array $reports, string $field, string $label): void
    {
        $groups = [];

        foreach ($reports as $report) {
            $value = $report->{$field};

            if ($value !== null && $value !== '' && $report->status === 200) {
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

    private function siteUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }
}
