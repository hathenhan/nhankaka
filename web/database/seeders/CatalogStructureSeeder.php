<?php

namespace Database\Seeders;

use App\Enums\NavGroup;
use App\Models\Brand;
use App\Models\Category;
use App\Models\FilterGroup;
use App\Models\FilterOption;
use App\Support\Vn;
use Database\Seeders\Support\Snapshot;
use Illuminate\Database\Seeder;

/**
 * Brands, the two-level category tree with its SEO / rental copy, and the filter groups of
 * every root category. Copy lives in database/seeders/data/catalog.
 */
class CatalogStructureSeeder extends Seeder
{
    public function run(): void
    {
        $this->brands();

        $dir = database_path('seeders/data/catalog');
        $structure = require $dir.'/structure.php';
        $roots = [
            ...array_map(fn (array $r): array => $r + ['nav_group' => NavGroup::Health], require $dir.'/roots-health.php'),
            ...array_map(fn (array $r): array => $r + ['nav_group' => NavGroup::Industrial, 'free_shipping' => false], require $dir.'/roots-industrial.php'),
        ];

        foreach ($roots as $index => $data) {
            $root = Category::query()->updateOrCreate(
                ['slug' => $data['slug']],
                [
                    'parent_id' => null,
                    'name' => $data['name'],
                    'nav_group' => $data['nav_group'],
                    'short_description' => $data['short_description'],
                    'content' => $data['content'],
                    'icon' => $data['icon'],
                    'faqs' => $data['faqs'],
                    'meta_title' => $data['meta_title'],
                    'meta_description' => $data['meta_description'],
                    'rental_slug' => $data['rental_slug'] ?? null,
                    'rental_name' => $data['rental_name'] ?? null,
                    'rental_short_description' => $data['rental_short_description'] ?? null,
                    'rental_content' => $data['rental_content'] ?? null,
                    'rental_faqs' => $data['rental_faqs'] ?? null,
                    'rental_meta_title' => $data['rental_meta_title'] ?? null,
                    'rental_meta_description' => $data['rental_meta_description'] ?? null,
                    'free_shipping' => $data['free_shipping'] ?? true,
                    'show_in_menu' => true,
                    'is_featured' => $data['is_featured'],
                    'is_active' => true,
                    'sort_order' => ($index + 1) * 10,
                ] + (isset($data['image']) ? ['image_path' => Snapshot::image($data['image'])] : [])
            );

            foreach ($structure['children'][$data['slug']] ?? [] as $childIndex => $child) {
                Category::query()->updateOrCreate(
                    ['slug' => $child['slug']],
                    [
                        'parent_id' => $root->id,
                        'name' => $child['name'],
                        'nav_group' => $data['nav_group'],
                        'short_description' => $child['short_description'],
                        'meta_title' => $child['meta_title'],
                        'meta_description' => $child['meta_description'],
                        'free_shipping' => $data['free_shipping'] ?? true,
                        'show_in_menu' => true,
                        'is_featured' => false,
                        'is_active' => true,
                        'sort_order' => ($childIndex + 1) * 10,
                    ]
                );
            }

            $this->filters($root, $structure['filters'][$data['slug']] ?? []);
        }
    }

    private function brands(): void
    {
        Brand::query()->updateOrCreate(['slug' => 'toshiko'], [
            'name' => 'Toshiko',
            'description' => 'Thương hiệu thiết bị chăm sóc sức khỏe và phục hồi chức năng của Việt Nam: ghế massage, máy chạy bộ, xe đạp tập, thiết bị hỗ trợ.',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Brand::query()->updateOrCreate(['slug' => 'kagawa'], [
            'name' => 'Kagawa',
            'description' => 'Thương hiệu ghế massage phổ thông phân phối cùng hệ thống Toshiko.',
            'is_active' => true,
            'sort_order' => 2,
        ]);
    }

    /**
     * @param  array<string, array{0: string, 1: list<string>}>  $groups  code => [name, option names]
     */
    private function filters(Category $root, array $groups): void
    {
        $order = 0;

        foreach ($groups as $code => [$name, $options]) {
            $group = FilterGroup::query()->updateOrCreate(
                ['category_id' => $root->id, 'code' => $code],
                ['name' => $name, 'sort_order' => ++$order * 10, 'is_active' => true]
            );

            foreach ($options as $position => $option) {
                FilterOption::query()->updateOrCreate(
                    ['filter_group_id' => $group->id, 'slug' => Vn::slug($option)],
                    ['name' => $option, 'sort_order' => ($position + 1) * 10]
                );
            }
        }
    }
}
