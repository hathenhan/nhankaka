<?php

namespace App\Services\Import\Toshiko;

use App\Services\Import\Toshiko\Support\Dom;
use App\Services\Import\Toshiko\Support\Text;
use App\Services\Import\Toshiko\Support\Url;

/**
 * Parses a store / dealer page (/cua-hang/{slug}).
 * The region is not on this page: it comes from the /cua-hang listing (see StoreListParser).
 */
final class StorePageParser
{
    /**
     * @return array<string, mixed>
     */
    public function parse(string $html, string $url): array
    {
        $dom = Dom::load($html);
        $meta = PageMeta::extract($dom);
        $jsonLd = PageMeta::nodeOfType(PageMeta::jsonLd($html), 'Store', 'LocalBusiness', 'HomeGoodsStore') ?? [];
        $sourceUrl = Url::BASE.Url::path($url);
        $name = $dom->text('h1.shero__title') ?? $dom->text('main h1') ?? Text::nullable($this->string($jsonLd['name'] ?? null));
        $rows = $this->infoRows($dom);
        $embed = $dom->attr('.store-map iframe', 'src');
        [$latitude, $longitude] = $this->coordinates($jsonLd, $embed);
        $images = $this->images($dom, $jsonLd, $meta['og_image'], $sourceUrl);

        $phone = null;

        foreach ($dom->all('.store-info__list li') as $row) {
            if (preg_match('/điện thoại/iu', (string) $dom->text('small', $row))) {
                $phone = self::phone($dom->attr('a', 'href', $row) ?? $dom->text('a', $row));

                break;
            }
        }

        return [
            'name' => $name,
            'slug' => Url::slug($sourceUrl),
            // Company-owned showrooms are named "Toshiko …"; everything else is an authorised dealer.
            'type' => $name !== null && preg_match('/^toshiko\b/iu', $name) ? 'showroom' : 'dealer',
            'type_label' => Text::nullable(Dom::ownText($dom->first('.shero__type') ?? $dom->document)),
            'region' => null,
            'province' => Text::nullable(ltrim((string) $dom->text('.shero__type span'), '· '))
                ?? Text::nullable($this->string($jsonLd['address']['addressRegion'] ?? null)),
            'district' => Text::nullable($this->string($jsonLd['address']['addressLocality'] ?? null)),
            'address' => $dom->text('.shero__addr')
                ?? $this->rowValue($rows, '/địa chỉ/iu')
                ?? Text::nullable($this->string($jsonLd['address']['streetAddress'] ?? null)),
            'phone' => $phone
                ?? self::phone($this->string($jsonLd['telephone'] ?? null)),
            'opening_hours' => $this->openingHours($dom, $rows, $jsonLd),
            'map_url' => Url::link($dom->attr('a.shero__gmb', 'href'))
                ?? Url::link($this->string(((array) ($jsonLd['sameAs'] ?? []))[0] ?? null))
                ?? Url::link($this->string($jsonLd['hasMap'] ?? null)),
            'directions_url' => Url::link($this->string($jsonLd['hasMap'] ?? null)),
            'map_embed_url' => $embed === null ? null : Url::absolute($embed),
            'latitude' => $latitude,
            'longitude' => $longitude,
            'image' => $images[0] ?? null,
            'images' => $images,
            'description' => $dom->text('.sinfo__lead'),
            'amenities' => $this->amenities($dom),
            'meta_title' => $meta['meta_title'],
            'meta_description' => $meta['meta_description'],
            'source_url' => $sourceUrl,
        ];
    }

    /** "tel:0981580000", "+84 981 580 000" or "0981.580.000" → "0981580000" */
    public static function phone(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = preg_replace('/^tel:/i', '', trim($value)) ?? '';
        $digits = preg_replace('/\D+/', '', $value) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '84') && strlen($digits) >= 11) {
            $digits = '0'.substr($digits, 2);
        }

        return $digits;
    }

    /**
     * The "Thông tin showroom" panel as label/value rows.
     *
     * @return list<array{label: string, value: string}>
     */
    private function infoRows(Dom $dom): array
    {
        $rows = [];

        foreach ($dom->all('.store-info__list li') as $row) {
            $label = $dom->text('small', $row);
            $holder = $dom->first('span', $row);

            if ($label === null || $holder === null) {
                continue;
            }

            $value = Text::clean(mb_substr(Text::clean($holder->textContent), mb_strlen($label)));

            if ($value !== '') {
                $rows[] = ['label' => $label, 'value' => $value];
            }
        }

        return $rows;
    }

    /**
     * @param  list<array{label: string, value: string}>  $rows
     * @param  array<string, mixed>  $jsonLd
     */
    private function openingHours(Dom $dom, array $rows, array $jsonLd): ?string
    {
        $explicit = $this->rowValue($rows, '/giờ (mở cửa|làm việc|hoạt động)/iu');

        if ($explicit !== null) {
            return $explicit;
        }

        $specification = $jsonLd['openingHoursSpecification'] ?? null;
        $specification = is_array($specification) && array_is_list($specification) ? ($specification[0] ?? null) : $specification;

        if (is_array($specification) && isset($specification['opens'], $specification['closes'])) {
            return $this->string($specification['opens']).' – '.$this->string($specification['closes']);
        }

        if (is_string($jsonLd['openingHours'] ?? null) && trim($jsonLd['openingHours']) !== '') {
            return Text::clean($jsonLd['openingHours']);
        }

        // Fallback: the hours printed next to the support hotline, e.g. "(08:00 – 22:00)".
        foreach ($dom->all('.store-info__list li em') as $hint) {
            if (preg_match('/\d{1,2}[:h]\d{2}\s*[–-]\s*\d{1,2}[:h]\d{2}/u', $hint->textContent, $match)) {
                return Text::clean($match[0]);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $jsonLd
     * @return array{0: ?float, 1: ?float} [latitude, longitude]
     */
    private function coordinates(array $jsonLd, ?string $embedUrl): array
    {
        $latitude = $jsonLd['geo']['latitude'] ?? null;
        $longitude = $jsonLd['geo']['longitude'] ?? null;

        if (! is_numeric($latitude) || ! is_numeric($longitude)) {
            $latitude = $longitude = null;

            // Google Maps embed: …!2d<longitude>!3d<latitude>…
            if ($embedUrl !== null && preg_match('/!2d(-?\d+(?:\.\d+)?)!3d(-?\d+(?:\.\d+)?)/', $embedUrl, $match)) {
                $longitude = $match[1];
                $latitude = $match[2];
            }
        }

        if ($latitude === null || $longitude === null) {
            return [null, null];
        }

        $latitude = round((float) $latitude, 7);
        $longitude = round((float) $longitude, 7);

        // Sanity check: Vietnam lies roughly within 8–24°N, 102–110°E.
        if ($latitude < 8 || $latitude > 24 || $longitude < 102 || $longitude > 110) {
            return [null, null];
        }

        return [$latitude, $longitude];
    }

    /**
     * @param  array<string, mixed>  $jsonLd
     * @return list<string>
     */
    private function images(Dom $dom, array $jsonLd, ?string $ogImage, string $baseUrl): array
    {
        $images = [];

        foreach ($dom->all('.sgallery__slide') as $slide) {
            $images[] = Url::asset($dom->attr('a', 'href', $slide) ?? $dom->attr('img', 'src', $slide), $baseUrl);
        }

        if (array_filter($images) === []) {
            foreach ((array) ($jsonLd['image'] ?? []) as $image) {
                $images[] = Url::asset($this->string($image), $baseUrl);
            }
        }

        if (array_filter($images) === []) {
            $images[] = $ogImage;
        }

        return array_values(array_unique(array_filter($images)));
    }

    /**
     * @return list<string>
     */
    private function amenities(Dom $dom): array
    {
        $amenities = [];

        foreach ($dom->all('.shero__chips li') as $chip) {
            $text = Text::clean($chip->textContent);

            if ($text !== '' && ! in_array($text, $amenities, true)) {
                $amenities[] = $text;
            }
        }

        return $amenities;
    }

    /**
     * @param  list<array{label: string, value: string}>  $rows
     */
    private function rowValue(array $rows, string $pattern): ?string
    {
        foreach ($rows as $row) {
            if (preg_match($pattern, $row['label'])) {
                return $row['value'];
            }
        }

        return null;
    }

    private function string(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }
}
