# toshiko.vn catalog snapshot

Seed data cloned from the owner's live site <https://toshiko.vn>. Do not edit by hand: regenerate with

```
php artisan toshiko:snapshot [--only=categories,products,stores,pages,posts] [--posts=24] [--refresh] [-v]
php artisan toshiko:download-images [--limit=N] [--only=products,posts,stores,categories,pages]
```

The crawler (`app/Services/Import/Toshiko`) is polite: one request at a time, at least 1 s apart, user agent
`ToshikoStoreImporter/1.0`, robots.txt honoured, retry with backoff on 429/5xx. Every HTML/XML document is cached
in `storage/app/toshiko-cache` (git-ignored), so a second run does not download anything; `--refresh` does.
The command ends with a summary table and exits non-zero when a page failed or the validation below fails.

## Files

All files are pretty-printed UTF-8 JSON lists. Money is `int` VND. URLs are absolute (`https://toshiko.vn/...`).
Every `*_html` field is sanitised: only `p h2 h3 h4 ul ol li strong b em i a[href] img[src,alt,width,height]
figure figcaption table thead tbody tr th td[colspan,rowspan] blockquote br`, absolute URLs, no scripts, styles,
iframes, forms, event handlers, class/id/style attributes or tracking parameters.

| File | One entry per | Main keys |
| --- | --- | --- |
| `categories.json` | product category (roots in menu order, then sub-categories) | `name`, `slug`, `parent_slug`, `menu_label`, `sort_order`, `intro` (text under the H1), `content_html` (SEO copy), `faqs[{question,answer,answer_html}]`, `image`, `meta_title`, `meta_description`, `product_slugs` (listing order), `hot_sale{title,subtitle,product_slugs}`, `filters[]`, `in_sitemap`, `source_url` |
| `products.json` | product of `sitemap-product-*.xml` | `name`, `slug`, `category_slug` (first URL segment), `subcategory_slugs`, `listed_in` (every category whose listing shows it), `sku`, `model`, `brand`, `price`, `list_price`, `discount_percent`, `price_on_request`, `stock_status`, `installment_available`, `is_hot_sale`, `badges` (Trả góp 0% / Hot Sale / Freeship), `options[{name,values[{label,value,price_delta}]}]` (colour pickers → variants), `highlights` (chips), `promotions`, `benefits` (shipping / warranty lines), `warranty_text`, `sold_count`, `sort_order`, `short_description`, `description_html`, `features[{name,icon}]` (Tính năng nổi bật), `specs[{label,value}]` (complete table, in order), `faqs[]`, `filter_options[]`, `thumbnail` (card image), `images[{url,alt}]` (gallery, original files, in order), `video_url`, `meta_title`, `meta_description`, `lastmod`, `source_url` |
| `stores.json` | showroom / dealer of `sitemap-stores.xml` | `name`, `slug`, `type` (`showroom` when the name starts with "Toshiko", else `dealer`), `region` (`north`/`central`/`south`, from the /cua-hang grouping), `province`, `district`, `address`, `phone`, `opening_hours`, `map_url`, `directions_url`, `map_embed_url`, `latitude`, `longitude`, `image`, `images`, `description`, `amenities`, `sort_order`, `source_url` |
| `pages.json` | policy / guide / about page | `title`, `slug`, `footer_group` (`policy`/`guide`/`about`), `content_html`, `updated_at`, `meta_title`, `meta_description`, `sort_order`, `source_url` |
| `post_categories.json` | blog category | `name`, `slug`, `description`, `meta_title`, `meta_description`, `sort_order`, `source_url` |
| `posts.json` | one of the latest `--posts` articles, newest first | `title`, `slug`, `category_slug`, `excerpt`, `content_html`, `cover_image`, `cover_image_alt`, `author`, `published_at` (ISO 8601), `updated_at`, `meta_title`, `meta_description`, `source_url` |
| `meta.json` | (object) | `generated_at`, `downloaded_between`, `sitemap_counts`, per-section `count` / `source_urls`, `failures`, `skipped` (stale sitemap entries answering 404), `warnings` |
| `image-map.json` | (object, git-ignored) | remote image URL → path on the `public` disk (`import/toshiko/<sha1 of url>.<ext>`); rebuilt by `toshiko:download-images` on each machine, so seeders must treat it as optional and fall back to the remote URL |

### Filters

`categories[].filters[]` mirrors the filter sidebar: `name` ("Con lăn massage"), `code` (slug of the name, e.g.
`con-lan-massage`), `key` (query-string key on the live site: `specification[]`, `brand[]`, `price_range`), `kind`,
`type` (`checkbox`/`radio`), `options[{label,value}]`. For every option of a **root** category the filtered
listing was crawled: `options[].product_slugs` / `product_count`. Price ranges (`derived_from_price: true`) carry
`min` / `max` and are not crawled. The same data is denormalised on each product as
`filter_options[{category_slug,group,code,key,kind,value,label}]`.

## What is deliberately not here

Customer reviews, reviewer names, phone numbers of customers, Q&A threads and rating numbers (personal data).
`SnapshotValidator` and `tests/Feature/Seed/ToshikoSnapshotDataTest.php` fail when such keys appear.

## Validation

Product count = product sitemap count, store count = store sitemap count, every product has a name, slug,
category and a positive price or `price_on_request: true`, at least 90% of the products have specs and images,
no HTML field holds `<script`, inline handlers, styles, iframes, forms or relative URLs.
