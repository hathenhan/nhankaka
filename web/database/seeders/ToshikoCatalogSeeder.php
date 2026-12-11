<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\FilterGroup;
use App\Models\FilterOption;
use App\Models\Product;
use App\Support\Vn;
use Database\Seeders\Support\CategoryActivation;
use Database\Seeders\Support\Snapshot;
use Database\Seeders\Support\ToshikoMapping;
use Illuminate\Database\Seeder;

/**
 * Imports database/seeders/data/toshiko/products.json (the live toshiko.vn catalogue) into
 * the new category tree: products, images, specs, FAQs, colour variants, filter options and
 * extra listing collections. Needs CatalogStructureSeeder first. No reviews or ratings.
 *
 * Prose (short description, description, highlights, promotions, warranty, FAQs, meta) comes
 * from the rewrite overlay database/seeders/data/rewrite/products/<slug>.json when there is one
 * (Snapshot::rewrite), so the new store does not repeat toshiko.vn's text.
 */
class ToshikoCatalogSeeder extends Seeder
{
    /** Live-site filter group code => [new group code, label prefix to strip]. */
    private const GROUP_MAP = [
        'con-lan-massage' => ['con-lan', 'Con lăn '],
        'ray-massage' => ['ray', ''],
        'dieu-khien' => ['dieu-khien', 'Điều khiển '],
    ];

    /** @var array<string, Category> */
    private array $categories = [];

    /** @var array<string, array<string, FilterOption>> "root:group" => option slug => option */
    private array $options = [];

    /** @var array<string, int> */
    private array $featuredCount = [];

    public function run(): void
    {
        $this->ensureStructure();

        $products = Snapshot::read('products');
        usort($products, static fn (array $a, array $b): int => ($a['sort_order'] ?? 0) <=> ($b['sort_order'] ?? 0));

        // Before any write: validates every overlay and fails when SEED_REQUIRE_REWRITE is on.
        $missing = Snapshot::missingRewrites('products', array_column($products, 'slug'));

        $imported = 0;

        foreach ($products as $row) {
            $this->import($row);
            $imported++;
        }

        $inactive = CategoryActivation::sync();

        $this->command?->info("Đã nhập {$imported} sản phẩm từ snapshot toshiko.vn.");
        Snapshot::warnMissingRewrites($this->command, 'products', $missing, $imported);

        if ($inactive !== []) {
            $this->command?->warn('Danh mục con chưa có sản phẩm (đã tắt): '.implode(', ', $inactive));
        }
    }

    private function ensureStructure(): void
    {
        if (! Category::query()->where('slug', 'ghe-massage')->exists()) {
            $this->call(CatalogStructureSeeder::class);
        }

        foreach (Category::query()->with('parent')->get() as $category) {
            $this->categories[$category->slug] = $category;
        }

        $groups = FilterGroup::query()->with(['options', 'category'])->get();

        foreach ($groups as $group) {
            foreach ($group->options as $option) {
                $this->options[$group->category->slug.':'.$group->code][$option->slug] = $option;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function import(array $row): void
    {
        $placement = ToshikoMapping::placement($row);
        $category = $this->categories[$placement['category']];
        $root = $category->parent ?? $category;

        $existing = Product::query()->firstWhere('slug', $row['slug']);
        $sku = Snapshot::skuTaken($row['sku'] ?? null, $existing?->id) ? null : ($row['sku'] ?: null);

        $badges = (array) ($row['badges'] ?? []);
        $price = (int) ($row['price'] ?? 0);
        $onRequest = (bool) ($row['price_on_request'] ?? false) || $price <= 0;
        $listPrice = (int) ($row['list_price'] ?? 0);
        $rewrite = Snapshot::rewrite('products', $row['slug']);

        $description = $rewrite !== null && array_key_exists('description_html', $rewrite)
            ? Snapshot::rewriteHtml(Snapshot::rewriteText($rewrite, 'description_html', null))
            : Snapshot::html($row['description_html'] ?? null);

        $short = $rewrite !== null
            ? Snapshot::rewriteText($rewrite, 'short_description', null) ?? Snapshot::shortDescription(null, Snapshot::rewriteText($rewrite, 'meta_description', null), $description)
            : Snapshot::shortDescription($row['short_description'] ?? null, $row['meta_description'] ?? null, $description);

        $highlights = Snapshot::rewriteList($rewrite, 'highlights', array_values(array_filter((array) ($row['highlights'] ?? []))));

        if ($highlights === []) {
            $highlights = array_slice(array_values(array_filter(array_column((array) ($row['features'] ?? []), 'name'))), 0, 5);
        }

        $featured = ($this->featuredCount[$root->slug] ?? 0) < 8;
        $this->featuredCount[$root->slug] = ($this->featuredCount[$root->slug] ?? 0) + 1;

        $product = Product::query()->updateOrCreate(['slug' => $row['slug']], [
            'category_id' => $category->id,
            'brand_id' => $this->brand($row['brand'] ?? 'Toshiko')->id,
            'name' => $row['name'],
            'sku' => $sku,
            'model' => $row['model'] ?: null,
            'short_description' => $short,
            'description' => $description,
            'highlights' => $highlights,
            'promotions' => Snapshot::rewriteList($rewrite, 'promotions', array_values((array) ($row['promotions'] ?? []))),
            'price' => $onRequest ? 0 : $price,
            'list_price' => ! $onRequest && $listPrice > $price ? $listPrice : null,
            'price_on_request' => $onRequest,
            'allows_sale' => true,
            'allows_rental' => false,
            'installment_available' => in_array('Trả góp 0%', $badges, true) || $price >= 3_000_000,
            'stock_status' => in_array($row['stock_status'] ?? 'in_stock', ['in_stock', 'out_of_stock', 'preorder', 'contact'], true) ? $row['stock_status'] : 'in_stock',
            'warranty_text' => Snapshot::rewriteText($rewrite, 'warranty_text', $row['warranty_text'] ?: null),
            'video_url' => $row['video_url'] ?: null,
            'sold_count' => (int) ($row['sold_count'] ?? 0),
            'is_active' => true,
            'is_featured' => $featured,
            'is_hot_sale' => in_array('Hot Sale', $badges, true) || (bool) ($row['is_hot_sale'] ?? false),
            'is_demo' => false,
            'meta_title' => Snapshot::rewriteText($rewrite, 'meta_title', $row['meta_title'] ?: null),
            'meta_description' => Snapshot::rewriteText($rewrite, 'meta_description', $row['meta_description'] ?: null),
            'weight_kg' => $this->weight($row),
            'source_url' => $row['source_url'] ?? null,
        ]);

        $this->images($product, $row, Snapshot::rewriteList($rewrite, 'image_alts', []));
        $this->specs($product, $row);
        $this->faqs($product, Snapshot::rewriteList($rewrite, 'faqs', (array) ($row['faqs'] ?? [])));
        $this->variants($product, $row, $onRequest ? 0 : $price);

        $extra = array_values(array_filter(array_map(
            fn (string $slug): ?int => ($this->categories[$slug] ?? null)?->id,
            $placement['extra']
        )));
        $product->extraCategories()->sync($extra);

        $this->attachFilters($product, $row, $root, $category);
    }

    private function brand(string $name): Brand
    {
        $slug = Vn::slug($name) ?: 'toshiko';

        return Brand::query()->firstOrCreate(['slug' => $slug], ['name' => $name]);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function weight(array $row): ?float
    {
        foreach ((array) ($row['specs'] ?? []) as $spec) {
            if (preg_match('/^(khối lượng|trọng lượng)/iu', $spec['label']) && preg_match('/^(\d+(?:[.,]\d+)?)\s*kg$/iu', trim($spec['value']), $m)) {
                return (float) str_replace(',', '.', $m[1]);
            }
        }

        return null;
    }

    /**
     * Alt texts are not taken from the snapshot (toshiko.vn's wording): the primary image is
     * described by the product name, the others by "<name> – ảnh N", unless the overlay gives
     * `image_alts` (one string per position, primary first).
     *
     * @param  array<string, mixed>  $row
     * @param  array<int, mixed>  $alts
     */
    private function images(Product $product, array $row, array $alts = []): void
    {
        $product->images()->delete();

        $urls = [];

        // The live site's thumbnail is a clean product cut-out, while the first gallery image is
        // usually a banner with large text: the thumbnail is the primary image (cards, tiles, feeds).
        if (! empty($row['thumbnail'])) {
            $urls[$row['thumbnail']] = true;
        }

        foreach ((array) ($row['images'] ?? []) as $image) {
            $urls[$image['url']] = true;
        }

        $position = 0;

        foreach (array_keys($urls) as $url) {
            $alt = is_string($alts[$position] ?? null) && trim($alts[$position]) !== ''
                ? trim($alts[$position])
                : ($position === 0 ? $row['name'] : $row['name'].' – ảnh '.($position + 1));

            $product->images()->create([
                'path' => Snapshot::image($url),
                'alt' => $alt,
                'sort_order' => $position,
                'is_primary' => $position === 0,
            ]);
            $position++;
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function specs(Product $product, array $row): void
    {
        $product->specs()->delete();

        foreach (array_values((array) ($row['specs'] ?? [])) as $position => $spec) {
            if (trim((string) $spec['label']) === '' || trim((string) $spec['value']) === '') {
                continue;
            }

            $product->specs()->create([
                'label' => $spec['label'],
                'value' => $spec['value'],
                'sort_order' => $position,
            ]);
        }
    }

    /**
     * @param  array<int, mixed>  $faqs  [{question, answer}] from the overlay or the snapshot
     */
    private function faqs(Product $product, array $faqs): void
    {
        $product->faqs()->delete();

        foreach (array_values(array_filter($faqs, 'is_array')) as $position => $faq) {
            $question = trim((string) ($faq['question'] ?? ''));
            $answer = trim((string) ($faq['answer'] ?? ''));

            if ($question === '' || $answer === '') {
                continue;
            }

            $product->faqs()->create(['question' => $question, 'answer' => $answer, 'sort_order' => $position]);
        }
    }

    /**
     * Colour pickers of the live site become variants at the product price.
     *
     * @param  array<string, mixed>  $row
     */
    private function variants(Product $product, array $row, int $price): void
    {
        $product->variants()->delete();

        $option = collect((array) ($row['options'] ?? []))->first(static fn (array $o): bool => count($o['values'] ?? []) > 0);

        if ($option === null || $price <= 0) {
            return;
        }

        foreach (array_values($option['values']) as $position => $value) {
            $product->variants()->create([
                'name' => $value['label'],
                'price' => $price + (int) ($value['price_delta'] ?? 0),
                'list_price' => $product->list_price,
                'is_default' => $position === 0,
                'is_active' => true,
                'sort_order' => $position,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function attachFilters(Product $product, array $row, Category $root, Category $own): void
    {
        $wanted = [];

        if ($root->slug === 'ghe-massage') {
            foreach ((array) ($row['filter_options'] ?? []) as $filter) {
                $map = self::GROUP_MAP[$filter['code']] ?? null;

                if ($map === null) {
                    continue;
                }

                $label = $map[1] !== '' ? preg_replace('/^'.preg_quote($map[1], '/').'/u', '', $filter['label']) : $filter['label'];
                $label = str_contains(Vn::slug($label), 'ung-dung') ? 'Ứng dụng điện thoại' : $label;
                $wanted[] = [$map[0], $label];
            }
        } else {
            $wanted = $this->deriveFilters($row, $root, $own);
        }

        $ids = [];

        foreach ($wanted as [$group, $label]) {
            $option = $this->options[$root->slug.':'.$group][Vn::slug($label)] ?? null;

            if ($option !== null) {
                $ids[] = $option->id;
            }
        }

        $product->filterOptions()->sync(array_values(array_unique($ids)));
    }

    /**
     * Filter options for the other roots, read from the name, highlights and specs.
     *
     * @param  array<string, mixed>  $row
     * @return list<array{0: string, 1: string}>
     */
    private function deriveFilters(array $row, Category $root, Category $own): array
    {
        $specs = [];

        foreach ((array) ($row['specs'] ?? []) as $spec) {
            $specs[mb_strtolower($spec['label'])] = (string) $spec['value'];
        }

        $text = mb_strtolower($row['name'].' '.implode(' ', (array) ($row['highlights'] ?? [])));
        $full = mb_strtolower($text.' '.implode(' ', array_keys($specs)).' '.implode(' ', $specs).' '.strip_tags((string) ($row['description_html'] ?? '')));
        $out = [];

        switch ($root->slug) {
            case 'may-chay-bo':
                foreach ([['đơn năng', 'Đơn năng'], ['đa năng', 'Đa năng'], ['gấp gọn', 'Gấp gọn']] as [$needle, $label]) {
                    if (str_contains($text, $needle)) {
                        $out[] = ['loai', $label];
                        break;
                    }
                }

                if (preg_match('/(\d+(?:[.,]\d+)?)\s*hp/u', $text, $m)) {
                    $hp = (float) str_replace(',', '.', $m[1]);
                    $out[] = ['cong-suat', $hp < 2 ? 'Dưới 2 HP' : ($hp <= 3 ? '2-3 HP' : 'Trên 3 HP')];
                }

                if (preg_match('/(\d+)\s*kg/iu', $specs['tải trọng'] ?? '', $m)) {
                    $kg = (int) $m[1];
                    $out[] = ['tai-trong', $kg < 100 ? 'Dưới 100 kg' : ($kg <= 130 ? '100-130 kg' : 'Trên 130 kg')];
                }

                break;

            case 'xe-dap-tap':
                $resistance = mb_strtolower($specs['nút từ kháng lực'] ?? '');
                $out[] = ['khang-luc', str_contains($resistance, 'phanh') || str_contains($full, 'ma sát') ? 'Ma sát' : 'Từ tính'];

                if (str_contains($full, 'spin')) {
                    $out[] = ['loai', 'Spin bike'];
                }

                break;

            case 'may-massage':
                $region = match ($own->slug) {
                    'may-massage-mat' => 'Mắt',
                    'may-massage-co-vai-gay', 'goi-massage' => 'Cổ vai gáy',
                    'may-massage-chan' => 'Chân',
                    'dai-massage' => str_contains($text, 'lưng') ? 'Lưng' : null,
                    default => null,
                };

                if ($region !== null) {
                    $out[] = ['vung', $region];
                }

                foreach ([['hồng ngoại', 'Nhiệt hồng ngoại'], ['pin', 'Pin sạc'], ['rung', 'Rung'], ['xung', 'Xung điện']] as [$needle, $label]) {
                    if (str_contains($full, $needle)) {
                        $out[] = ['tinh-nang', $label];
                    }
                }

                break;

            case 'phong-xong-hoi':
                if (str_contains($text, 'xông khô')) {
                    $out[] = ['loai', 'Xông khô'];
                }

                if (str_contains($full, 'hồng ngoại')) {
                    $out[] = ['loai', 'Hồng ngoại'];
                }

                break;

            case 'thiet-bi-ho-tro':
                if ($own->slug === 'ghe-nang-ha-benh-nhan') {
                    $out[] = ['loai', 'Ghế nâng hạ'];
                    array_push($out, ['doi-tuong', 'Người cao tuổi'], ['doi-tuong', 'Người sau tai biến'], ['doi-tuong', 'Người khuyết tật vận động']);
                }

                if ($own->slug === 'xe-lan-da-nang') {
                    array_push($out, ['loai', 'Xe lăn'], ['loai', 'Giường chăm sóc']);
                    array_push($out, ['doi-tuong', 'Người cao tuổi'], ['doi-tuong', 'Người sau tai biến'], ['doi-tuong', 'Người khuyết tật vận động']);
                }

                break;
        }

        return $out;
    }
}
