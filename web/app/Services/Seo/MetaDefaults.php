<?php

namespace App\Services\Seo;

use App\Models\Category;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Store;
use App\Services\Catalog\PriceQuote;
use App\Support\Money;
use App\Support\Seo\SeoData;
use App\Support\Seo\TitleText;
use App\Support\Settings;

/**
 * Fallback titles and descriptions for pages whose editors left the meta fields
 * empty. The text is natural Vietnamese that follows search intent ("giá",
 * "chính hãng", "thuê") and fits the snippet:
 *
 * - title: the first candidate that fits with the " | {site}" suffix `SeoData` appends
 *   ({@see self::TITLE_LIMIT} characters in all); else the first that fits alone (the suffix is
 *   dropped); else the full name, untouched: `SeoData` shortens only the `<title>`
 *   ({@see TitleText::fit()}) and og:title keeps the whole name. A paginated title keeps its
 *   " – Trang N" tail, so it is shortened here.
 * - description: within {@see self::DESCRIPTION_LIMIT} characters.
 *
 * Text that does not fit is cut at a word boundary; a cut never leaves a number
 * without its unit or a dangling connector ("và", "của", "–"…) at the end.
 * Rental titles lower-case a generic first word only ("Cho thuê xe nâng điện…", but
 * "Cho thuê Toshiko T90"). Everything returned is plain text (the views escape it).
 */
final class MetaDefaults
{
    public const TITLE_LIMIT = 60;

    public const DESCRIPTION_LIMIT = 155;

    // -----------------------------------------------------------------
    // Pages
    // -----------------------------------------------------------------

    public static function home(): MetaText
    {
        $site = self::siteName();

        return new MetaText(
            self::title(['Ghế massage, máy chạy bộ, xe nâng điện chính hãng', 'Ghế massage, máy chạy bộ, xe nâng điện', $site]),
            self::sentences([
                "{$site} – ghế massage, máy chạy bộ, xe đạp tập, phòng xông hơi, máy làm đá, xe nâng điện và pin xe nâng chính hãng.",
                'Bán và cho thuê, trả góp 0%, giao lắp toàn quốc.',
            ]),
        );
    }

    public static function forProduct(Product $product, PriceQuote $quote): MetaText
    {
        $product->loadMissing('category');
        $name = self::plain($product->name);
        $genuine = str_contains(mb_strtolower((string) $name), 'chính hãng') ? '' : ' chính hãng';

        if ($quote->onRequest || $quote->price <= 0) {
            $titles = ["{$name} – liên hệ báo giá tốt", "{$name}{$genuine}", $name];
            $lead = "{$name}{$genuine} – liên hệ ngay để nhận báo giá và tư vấn miễn phí.";
        } else {
            $price = Money::short($quote->price);
            $titles = ["{$name} – giá {$price}{$genuine}", "{$name} – giá {$price}", "{$name}{$genuine}", $name];
            $lead = "Mua {$name}{$genuine}, giá ".Money::format($quote->price)
                .($quote->hasDiscount() && $quote->discountPercent ? ", giảm {$quote->discountPercent}%" : '').'.';
        }

        return new MetaText(
            self::title($titles),
            self::sentences([
                $lead,
                self::plain($product->short_description),
                self::plain($product->warranty_text),
                $product->installment_available ? 'Hỗ trợ trả góp 0%.' : null,
                $product->category?->free_shipping ? 'Miễn phí giao hàng và lắp đặt.' : null,
            ]),
        );
    }

    /**
     * Rental page: "Cho thuê {name} – giá từ {x}/{tháng|ngày}".
     */
    public static function forRentalProduct(Product $product): MetaText
    {
        $product->loadMissing(['minRentalPlan', 'category']);
        // "Xe nâng tay điện 2 tấn" → "xe nâng tay điện 2 tấn"; a brand or model keeps its capital.
        $generic = array_filter([strtok((string) $product->category?->name, ' ') ?: null]);
        $name = TitleText::lowerGeneric((string) self::plain($product->name), array_values($generic));
        $plan = $product->minRentalPlan;

        if ($plan === null) {
            return new MetaText(
                self::title(["Cho thuê {$name} – liên hệ báo giá", "Cho thuê {$name}", $name]),
                self::sentences([
                    "Cho thuê {$name}: giao lắp tận nơi, bảo trì trong suốt thời gian thuê.",
                    self::plain($product->rental_summary),
                    'Liên hệ để nhận báo giá thuê.',
                ]),
            );
        }

        $from = Money::short($plan->price_per_unit).'/'.$plan->unit->unitLabel();

        return new MetaText(
            self::title(["Cho thuê {$name} – giá từ {$from}", "Thuê {$name} – từ {$from}", "Cho thuê {$name}", $name]),
            self::sentences([
                "Cho thuê {$name} giá từ {$from}, thuê theo {$plan->unit->unitLabel()}, giao lắp tận nơi.",
                self::plain($product->rental_summary),
                $plan->includes ? self::plain($plan->includes) : null,
                'Liên hệ để nhận báo giá thuê dài hạn.',
            ]),
        );
    }

    public static function forCategory(Category $category, int $page = 1): MetaText
    {
        $name = self::plain($category->name);
        $page = max(1, $page);

        return new MetaText(
            self::title(
                ["{$name} chính hãng – giá tốt, trả góp 0%", "{$name} chính hãng – giá tốt", "{$name} chính hãng", $name],
                self::pageSuffix($page),
            ),
            self::sentences([
                $page > 1 ? "Trang {$page}:" : null,
                "{$name} chính hãng tại ".self::siteName().', giá tốt, bảo hành chính hãng.',
                self::plain($category->short_description),
                $category->free_shipping ? 'Miễn phí giao hàng và lắp đặt toàn quốc.' : 'Giao hàng toàn quốc.',
            ]),
        );
    }

    public static function forRentalCategory(Category $category, int $page = 1): MetaText
    {
        $name = self::plain(TitleText::rental((string) ($category->rental_name ?: $category->name)));
        $page = max(1, $page);

        return new MetaText(
            self::title(
                ["{$name} – giá rẻ, giao lắp tận nơi", "{$name} giá rẻ theo tháng", "{$name} giá rẻ", $name],
                self::pageSuffix($page),
            ),
            self::sentences([
                $page > 1 ? "Trang {$page}:" : null,
                "{$name}: thuê theo ngày, tuần hoặc tháng, giao lắp tận nơi, bảo trì miễn phí.",
                self::plain($category->rental_short_description),
                'Liên hệ để nhận báo giá thuê.',
            ]),
        );
    }

    public static function forPost(Post $post): MetaText
    {
        $title = self::plain($post->title);

        return new MetaText(
            self::title([$title]),
            self::sentences([
                self::plain($post->excerpt) ?? self::plain($post->content),
                self::siteName().' – tin tức, hướng dẫn và kinh nghiệm chọn mua thiết bị.',
            ]),
        );
    }

    public static function forStore(Store $store): MetaText
    {
        $name = self::plain($store->name);
        $hours = self::plain($store->opening_hours ?? Settings::get('site.opening_hours'));
        $phone = self::plain($store->phone ?? Settings::get('site.hotline_sales'));

        return new MetaText(
            self::title(["{$name} – địa chỉ, giờ mở cửa", "{$name} – địa chỉ", $name]),
            self::sentences([
                "{$name}: ".self::plain($store->address).'.',
                $hours ? "Giờ mở cửa {$hours}." : null,
                $phone ? "Hotline {$phone}." : null,
                self::plain($store->description),
            ]),
        );
    }

    public static function forPage(Page $page): MetaText
    {
        return new MetaText(
            self::title([self::plain($page->title) ?? self::siteName()]),
            self::sentences([
                self::plain($page->content),
                self::siteName().' – '.self::plain($page->title).'.',
            ]),
        );
    }

    public static function forSearch(string $q): MetaText
    {
        $term = self::truncate((string) self::plain($q), 40);

        if ($term === '') {
            return new MetaText('Tìm kiếm sản phẩm', 'Tìm kiếm ghế massage, máy chạy bộ, xe nâng điện và thiết bị chính hãng tại '.self::siteName().'.');
        }

        return new MetaText(
            self::title(["Kết quả tìm kiếm “{$term}”", 'Kết quả tìm kiếm']),
            self::sentences(["Kết quả tìm kiếm “{$term}” tại ".self::siteName().': sản phẩm chính hãng, giá tốt, giao hàng toàn quốc.']),
        );
    }

    // -----------------------------------------------------------------
    // Building blocks
    // -----------------------------------------------------------------

    /**
     * Characters available for a title before " | {site}" is appended.
     */
    public static function titleBudget(): int
    {
        $suffix = self::titleSuffix();

        return self::TITLE_LIMIT - ($suffix === '' ? 0 : mb_strlen(' | '.$suffix));
    }

    /**
     * The first candidate that fits with the site suffix (most descriptive first); else the first
     * that fits without it; else the last one in full (SeoData shortens the `<title>` only). With a
     * tail (" – Trang 2") the result always fits, so the tail is never cut away.
     *
     * @param  list<string|null>  $candidates
     */
    private static function title(array $candidates, string $tail = ''): string
    {
        $candidates = array_values(array_filter($candidates, static fn (?string $text): bool => $text !== null && $text !== ''));

        if ($candidates === []) {
            return self::siteName().$tail;
        }

        foreach ([self::titleBudget(), self::TITLE_LIMIT] as $budget) {
            foreach ($candidates as $candidate) {
                if (mb_strlen($candidate.$tail) <= $budget) {
                    return $candidate.$tail;
                }
            }
        }

        $last = (string) end($candidates);

        if ($tail === '') {
            return $last;
        }

        $fallback = self::truncate($last, self::TITLE_LIMIT - mb_strlen($tail));

        return ($fallback === '' ? self::siteName() : $fallback).$tail;
    }

    /**
     * Join sentences while they fit. The first one is always kept (cut when it
     * alone is too long); a later one that does not fit is cut only when at
     * least 40 characters of it survive.
     *
     * @param  list<string|null>  $sentences
     */
    private static function sentences(array $sentences): string
    {
        $text = '';

        foreach ($sentences as $sentence) {
            $sentence = self::plain($sentence);

            if ($sentence === null) {
                continue;
            }

            $sentence = self::endSentence($sentence);
            $joined = $text === '' ? $sentence : $text.' '.$sentence;

            if (mb_strlen($joined) <= self::DESCRIPTION_LIMIT) {
                $text = $joined;

                continue;
            }

            $room = self::DESCRIPTION_LIMIT - ($text === '' ? 0 : mb_strlen($text) + 1);

            if ($text === '' || $room >= 40) {
                $cut = self::truncate($sentence, $room - 1);

                if ($cut !== '') {
                    $text = ($text === '' ? '' : $text.' ').$cut.'…';
                }
            }

            break;
        }

        return $text;
    }

    /**
     * Cut at a word boundary within $limit characters; drop a number whose unit was cut off and
     * trailing connectors ({@see TitleText::truncate()}).
     */
    public static function truncate(string $text, int $limit): string
    {
        return TitleText::truncate($text, $limit);
    }

    private static function endSentence(string $sentence): string
    {
        return preg_match('/[.!?…:]$/u', $sentence) === 1 ? $sentence : $sentence.'.';
    }

    private static function pageSuffix(int $page): string
    {
        return $page > 1 ? " – Trang {$page}" : '';
    }

    private static function plain(?string $text): ?string
    {
        return SeoData::excerpt($text, 400);
    }

    private static function siteName(): string
    {
        return (string) Settings::get('site.name', config('app.name'));
    }

    private static function titleSuffix(): string
    {
        return trim((string) (Settings::get('seo.title_suffix') ?? self::siteName()));
    }
}
