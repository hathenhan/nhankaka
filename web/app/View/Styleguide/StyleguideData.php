<?php

namespace App\View\Styleguide;

use App\Enums\FooterGroup;
use App\Models\Category;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\RentalPlan;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Data of the design-system styleguide (/__styleguide, local and testing only).
 *
 * On a database without categories it persists a small factory-made catalogue
 * (categories of every menu group, footer pages, products in every card state),
 * so the header, mega menu, footer and cards can be reviewed with real rows. A
 * database that already has categories is left untouched: the page then shows the
 * newest products that exist.
 */
final class StyleguideData
{
    public const SLUG_PREFIX = 'sg-';

    /**
     * @return array{products: Collection<int, Product>, rentals: Collection<int, Product>, paginator: LengthAwarePaginator, seeded: bool}
     */
    public function get(): array
    {
        $seeded = $this->seedWhenEmpty();

        $products = Product::query()
            ->where('slug', 'like', self::SLUG_PREFIX.'%')
            ->withCardData()
            ->orderBy('id')
            ->get();

        if ($products->isEmpty()) {
            $products = Product::query()->active()->withCardData()->latest('id')->limit(8)->get();
        }

        return [
            'products' => $products,
            'rentals' => $products->filter(static fn (Product $product): bool => $product->is_rentable)->values(),
            'paginator' => new LengthAwarePaginator(
                items: range(1, 12),
                total: 240,
                perPage: 12,
                currentPage: 5,
                options: ['path' => '/__styleguide', 'pageName' => 'page'],
            ),
            'seeded' => $seeded,
        ];
    }

    private function seedWhenEmpty(): bool
    {
        if (Category::query()->exists()) {
            return false;
        }

        DB::transaction(function (): void {
            $this->seedPages();
            $this->seedCatalogue();
        });

        return true;
    }

    private function seedPages(): void
    {
        $pages = [
            [FooterGroup::Policy, ['Chính sách vận chuyển', 'Chính sách bảo hành', 'Chính sách đổi trả', 'Chính sách bảo mật']],
            [FooterGroup::Guide, ['Hướng dẫn đặt hàng', 'Hướng dẫn thanh toán', 'Hướng dẫn trả góp', 'Hướng dẫn thuê thiết bị']],
            [FooterGroup::About, ['Giới thiệu Toshiko', 'Tuyển dụng']],
        ];

        foreach ($pages as [$group, $titles]) {
            foreach ($titles as $order => $title) {
                Page::factory()->inGroup($group)->create(['title' => $title, 'slug' => null, 'sort_order' => $order]);
            }
        }
    }

    private function seedCatalogue(): void
    {
        $image = static fn (string $name): string => "/images/styleguide/{$name}.svg";

        $health = [
            ['Ghế massage', 'ghe-massage', 'heroicon-o-sparkles', ['Ghế massage cao cấp', 'Ghế massage phổ thông', 'Ghế massage Nhật Bản']],
            ['Máy chạy bộ', 'may-chay-bo', 'heroicon-o-bolt', ['Máy chạy bộ gia đình', 'Máy chạy bộ phòng gym']],
            ['Xe đạp tập', 'xe-dap-tap', 'heroicon-o-arrow-path', ['Xe đạp tập phục hồi chức năng']],
            ['Máy massage', 'may-massage', 'heroicon-o-hand-raised', ['Máy massage mắt', 'Máy massage cổ vai gáy', 'Súng massage']],
            ['Phòng xông hơi', 'phong-xong-hoi', 'heroicon-o-fire', []],
            ['Thiết bị hỗ trợ chức năng', 'thiet-bi-ho-tro', 'heroicon-o-lifebuoy', ['Ghế nâng hạ đa năng', 'Xe lăn – giường']],
        ];
        $industrial = [
            ['Máy làm đá', 'may-lam-da', 'heroicon-o-cube-transparent', 'thue-may-lam-da', ['Máy làm đá viên', 'Máy làm đá vảy']],
            ['Xe nâng điện', 'xe-nang-dien', 'heroicon-o-truck', 'thue-xe-nang-dien', ['Xe nâng điện ngồi lái', 'Xe nâng điện đứng lái', 'Xe nâng tay điện']],
            ['Pin xe nâng', 'pin-xe-nang', 'heroicon-o-battery-100', 'thue-pin-xe-nang', ['Pin lithium xe nâng', 'Ắc quy xe nâng', 'Bộ sạc pin']],
        ];

        $roots = [];

        foreach ($health as $order => [$name, $slug, $icon, $children]) {
            $roots[$slug] = Category::factory()->create(['name' => $name, 'slug' => $slug, 'icon' => $icon, 'sort_order' => $order]);

            foreach ($children as $childOrder => $child) {
                Category::factory()->childOf($roots[$slug])->create(['name' => $child, 'slug' => null, 'sort_order' => $childOrder]);
            }
        }

        foreach ($industrial as $order => [$name, $slug, $icon, $rentalSlug, $children]) {
            $roots[$slug] = Category::factory()->industrial()->withRental()->create([
                'name' => $name,
                'slug' => $slug,
                'icon' => $icon,
                'rental_slug' => $rentalSlug,
                'rental_name' => 'Thuê '.mb_strtolower(mb_substr($name, 0, 1)).mb_substr($name, 1),
                'sort_order' => 10 + $order,
            ]);

            foreach ($children as $childOrder => $child) {
                Category::factory()->childOf($roots[$slug])->create(['name' => $child, 'slug' => null, 'sort_order' => $childOrder]);
            }
        }

        $make = function (string $key, Category $category, array $attributes, ?string $picture, array $states = []): Product {
            $factory = Product::factory()->demo();

            foreach ($states as $state) {
                $factory = $factory->{$state}();
            }

            $product = $factory->create(['category_id' => $category->getKey(), 'slug' => self::SLUG_PREFIX.$key] + $attributes);

            if ($picture !== null) {
                ProductImage::factory()->primary()->for($product)->create(['path' => $picture, 'alt' => $product->name]);
            }

            return $product;
        };

        // Discount + instalment + rating.
        $make('ghe-massage-t90', $roots['ghe-massage'], [
            'name' => 'Ghế massage trị liệu 4D Toshiko T90',
            'price' => 27_990_000,
            'list_price' => 39_990_000,
            'highlights' => ['Con lăn 4D', 'Nhiệt hồng ngoại', 'Scan Body AI'],
            'rating_avg' => 4.8,
            'rating_count' => 61,
            'sold_count' => 1240,
        ], $image('chair'), ['withInstallment']);

        // Hot sale + running flash sale.
        $flash = $make('may-chay-bo-x7', $roots['may-chay-bo'], [
            'name' => 'Máy chạy bộ Toshiko X7 Pro',
            'price' => 12_490_000,
            'list_price' => 15_990_000,
            'highlights' => ['Động cơ 3.5HP', 'Gấp gọn', 'Kết nối app'],
            'rating_avg' => 4.5,
            'rating_count' => 18,
        ], $image('treadmill'), ['hotSale']);

        FlashSaleItem::factory()
            ->for(FlashSale::factory()->create(['name' => 'Flash sale cuối tuần']))
            ->for($flash)
            ->create(['sale_price' => 9_990_000, 'quantity_limit' => 10, 'sold_count' => 5]);

        // No discount, no reviews: sold count only. Long name to check the two-line clamp.
        $make('xe-dap-tap-s300', $roots['xe-dap-tap'], [
            'name' => 'Xe đạp tập thể dục tại nhà Toshiko S300 bánh đà 8kg, màn hình LCD theo dõi nhịp tim',
            'price' => 4_590_000,
            'highlights' => ['Bánh đà 8kg', '8 mức kháng lực'],
            'sold_count' => 356,
        ], $image('bike'));

        // Sale + rental: forklift with a monthly plan.
        $forklift = $make('xe-nang-dien-fb20', $roots['xe-nang-dien'], [
            'name' => 'Xe nâng điện ngồi lái Toshiko FB20 2 tấn',
            'price' => 385_000_000,
            'highlights' => ['Tải trọng 2 tấn', 'Nâng cao 3 m', 'Pin lithium 80V'],
            'allows_rental' => true,
        ], $image('forklift'));

        RentalPlan::factory()->monthly()->for($forklift)->create(['price_per_unit' => 14_500_000, 'min_duration' => 3, 'deposit_amount' => 30_000_000]);
        RentalPlan::factory()->daily()->for($forklift)->create(['price_per_unit' => 900_000]);

        // Rental with a daily plan.
        $ice = $make('may-lam-da-im200', $roots['may-lam-da'], [
            'name' => 'Máy làm đá viên Toshiko IM200 200kg/ngày',
            'price' => 46_900_000,
            'list_price' => 52_000_000,
            'highlights' => ['200 kg/ngày', 'Đá viên tinh khiết', 'Inox 304'],
            'allows_rental' => true,
            'rating_avg' => 5.0,
            'rating_count' => 4,
        ], $image('ice-machine'));

        RentalPlan::factory()->monthly()->for($ice)->create(['price_per_unit' => 2_900_000, 'min_duration' => 1, 'deposit_amount' => 5_000_000]);

        // Price on request.
        $make('pin-lithium-80v', $roots['pin-xe-nang'], [
            'name' => 'Pin lithium xe nâng Toshiko 80V 400Ah',
            'highlights' => ['80V – 400Ah', 'Sạc nhanh 2 giờ', 'Bảo hành 5 năm'],
        ], $image('battery'), ['onRequest']);

        // No image: placeholder.
        $make('may-massage-mat-e5', $roots['may-massage'], [
            'name' => 'Máy massage mắt Toshiko E5',
            'price' => 1_290_000,
            'list_price' => 1_590_000,
            'highlights' => ['Nhiệt ấm 42°C', 'Bluetooth'],
        ], null);

        // Small discount, instalment, hot sale: three badges at once.
        $make('ghe-massage-t21', $roots['ghe-massage'], [
            'name' => 'Ghế massage Toshiko T21 New',
            'price' => 16_900_000,
            'list_price' => 27_800_000,
            'highlights' => ['Con lăn 3D', 'Túi khí toàn thân', 'Không trọng lực'],
            'rating_avg' => 4.2,
            'rating_count' => 133,
        ], $image('chair'), ['withInstallment', 'hotSale']);
    }
}
