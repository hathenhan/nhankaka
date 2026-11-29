<?php

namespace App\Http\Controllers\Content;

use App\Enums\Region;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Store;
use App\Services\Seo\MetaDefaults;
use App\Support\Media\ImageUrl;
use App\Support\Provinces;
use App\Support\Seo\Schema;
use App\Support\Seo\SeoData;
use Illuminate\Contracts\View\View;

/**
 * Store locator: /cua-hang (all active stores, filtered client-side) and /cua-hang/{slug}.
 */
class StoreController extends Controller
{
    public function index(): View
    {
        $stores = Store::query()->active()->ordered()->get();
        $showrooms = $stores->filter(fn (Store $s) => $s->type->value === 'showroom')->count();

        $provinces = $stores->pluck('province_code')->filter()->unique()
            ->mapWithKeys(fn (string $code) => [$code => (string) Provinces::name($code)])
            ->sort()->all();

        $regions = [];
        foreach (Region::cases() as $region) {
            $regions[$region->value] = ['label' => $region->label(), 'count' => $stores->where('region', $region)->count()];
        }

        $count = $stores->count();
        $seo = SeoData::make()
            ->title('Hệ thống cửa hàng và showroom Toshiko toàn quốc')
            ->description("Tìm showroom và đại lý Toshiko gần bạn: {$count} điểm bán trên toàn quốc, trải nghiệm ghế massage, máy chạy bộ trực tiếp, địa chỉ, giờ mở cửa và chỉ đường.")
            ->canonical('/cua-hang')
            ->schema(
                Schema::breadcrumb([['Trang chủ', '/'], ['Cửa hàng', '/cua-hang']]),
                Schema::collectionPage('Hệ thống cửa hàng Toshiko', '/cua-hang', "Danh sách {$count} showroom và đại lý Toshiko."),
            );

        return view('content.stores.index', [
            'seo' => $seo,
            'stores' => $stores,
            'count' => $count,
            'showrooms' => $showrooms,
            'regions' => $regions,
            'provinces' => $provinces,
            'breadcrumb' => [['Trang chủ', '/'], ['Cửa hàng', null]],
        ]);
    }

    public function show(string $slug): View
    {
        $store = Store::query()->active()->where('slug', $slug)->firstOrFail();

        $nearby = Store::query()->active()->ordered()->whereKeyNot($store->id)
            ->when($store->province_code, fn ($q) => $q->where('province_code', $store->province_code), fn ($q) => $q->where('region', $store->region?->value))
            ->limit(6)->get();

        $products = Product::query()->active()->forSale()->withCardData()
            ->orderByDesc('is_featured')->orderByDesc('sold_count')->orderBy('id')->limit(4)->get();

        $meta = MetaDefaults::forStore($store);
        $breadcrumb = [['Trang chủ', '/'], ['Cửa hàng', '/cua-hang'], [$store->name, $store->url]];

        $seo = SeoData::make()
            ->title($meta->title)
            ->description($meta->description)
            ->canonical($store->url)
            ->schema(Schema::localBusiness($store), Schema::breadcrumb($breadcrumb));

        if (filled($store->image_path)) {
            $seo->image(ImageUrl::for($store->image_path, 1200));
        }

        return view('content.stores.show', [
            'seo' => $seo,
            'store' => $store,
            'nearby' => $nearby,
            'products' => $products,
            'province' => Provinces::name($store->province_code),
            'directionsUrl' => self::directionsUrl($store),
            'embedUrl' => self::embedUrl($store),
            'breadcrumb' => $breadcrumb,
        ]);
    }

    /**
     * "Chỉ đường": the stored map link, else a Google Maps search built from the address.
     */
    public static function directionsUrl(Store $store): string
    {
        $url = trim((string) $store->map_url);

        if (preg_match('#^https?://#i', $url) === 1) {
            return $url;
        }

        return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($store->hasCoordinates()
            ? $store->latitude.','.$store->longitude
            : $store->name.', '.$store->address);
    }

    /**
     * Embeddable map (loaded only after a click).
     */
    public static function embedUrl(Store $store): string
    {
        $query = $store->hasCoordinates() ? $store->latitude.','.$store->longitude : $store->address;

        return 'https://www.google.com/maps?q='.rawurlencode($query).'&output=embed&hl=vi';
    }
}
