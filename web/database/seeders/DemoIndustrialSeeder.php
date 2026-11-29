<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\FilterGroup;
use App\Models\FilterOption;
use App\Models\Product;
use App\Support\Vn;
use Database\Seeders\Support\CategoryActivation;
use Database\Seeders\Support\DemoCopy;
use Illuminate\Database\Seeder;

/**
 * Clearly marked sample products (is_demo = true) so the new industries (ice machines, electric
 * forklifts, forklift batteries and chargers, small massage devices) and the health roots the
 * live-site import leaves thin are browsable. Skipped by DatabaseSeeder when SEED_DEMO=false.
 * Data: database/seeders/data/demo/products.php; illustrations: public/images/demo/*.svg.
 */
class DemoIndustrialSeeder extends Seeder
{
    public const NOTE = '(Sản phẩm mẫu – cập nhật thông số thực tế trước khi mở bán.)';

    /** @var array<string, Category> */
    private array $categories = [];

    /** @var array<string, FilterOption> "root:group:option-slug" => option */
    private array $options = [];

    /** @var array<string, int> */
    private array $featured = [];

    public function run(): void
    {
        if (! Category::query()->where('slug', 'may-lam-da')->exists()) {
            $this->call(CatalogStructureSeeder::class);
        }

        foreach (Category::query()->with('parent')->get() as $category) {
            $this->categories[$category->slug] = $category;
        }

        foreach (FilterGroup::query()->with(['options', 'category'])->get() as $group) {
            foreach ($group->options as $option) {
                $this->options[$group->category->slug.':'.$group->code.':'.$option->slug] = $option;
            }
        }

        $rows = require database_path('seeders/data/demo/products.php');
        $products = [];

        foreach ($rows as $row) {
            $products[$row['slug']] = [$this->import($row), $row];
        }

        $this->linkBatteries($products);

        $inactive = CategoryActivation::sync();
        $this->command?->info('Đã tạo '.count($products).' sản phẩm mẫu.');

        if ($inactive !== []) {
            $this->command?->warn('Danh mục con chưa có sản phẩm (đã tắt): '.implode(', ', $inactive));
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function import(array $row): Product
    {
        $category = $this->categories[$row['category']];
        $root = $category->parent ?? $category;
        $family = $row['family'];
        $p = $row['p'];
        $onRequest = (bool) ($row['request'] ?? false);
        $rentable = $row['rent'] !== [];

        $short = DemoCopy::shortDescription($family, $row['name'], $p);
        $featured = ($this->featured[$root->slug] ?? 0) < 4 && $root->nav_group->value === 'industrial';
        $this->featured[$root->slug] = ($this->featured[$root->slug] ?? 0) + 1;

        $product = Product::query()->updateOrCreate(['slug' => $row['slug']], [
            'category_id' => $category->id,
            'brand_id' => null,
            'name' => $row['name'],
            'sku' => $row['model'],
            'model' => $row['model'],
            'short_description' => $short.' '.self::NOTE,
            'description' => DemoCopy::description($family, $row['name'], $p),
            'highlights' => DemoCopy::highlights($family, $p),
            'promotions' => DemoCopy::promotions($family, $rentable),
            'price' => $onRequest ? 0 : $row['price'],
            'list_price' => ! $onRequest && ($row['list'] ?? 0) > $row['price'] ? $row['list'] : null,
            'price_on_request' => $onRequest,
            'allows_sale' => true,
            'allows_rental' => $rentable,
            'installment_available' => ! $onRequest && $row['price'] >= 3_000_000 && $root->nav_group->value === 'health',
            'stock_status' => $onRequest ? 'contact' : 'in_stock',
            'warranty_text' => DemoCopy::warranty($family),
            'sold_count' => 0,
            'is_active' => true,
            'is_featured' => $featured,
            'is_hot_sale' => false,
            'is_demo' => true,
            'rental_summary' => $rentable ? DemoCopy::rentalSummary($family) : null,
            'rental_terms' => $rentable ? DemoCopy::rentalTerms($family) : null,
            'meta_title' => mb_strimwidth($row['name'].' | Toshiko', 0, 60, ''),
            'meta_description' => mb_strimwidth($short, 0, 155, ''),
            'rental_meta_title' => $rentable ? mb_strimwidth('Thuê '.$row['name'], 0, 60, '') : null,
            'rental_meta_description' => $rentable ? mb_strimwidth('Thuê '.$row['name'].' theo '.(str_starts_with($family, 'forklift') ? 'ngày hoặc tháng' : 'tháng').': giao lắp tận nơi, bảo trì định kỳ, đặt cọc rõ ràng.', 0, 155, '') : null,
            'weight_kg' => DemoCopy::weight($family, $p),
            'published_at' => null,
            'source_url' => null,
        ]);

        $product->images()->delete();
        $product->images()->create([
            'path' => '/images/demo/'.$family.'.svg',
            'alt' => $row['name'],
            'sort_order' => 0,
            'is_primary' => true,
        ]);

        $product->specs()->delete();

        foreach (DemoCopy::specs($family, $row['model'], $p) as $position => [$label, $value]) {
            $product->specs()->create(['label' => $label, 'value' => (string) $value, 'sort_order' => $position]);
        }

        $product->faqs()->delete();

        foreach (DemoCopy::faqs($family, $row['name'], $p, $rentable) as $position => [$question, $answer]) {
            $product->faqs()->create(['question' => $question, 'answer' => $answer, 'sort_order' => $position]);
        }

        $product->rentalPlans()->delete();

        foreach ($row['rent'] as $position => [$name, $unit, $price, $min, $max, $deposit, $includes]) {
            $product->rentalPlans()->create([
                'name' => $name,
                'unit' => $unit,
                'price_per_unit' => $price,
                'min_duration' => $min,
                'max_duration' => $max,
                'deposit_amount' => $deposit,
                'delivery_fee' => null,
                'includes' => $includes,
                'is_active' => true,
                'sort_order' => $position,
            ]);
        }

        $ids = [];

        foreach (DemoCopy::filters($family, $p, $row['category']) as [$group, $label]) {
            $option = $this->options[$root->slug.':'.$group.':'.Vn::slug($label)] ?? null;

            if ($option !== null) {
                $ids[] = $option->id;
            }
        }

        $product->filterOptions()->sync(array_values(array_unique($ids)));

        return $product;
    }

    /**
     * Batteries and chargers list the forklifts of the same voltage as compatible.
     *
     * @param  array<string, array{0: Product, 1: array<string, mixed>}>  $products
     */
    private function linkBatteries(array $products): void
    {
        $forklifts = array_filter($products, static fn (array $item): bool => str_starts_with($item[1]['family'], 'forklift'));

        foreach ($products as [$product, $row]) {
            if (! in_array($row['family'], ['battery-lithium', 'battery-lead', 'charger'], true)) {
                continue;
            }

            $ids = [];

            foreach ($forklifts as [$forklift, $forkliftRow]) {
                if ($forkliftRow['p']['volt'] === $row['p']['v']) {
                    $ids[] = $forklift->id;
                }
            }

            $product->compatibleProducts()->sync($ids);
        }
    }
}
