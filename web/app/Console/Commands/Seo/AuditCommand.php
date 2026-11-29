<?php

namespace App\Console\Commands\Seo;

use App\Services\Seo\Audit\PageReport;
use App\Services\Seo\Audit\SeoAuditor;
use Illuminate\Console\Command;

/**
 * `php artisan seo:audit [--limit=200] [--json]`: renders the storefront through the
 * HTTP kernel and reports what search engines would see. Exit code 1 on errors.
 */
class AuditCommand extends Command
{
    protected $signature = 'seo:audit {--limit=200 : Maximum number of pages to render} {--json : Print the report as JSON}';

    protected $description = 'Kiểm tra SEO on-page của các trang storefront (title, description, h1, canonical, JSON-LD, ảnh, liên kết)';

    public function handle(SeoAuditor $auditor): int
    {
        $limit = (int) $this->option('limit');

        if ($limit < 1) {
            $this->components->error('--limit phải là số nguyên dương.');

            return self::INVALID;
        }

        // The audit renders hundreds of pages in one process: do not fill the session table.
        config(['session.driver' => 'array']);

        $json = (bool) $this->option('json');
        $reports = $auditor->run($limit, $json ? null : fn (PageReport $report) => $this->line($this->summaryLine($report)));

        $inspected = array_filter($reports, static fn (PageReport $r): bool => ! $r->isSkipped());
        $errors = array_sum(array_map(static fn (PageReport $r): int => count($r->errors), $reports));
        $warnings = array_sum(array_map(static fn (PageReport $r): int => count($r->warnings), $reports));
        $skipped = count($reports) - count($inspected);

        if ($json) {
            $this->line((string) json_encode([
                'summary' => [
                    'pages' => count($reports),
                    'inspected' => count($inspected),
                    'skipped' => $skipped,
                    'errors' => $errors,
                    'warnings' => $warnings,
                ],
                'pages' => array_map(static fn (PageReport $r): array => $r->toArray(), $reports),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        } else {
            $this->newLine();

            foreach ($reports as $report) {
                foreach ($report->errors as $message) {
                    $this->line("<fg=red>LỖI</>  {$report->url}: {$message}");
                }

                foreach ($report->warnings as $message) {
                    $this->line("<fg=yellow>CẢNH BÁO</>  {$report->url}: {$message}");
                }
            }

            $this->components->info(sprintf('%d trang: %d đã kiểm tra, %d bỏ qua; %d lỗi, %d cảnh báo.', count($reports), count($inspected), $skipped, $errors, $warnings));
        }

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function summaryLine(PageReport $report): string
    {
        if ($report->isSkipped()) {
            return sprintf('<fg=gray>BỎ QUA</>  %s  %s', $report->url, $report->skipped);
        }

        $state = $report->errors !== [] ? '<fg=red>LỖI</>' : ($report->warnings !== [] ? '<fg=yellow>CẢNH BÁO</>' : '<fg=green>OK</>');

        return sprintf('%s  %s  [%d]  title %d, mô tả %d, %d KB', $state, $report->url, $report->status, mb_strlen((string) $report->title), mb_strlen((string) $report->description), (int) round($report->bytes / 1024));
    }
}
