<?php

namespace App\Console\Commands\Content;

use App\Models\Category;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Product;
use App\Models\Store;
use App\Services\Content\DuplicateChecker;
use App\Services\Content\DuplicateReport;
use App\Support\Provinces;
use App\Support\Vn;
use Illuminate\Console\Command;

/**
 * `php artisan content:check-duplicates [--type=all] [--max-containment=10] [--max-run=12] [--json]`:
 * compares the copy now in the database (products with their FAQs and image alts, posts, blog
 * categories, pages, categories with rental copy and FAQs, stores) with the text of the old toshiko.vn site and fails (exit 1) when an
 * item shares too many 5-word sequences with it. Run it after editing content in the admin panel.
 */
class CheckDuplicatesCommand extends Command
{
    public const TYPES = ['products', 'posts', 'post-categories', 'pages', 'categories', 'stores'];

    protected $signature = 'content:check-duplicates
        {--type=all : all|products|posts|post-categories|pages|categories|stores}
        {--max-containment=10 : Tỷ lệ tối đa (%) chuỗi 5 từ trùng với toshiko.vn}
        {--max-run=12 : Số từ liên tiếp trùng tối đa}
        {--json : In kết quả dạng JSON}';

    protected $description = 'Kiểm tra nội dung trong database có trùng văn bản của trang cũ toshiko.vn không (chuỗi 5 từ)';

    public function handle(DuplicateChecker $checker): int
    {
        $type = (string) $this->option('type');
        $maxContainment = $this->option('max-containment');
        $maxRun = $this->option('max-run');

        if ($type !== 'all' && ! in_array($type, self::TYPES, true)) {
            $this->components->error('--type phải là all, '.implode(', ', self::TYPES).'.');

            return self::INVALID;
        }

        if (! is_numeric($maxContainment) || (float) $maxContainment < 0 || (float) $maxContainment > 100) {
            $this->components->error('--max-containment phải là số từ 0 đến 100.');

            return self::INVALID;
        }

        if (! ctype_digit((string) $maxRun) || (int) $maxRun < DuplicateChecker::SHINGLE - 1) {
            $this->components->error('--max-run phải là số nguyên từ '.(DuplicateChecker::SHINGLE - 1).' trở lên.');

            return self::INVALID;
        }

        $maxContainment = (float) $maxContainment;
        $maxRun = (int) $maxRun;
        $json = (bool) $this->option('json');
        $types = $type === 'all' ? self::TYPES : [$type];

        $results = [];
        $summary = [];

        foreach ($types as $kind) {
            $summary[$kind] = ['items' => 0, 'passed' => 0, 'failed' => 0];

            foreach ($this->items($kind) as [$key, $texts, $ignore]) {
                $report = $checker->check($texts, $ignore);
                $ok = $report->passes($maxContainment, $maxRun);

                $summary[$kind]['items']++;
                $summary[$kind][$ok ? 'passed' : 'failed']++;
                $results[] = ['type' => $kind, 'key' => $key, 'pass' => $ok] + $report->toArray();

                if (! $json) {
                    $this->printLine($kind, $key, $report, $ok);
                }
            }
        }

        $failed = array_sum(array_column($summary, 'failed'));

        if ($json) {
            $this->line((string) json_encode([
                'limits' => ['max_containment' => $maxContainment, 'max_run' => $maxRun],
                'summary' => $summary,
                'items' => $results,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        } else {
            $this->newLine();
            $this->table(
                ['Loại', 'Số mục', 'Đạt', 'Trùng'],
                array_map(static fn (string $kind, array $row): array => [$kind, $row['items'], $row['passed'], $row['failed']], array_keys($summary), $summary)
            );

            $message = sprintf('Giới hạn: tối đa %s%% chuỗi 5 từ trùng, tối đa %d từ liên tiếp trùng với toshiko.vn.', rtrim(rtrim(number_format($maxContainment, 1, '.', ''), '0'), '.'), $maxRun);

            if ($failed > 0) {
                $this->components->error("{$failed} mục còn trùng nội dung với toshiko.vn. {$message}");
            } else {
                $this->components->info("Không có mục nào trùng nội dung với toshiko.vn. {$message}");
            }
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function printLine(string $kind, string $key, DuplicateReport $report, bool $ok): void
    {
        $this->line(sprintf(
            '%s  %5.1f%%  run=%3d  %s/%s',
            $ok ? '<fg=green>ĐẠT  </>' : '<fg=red>TRÙNG</>',
            $report->containment(),
            $report->longestRun,
            $kind,
            $key
        ));

        if (! $ok && $report->runText !== '') {
            $this->line('        đoạn trùng dài nhất: "'.mb_strimwidth($report->runText, 0, 200, '…').'"');
        }
    }

    /**
     * Items of one type as [key, texts, ignored facts].
     *
     * @return iterable<array{0: string, 1: list<?string>, 2: list<?string>}>
     */
    private function items(string $kind): iterable
    {
        return match ($kind) {
            'products' => $this->products(),
            'posts' => $this->posts(),
            'post-categories' => $this->postCategories(),
            'pages' => $this->pages(),
            'categories' => $this->categories(),
            'stores' => $this->stores(),
        };
    }

    /**
     * @return iterable<array{0: string, 1: list<?string>, 2: list<?string>}>
     */
    private function products(): iterable
    {
        $query = Product::query()->with(['faqs', 'images'])->orderBy('id');

        foreach ($query->lazy(100) as $product) {
            $texts = [
                $product->short_description,
                $product->description,
                ...DuplicateChecker::textsOf($product->highlights ?? []),
                ...DuplicateChecker::textsOf($product->promotions ?? []),
                $product->warranty_text,
                $product->rental_summary,
                $product->rental_terms,
                $product->meta_title,
                $product->meta_description,
            ];

            foreach ($product->faqs as $faq) {
                $texts[] = $faq->question;
                $texts[] = $faq->answer;
            }

            foreach ($product->images as $image) {
                $texts[] = $image->alt;
            }

            // Names and model codes are facts, not copied prose.
            yield [$product->slug, $texts, [$product->name, $product->model, $product->sku]];
        }
    }

    /**
     * @return iterable<array{0: string, 1: list<?string>, 2: list<?string>}>
     */
    private function posts(): iterable
    {
        foreach (Post::query()->orderBy('id')->lazy(100) as $post) {
            yield [$post->slug, [
                $post->title,
                $post->excerpt,
                $post->content,
                ...DuplicateChecker::textsOf($post->faqs ?? []),
                $post->meta_title,
                $post->meta_description,
            ], []];
        }
    }

    /**
     * @return iterable<array{0: string, 1: list<?string>, 2: list<?string>}>
     */
    private function postCategories(): iterable
    {
        foreach (PostCategory::query()->orderBy('id')->lazy(100) as $category) {
            yield [$category->slug, [$category->description, $category->meta_title, $category->meta_description], [$category->name]];
        }
    }

    /**
     * @return iterable<array{0: string, 1: list<?string>, 2: list<?string>}>
     */
    private function pages(): iterable
    {
        foreach (Page::query()->orderBy('id')->lazy(100) as $page) {
            yield [$page->slug, [$page->title, $page->content, $page->meta_title, $page->meta_description], []];
        }
    }

    /**
     * @return iterable<array{0: string, 1: list<?string>, 2: list<?string>}>
     */
    private function categories(): iterable
    {
        foreach (Category::query()->orderBy('id')->lazy(100) as $category) {
            yield [$category->slug, [
                $category->short_description,
                $category->content,
                ...DuplicateChecker::textsOf($category->faqs ?? []),
                $category->meta_title,
                $category->meta_description,
                $category->rental_short_description,
                $category->rental_content,
                ...DuplicateChecker::textsOf($category->rental_faqs ?? []),
                $category->rental_meta_title,
                $category->rental_meta_description,
            ], [$category->name, $category->rental_name]];
        }
    }

    /**
     * @return iterable<array{0: string, 1: list<?string>, 2: list<?string>}>
     */
    private function stores(): iterable
    {
        foreach (Store::query()->orderBy('id')->lazy(100) as $store) {
            // A store's name, address, phone and hours must stay exactly as they are (same NAP
            // data everywhere): they are not counted as copied text.
            yield [$store->slug, [$store->description], [
                $store->name,
                $store->address,
                $store->phone,
                Vn::formatPhone($store->phone),
                $store->opening_hours,
                Provinces::name($store->province_code),
            ]];
        }
    }
}
