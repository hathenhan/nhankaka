# Architecture & module contract

Multi-industry e-commerce store modelled on the live **toshiko.vn** site (Laravel, server-rendered,
Vietnamese slugs), extended with rental, B2B quotes and online payment. Production domain:
**toshiko.com.vn** (`APP_URL=https://toshiko.com.vn`); the old toshiko.vn keeps running separately (duplicate-content
handling: README "Chạy song song với toshiko.vn").

This file is the **contract** between modules. If the code and this file disagree, fix the code or
update this file in the same change. UI text is Vietnamese; code (classes, columns, routes names) is English.

## 1. Stack

| Layer | Choice |
| --- | --- |
| Runtime | PHP 8.3, Laravel 13 |
| Storefront | Blade (SSR) + Tailwind CSS v4 + Alpine.js 3, bundled by Vite |
| Admin | Filament 5 (Livewire 4) at `/backend` |
| Database | MySQL 8 / MariaDB in production, SQLite for dev + tests. No DB-specific SQL. |
| Queue / cache / session | `database` drivers by default; Redis optional via `.env` |
| Images | Intervention Image 4 (GD, WebP) |
| QR | bacon/bacon-qr-code 3 (SVG backend, no Imagick) |

Rules that follow from the stack:

- **Money is `int` VND everywhere** (no floats, no decimals, no bcmath). Format with `App\Support\Money::format()`.
- Locale `vi`, timezone `Asia/Ho_Chi_Minh`. Store timestamps as Laravel does (app timezone).
- No `composer require` / `npm install` of new packages without updating this file.
- Filament 5, Livewire 4, Intervention Image 4, Laravel 13 are **newer than most training data**:
  read the code under `vendor/` before using an API you are not sure about.

## 2. Business scope

Industries (`nav_group`):

| Group | Categories | Transaction modes |
| --- | --- | --- |
| `health` | Ghế massage, Máy chạy bộ, Xe đạp tập, Máy massage (sản phẩm massage nhỏ), Phòng xông hơi, Thiết bị hỗ trợ chức năng (dòng P1–P9: ghế nâng hạ, xe lăn – giường…) | Sale, instalment |
| `industrial` | Máy làm đá | Sale + **rental** |
| `industrial` | Xe nâng điện | Sale + **rental** + quote request |
| `industrial` | Pin xe nâng (pin lithium, ắc quy, bộ sạc) | Sale + **rental**, compatibility with forklifts |

A product can be sold (`allows_sale`), rented (`allows_rental` + `rental_plans`), or "price on request"
(`price_on_request`, CTA becomes *Yêu cầu báo giá*).

## 3. URL map

Slugs mirror toshiko.vn. Root-level slugs are shared by root categories, rental landings and pages.
The category tree has exactly **two levels** (root + child); below a root, child-category slugs and
product slugs share one namespace.

| URL | Module | Notes |
| --- | --- | --- |
| `/` | catalog | Home |
| `/search?q=` , `/search/goi-y?q=` | catalog | Results (noindex) + JSON suggestions |
| `/so-sanh`, `POST /so-sanh/them`, `POST /so-sanh/xoa`, `POST /so-sanh/xoa-tat-ca`, `GET /so-sanh/trang-thai` | catalog | Compare ≤ 3 products of one root category (session) |
| `/{category}` | catalog | Sale listing of a **root** category. Filters in query string |
| `/{category}/{child}` | catalog | Child-category listing **or** product detail (child category wins) |
| `/{rental_slug}` | catalog | Rental landing/listing of a root category, e.g. `/thue-xe-nang-dien` |
| `/{rental_slug}/{product}` | catalog | Rental product page (self-canonical, rental-first buy box) |
| `POST /san-pham/{product}/danh-gia`, `POST /san-pham/{product}/hoi-dap`, `POST /san-pham/{product}/luot-xem` | catalog | Review / question submit, view counter beacon |
| `/gio-hang` + `POST /gio-hang/them`, `PATCH /gio-hang/{line}`, `DELETE /gio-hang/{line}`, `POST|DELETE /gio-hang/ma-giam-gia`, `GET /gio-hang/tom-tat` | sales | Cart (session) |
| `GET|POST /thanh-toan` | sales | Checkout / place order |
| `/don-hang/{code}` , `GET|POST /tra-cuu-don-hang` | sales | Order page (thank-you, status, pay again) / lookup by code + phone |
| `POST /don-hang/{code}/thanh-toan` | payment | Start (or restart) an online payment for an order |
| `GET /payment/{gateway}/return`, `GET|POST /payment/{gateway}/ipn` | payment | Gateway return + server-to-server notification (CSRF-exempt) |
| `POST /webhooks/bank-transfer` | payment | Bank-transfer reconciliation webhook (SePay-compatible) |
| `GET|POST /tra-gop/{product}` | payment | Instalment calculator + request |
| `GET|POST /bao-gia`, `/bao-gia/cam-on/{code}` | b2b | Quote request (forklift, battery, ice machine, bulk) |
| `/chon-pin-xe-nang` | b2b | Battery finder (voltage / capacity / forklift model) |
| `/tin-tuc`, `/tin-tuc/{slug}` | content | Blog index; `{slug}` is a post category or a post (category wins) |
| `/cua-hang`, `/cua-hang/{slug}` | content | Store locator + store page |
| `GET|POST /lien-he`, `POST /yeu-cau-goi-lai` | content | Contact form, callback lead (JSON) |
| `/{page}` | content | CMS page (policies, guides, about) – resolved by the catalog catch-all |
| `/tai-khoan/...` | account | `dang-nhap`, `dang-ky`, `quen-mat-khau`, `dat-lai-mat-khau/{token}`, dashboard, `don-hang`, `dia-chi`, `thong-tin`, `POST dang-xuat` |
| `/sitemap.xml`, `/sitemap/{name}.xml`, `/robots.txt`, `/llms.txt`, `/feed/google-merchant.xml`, `/feed/facebook-catalog.xml`, `/feed/rss.xml` | seo | |
| `/img/{width}/{path}` | perf | Resized WebP derivatives of files on the `public` disk |
| `/backend` | admin | Filament panel |

URL scheme (model accessors, absolute paths):

| Entity | URL | Accessor |
| --- | --- | --- |
| Root category | `/{slug}` | `$category->url` |
| Child category | `/{root.slug}/{slug}` | `$category->url` |
| Rental landing (roots only) | `/{rental_slug}` | `$category->rental_url` (null for a child or without a rental slug) |
| Product | `/{root.slug}/{product.slug}` | `$product->url` |
| Product, rental page | `/{root.rental_slug}/{product.slug}` | `$product->rental_url` (null when the product is not rentable or its root has no rental slug) |

`root` is the root of the product's **own** category (`products.category_id`), so a product filed under
a child category still has a two-segment URL. Extra listing categories (`category_product`, §4) never
change a URL. A product that is requested under another root is redirected (301) to its canonical URL.
`App\Http\Middleware\NormalizeUrl` (global) sends a GET with a trailing slash to the path without it, and an
upper-case path that would be a 404 under a content first segment (root category, rental landing, page,
`tin-tuc`, `cua-hang`) to its lower-case form, both 301 with the query string kept.

### Route files

`routes/web.php` only loads module files, in this order (first match wins, catch-alls last):

```
routes/web/seo.php  account.php  cart.php  payment.php  b2b.php  content.php  perf.php  catalog.php
```

Every module owns exactly one of those files. The two catalog catch-alls (`catalog.slug`,
`catalog.child`, only `[a-z0-9-]+` segments) are additionally marked as **fallback routes**, so any other
route — another module, Filament, Livewire, a package — wins over them whatever the registration order.
Route names are prefixed with the module:
`catalog.home`, `catalog.search`, `catalog.suggest`, `products.view`, `cart.show`, `cart.add`, `checkout.show`, `checkout.place`,
`orders.show`, `orders.lookup`, `payment.start`, `payment.return`, `payment.ipn`, `installment.show`,
`quote.create`, `quote.store`, `quote.thanks`, `battery.finder`, `posts.index`, `posts.show`,
`stores.index`, `stores.show`, `contact.show`, `contact.store`, `leads.callback`, `account.*`,
`compare.show`, `compare.add`, `compare.remove`, `compare.clear`, `reviews.store`, `questions.store`.
Use the model accessors (`$product->url`, `$category->url`, `$post->url`, `$store->url`, `$page->url`)
for catch-all URLs instead of `route()`.

`App\Support\Routing\SlugResolver` resolves root slugs: `resolveRoot(string $slug): ?ResolvedSlug`
(`type`: `category` | `rental` | `page`, `model`; an active root category by `slug`, then by
`rental_slug`, then an active page). Reserved first segments are `SlugResolver::BUILT_IN_RESERVED` (the
fixed routes of this table) plus `config('site.reserved_slugs')`, and every slug that starts with one of
`SlugResolver::RESERVED_PREFIXES` (`livewire-`: Livewire 4 serves `/livewire-{hash}/…`; `build-`: private
Vite builds); they never resolve. Admin forms must
reject a root-level slug that is reserved or already used by another root-level entity, active or not
(`isRootSlugTaken(string $slug, ?Model $ignore = null)`), and a child-category or product slug already
used below the same root (`isChildSlugTaken(Category $root, string $slug, ?Model $ignore = null)`).
Resolution reads a slug map cached per `PageCacheVersion`: an unknown slug costs no query. After a bulk
query-builder write to categories or pages call `PageCacheVersion::bump()`.

## 4. Data model

All tables have `id` (bigint) and `timestamps` unless noted. FK columns are indexed. `slug` columns are
unique. Booleans default as stated. JSON columns hold plain arrays.

### Catalog

**brands**: `name`, `slug`, `logo_path?`, `description?` (text), `is_active` (true), `sort_order` (0)

**categories**: `parent_id?` (self FK, null on delete; two levels only: the parent must be a root),
`name`, `slug` (unique; `/{slug}` for a root, `/{root.slug}/{slug}` for a child),
`nav_group` (enum `NavGroup`: health|industrial), `short_description?` (text, intro under H1),
`content?` (longText HTML, SEO copy below the grid), `image_path?`, `icon?` (heroicon name),
`banner_path?`, `faqs?` (json `[{q,a}]`), `meta_title?`, `meta_description?`,
`rental_slug?` (unique; **root categories only**), `rental_name?` (e.g. "Thuê xe nâng điện"),
`rental_short_description?`,
`rental_content?` (longText), `rental_faqs?` (json), `rental_meta_title?`, `rental_meta_description?`,
`free_shipping` (true), `show_in_menu` (true), `is_featured` (false; shown as a home rail),
`is_active` (true), `sort_order` (0)

**filter_groups**: `category_id?` (FK cascade; null = global), `name` ("Con lăn massage"), `code`
(query-string key, e.g. `con-lan`; unique per category), `sort_order`, `is_active`
**filter_options**: `filter_group_id` (cascade), `name`, `slug` (unique per group), `sort_order`
**filter_option_product** (pivot): `filter_option_id`, `product_id` (both cascade, composite PK)
**category_product** (pivot, extra listing categories): `category_id`, `product_id` (both cascade,
composite PK, index on `product_id`). Relations `Product::extraCategories()` / `Category::extraProducts()`.
A product is listed in its own category, in the root of that category, and in every extra category
attached here: `Product::inCategory($category)`.

**products**: `category_id` (FK restrict; own category, root or child, its root gives the URL),
`brand_id?` (null on delete), `name`, `slug` (unique),
`sku?` (unique), `model?`, `short_description?` (text), `description?` (longText HTML),
`highlights?` (json `[string]`, chips), `promotions?` (json `[string]`), `price` (uint, selling price),
`list_price?` (uint, struck-through), `price_on_request` (false), `allows_sale` (true),
`allows_rental` (false), `installment_available` (false), `stock_status` (enum `StockStatus`:
in_stock|out_of_stock|preorder|contact, default in_stock), `stock_qty?`, `warranty_text?`,
`video_url?`, `sold_count` (0), `view_count` (0), `rating_avg` (decimal 2,1 default 0),
`rating_count` (0), `is_active` (true), `is_featured` (false), `is_hot_sale` (false),
`is_demo` (false; sample data), `rental_summary?` (text), `rental_terms?` (longText HTML),
`meta_title?`, `meta_description?`, `rental_meta_title?`, `rental_meta_description?`,
`search_text` (text; lower-cased unaccented name + sku + model, maintained by the model),
`weight_kg?` (decimal 8,2), `published_at?`, `source_url?` (import provenance)
Indexes: `(category_id, is_active)`, `(is_active, is_featured)`, `(is_active, is_hot_sale)`, `price`.

**product_images**: `product_id` (cascade), `path`, `alt?`, `sort_order`, `is_primary` (false).
`path` (like every `*_path` image column) has one of three forms, resolved by `ImageUrl` (§5):
(1) an absolute `http(s)://` URL, used unchanged; (2) a path starting with `/`, a static asset under
`public/` (e.g. `/images/demo/t90.webp`), used unchanged; (3) anything else, a path on the `public`
disk (e.g. `products/t90/1.jpg`), served resized as WebP through `/img/{width}/{path}`. Only form 3 is
resizable and has a `srcset`; SVG and GIF files of form 3 are served as the original (`/storage/…`).
**product_variants**: `product_id` (cascade), `name`, `sku?`, `price` (uint), `list_price?`,
`stock_qty?`, `is_default` (false), `is_active` (true), `sort_order`
**product_specs**: `product_id` (cascade), `group_name?`, `label`, `value` (text), `sort_order`
**product_faqs**: `product_id` (cascade), `question`, `answer` (text), `sort_order`
**product_compatibilities** (pivot, e.g. battery ↔ forklift): `product_id`, `compatible_product_id`
(both cascade, composite PK). Relation `compatibleProducts()` / `compatibleWith()`.

**rental_plans**: `product_id` (cascade), `name` ("Thuê theo tháng"), `unit` (enum `RentalUnit`:
day|week|month), `price_per_unit` (uint), `min_duration` (1), `max_duration?`, `deposit_amount` (uint, 0,
per unit of product), `delivery_fee?` (uint; null = quoted later), `includes?` (text: "Bảo trì, thay pin…"),
`is_active` (true), `sort_order`

**reviews**: `product_id` (cascade), `customer_id?` (null on delete), `author_name`, `phone?`, `email?`,
`rating` (tinyint 1–5), `content` (text), `images?` (json paths), `is_approved` (false),
`is_verified_purchase` (false), `admin_reply?` (text), `replied_at?`
**product_questions**: `product_id` (cascade), `parent_id?` (self, cascade), `customer_id?`, `author_name`,
`phone?`, `email?`, `content` (text), `is_approved` (false), `is_staff` (false)

**flash_sales**: `name`, `starts_at`, `ends_at`, `is_active` (true)
**flash_sale_items**: `flash_sale_id` (cascade), `product_id` (cascade), `sale_price` (uint),
`quantity_limit?`, `sold_count` (0); unique `(flash_sale_id, product_id)`

**coupons**: `code` (unique, upper-case), `description?`, `type` (enum `CouponType`: fixed|percent),
`value` (uint), `max_discount?`, `min_order_amount` (0), `usage_limit?`, `used_count` (0),
`starts_at?`, `ends_at?`, `scope` (enum `CouponScope`: all|categories|products), `scope_ids?` (json),
`is_active` (true)

### Customers & sales

**customers** (auth guard `customer`): `name`, `phone?` (unique, normalised `0xxxxxxxxx`), `email?`
(unique), `password?`, `company_name?`, `tax_code?`, `is_active` (true), `last_login_at?`,
`remember_token`
**customer_addresses**: `customer_id` (cascade), `recipient_name`, `phone`, `province_code`, `ward?`,
`address_line`, `is_default` (false)

**orders**: `code` (unique, e.g. `DH251129-4F7K2`), `access_token` (random 40 chars; lets a guest open
`/don-hang/{code}?t=`), `customer_id?` (null on delete), `status` (enum `OrderStatus`), `payment_status`
(enum `PaymentStatus`), `payment_method` (string = gateway code), `payment_option` (enum `PaymentOption`:
full|deposit), customer snapshot: `customer_name`, `customer_phone`, `customer_email?`, `province_code?`,
`province_name?`, `ward?`, `address_line?`, `note?` (text); invoice: `wants_vat_invoice` (false),
`company_name?`, `company_tax_code?`, `company_address?`; amounts (uint): `subtotal` (sale lines),
`rental_total` (rental fees for the whole chosen duration), `discount_total`, `shipping_fee`,
`deposit_total` (refundable rental deposits), `grand_total` (= subtotal + rental_total − discount_total +
shipping_fee), `amount_due_now` (what must be paid to confirm the order, see §6), `paid_total` (0);
`coupon_code?`; `installment?` (json snapshot of the chosen plan); attribution: `source` ("web"),
`utm_source?`, `utm_medium?`, `utm_campaign?`, `utm_content?`, `utm_term?`, `gclid?`, `fbclid?`,
`referrer?`, `landing_page?`, `ip?`, `user_agent?`; CRM: `crm_order_id?`, `crm_synced_at?`,
`crm_sync_error?` (text), `crm_sync_attempts` (0); lifecycle: `placed_at`, `confirmed_at?`,
`completed_at?`, `cancelled_at?`, `cancel_reason?`, `reservations_released_at?` (set once the stock, flash
quota and coupon use taken at placement were given back, §6). Indexes: `customer_phone`, `(status, placed_at)`.

**order_items**: `order_id` (cascade), `product_id?` (null on delete), `variant_id?` (null on delete),
reservation of a sale line: `stock_source?` (`variant` | `product`: whose tracked stock placement took; null =
untracked), `flash_sale_item_id?` (null on delete; the flash-sale quota the line counted), snapshot: `product_name`, `variant_name?`, `sku?`, `image_path?`; `line_type` (enum `LineType`:
sale|rental), `unit_price` (uint; sale: price each; rental: price per unit of time), `quantity`,
`line_total` (uint; sale: unit_price×qty; rental: unit_price×duration×qty), rental fields:
`rental_plan_id?` (null on delete), `rental_unit?`, `rental_duration?`, `rental_start_date?` (date),
`rental_end_date?` (date), `rental_deposit` (uint, 0; total deposit of the line), `meta?` (json)

**order_status_histories**: `order_id` (cascade), `from_status?`, `to_status`, `note?`, `user_id?`
(admin, null on delete), `created_at` only

**payments**: `order_id` (cascade), `gateway` (string), `purpose` (enum `PaymentPurpose`:
full|deposit|remaining), `amount` (uint), `status` (enum `PaymentTxnStatus`:
pending|succeeded|failed|cancelled|expired|refunded), `txn_ref` (unique; our reference sent to the
gateway), `gateway_txn_id?`, `bank_code?`, `pay_url?` (text), `request_payload?` (json),
`response_payload?` (json), `ipn_payload?` (json), `failure_reason?`, `paid_at?`, `expires_at?`

**installment_plans** (admin-configured conversion table): `provider` ("Thẻ tín dụng VPBank",
"HD SAISON"…), `type` (enum `InstallmentType`: credit_card|finance_company), `tenor_months`,
`interest_rate_percent` (decimal 5,2; flat per month, 0 = 0%), `fee_percent` (decimal 5,2 conversion
fee on the financed amount), `min_amount` (uint), `max_amount?`, `min_down_payment_percent` (0),
`is_active` (true), `sort_order`

**rental_contracts**: `code` (unique `HD-…`), `order_id` (cascade), `order_item_id` (cascade),
`customer_id?`, `product_id?` (null on delete), `quantity`, `unit` (RentalUnit), `price_per_unit`,
`start_date`, `end_date`, `deposit_amount`, `deposit_status` (enum `DepositStatus`:
pending|held|refunded|forfeited), `status` (enum `RentalContractStatus`:
pending|active|extended|returned|cancelled), `next_billing_date?`, `returned_at?`, `note?` (text)

**quote_requests**: `code` (unique `BG-…`), `customer_name`, `phone`, `email?`, `company_name?`,
`tax_code?`, `province_code?`, `need` (enum `QuoteNeed`: buy|rent|battery_buy|battery_rent|maintenance|
other), `product_id?` (null on delete), `quantity` (1), `rental_duration?` (string, free text),
`message?` (text), `status` (enum `QuoteStatus`: new|contacted|quoted|won|lost), `quoted_amount?`,
`assigned_user_id?`, `internal_note?`, attribution columns (same set as orders), CRM columns (same set)

**leads**: `type` (enum `LeadType`: callback|consult|contact|installment|showroom), `name?`, `phone`,
`email?`, `message?` (text), `product_id?` (null on delete), `page_url?`, `status` (enum `LeadStatus`:
new|contacted|converted|invalid), attribution columns, CRM columns

**crm_sync_logs**: `syncable_type`, `syncable_id` (morph), `action`, `request?` (json), `response?`
(json), `http_status?`, `success` (bool), `error?` (text), `created_at` only

### Content

**post_categories**: `name`, `slug`, `description?`, `meta_title?`, `meta_description?`, `sort_order`,
`is_active`
**posts**: `post_category_id?` (null on delete), `title`, `slug`, `excerpt?` (text), `content`
(longText HTML), `image_path?`, `author_name?`, `faqs?` (json), `is_published` (false), `published_at?`,
`view_count` (0), `meta_title?`, `meta_description?`, `source_url?`
**pages**: `title`, `slug` (root-level), `content` (longText HTML), `footer_group?` (enum `FooterGroup`:
policy|guide|about), `meta_title?`, `meta_description?`, `is_active`, `sort_order`
**stores**: `name`, `slug`, `type` (enum `StoreType`: showroom|dealer), `region` (enum `Region`:
north|central|south), `province_code?`, `address`, `phone?`, `opening_hours?`, `latitude?`,
`longitude?` (decimal 10,7), `map_url?`, `image_path?`, `description?` (text), `is_active`, `sort_order`
**banners**: `placement` (enum `BannerPlacement`: home_hero|home_mid|category_top|popup), `title`,
`subtitle?`, `image_path`, `mobile_image_path?`, `link_url?`, `category_id?` (for category_top),
`starts_at?`, `ends_at?`, `is_active`, `sort_order`
**redirects**: `from_path` (unique, leading slash, no query), `to_url`, `status_code` (301), `hits` (0),
`is_active`
**settings**: `key` (unique, dotted), `value?` (json), `is_encrypted` (false)

**users** (admin, default Laravel table) + `role` (enum `UserRole`: admin|manager|sales|content),
`is_active` (true). Framework tables: `cache`, `jobs`, `failed_jobs`, `sessions`,
`password_reset_tokens`, plus `customer_password_reset_tokens`.

### Enums

`App\Enums\*` are string-backed, each with `label(): string` (Vietnamese). `OrderStatus`:
pending (Chờ xác nhận) → confirmed (Đã xác nhận) → processing (Đang xử lý) → shipping (Đang giao) →
completed (Hoàn thành); cancelled (Đã huỷ); refunded (Đã hoàn tiền). `OrderStatus::canTransitionTo()`
encodes the allowed moves. `PaymentStatus`: unpaid | deposit_paid | paid | refunded | failed.
Enums used by Filament also implement `Filament\Support\Contracts\HasLabel` (+ `HasColor` where a badge
colour helps).

### Model conventions

- `$guarded = ['id']` is **not** allowed; every model lists `$fillable` (or uses `#[Fillable]`).
- Casts for every enum/json/bool/date column. Relationships typed.
- Scopes: `Product::active()`, `forSale()`, `rentable()`, `inCategory(Category)` (storefront listing
  rule, one query: filed under the category or one of its children, or attached through
  `category_product`), `Category::active()`, `roots()`, `rentable()` (roots with a rental slug),
  `Post::published()`, `Store::active()`, `Review::approved()`.
- Accessors: `url`, `rental_url`, `primary_image_url`, `display_name`. URL accessors return absolute
  paths (`/ghe-massage/abc`), not full URLs; use `url($model->url)` when a full URL is needed.
- Category tree helpers: `isRoot()`, `root()` (itself or its parent), `ancestorIds()` (no query),
  `descendantIds()` (itself + children; one query for a root, none for a child). `Product::rootCategory()`.
- Listing queries eager-load: `Product::withCardData()` (primary image, category **with its parent**,
  active flash-sale item, min rental plan). URL accessors use the loaded relations and fall back to
  `loadMissing()` (never to lazy loading) when they are not loaded; for category listings eager-load
  `parent`. Never trigger lazy loads in a loop; tests run with `Model::preventLazyLoading()` enabled.
- Models whose change affects public pages use trait `App\Models\Concerns\BustsPageCache`.
- Factories exist for every model (`database/factories`), with states such as
  `Product::factory()->rentable()`, `->onRequest()`, `Order::factory()->paid()`. `User::factory()` makes
  a `content` user; use `->admin()`, `->manager()` or `->sales()` for more. Province codes in factories
  are `App\Support\Provinces` codes.

Behaviour the models guarantee (details in the class docblocks):

- **Filled by `save()` itself, not by model events** (trait `PreparesForSave`): `slug` when empty
  (unique, from name/title), `products.search_text`, `orders.code` / `access_token` / `placed_at`,
  `rental_contracts.code`, `quote_requests.code`, and the clamp of over-long attribution values. They
  therefore also work under `Event::fake()` and `saveQuietly()`. Bulk query-builder writes bypass them.
- **Driven by model events** (skipped while *all* events are faked, so prefer
  `Event::fake([OrderPlaced::class, …])`): the page-cache bump and the product rating refresh that
  follows a review being approved, edited, un-approved or deleted.
- `BustsPageCache` bumps on create, on delete, and on an update that changes a visible column. Counters
  (`products.view_count` / `sold_count`, `posts.view_count`, `redirects.hits`) and timestamps never bump;
  reviews and product questions bump only while approved. The three product pivots are models
  (`App\Models\Pivots\FilterOptionProduct`, `ProductCompatibility`, `CategoryProduct`) so `attach` /
  `detach` / `sync` bump too.
- **Two-level category tree**, guarded inside `Category::save()` with a `DomainException`: a child cannot
  have children, a category that has children cannot become a child, a category cannot be its own
  parent, and only a root may carry a `rental_slug`. Bulk query-builder writes bypass the guard.
- `Product::search($term)`: every word must match `search_text`; a term without words adds no constraint.
  `activeFlashSaleItem` ignores items whose `quantity_limit` is used up. `primary_image_url` uses
  `ImageUrl::for($path, 600)`; `imageUrl($width)` gives other sizes. Without an image both return
  `ImageUrl::placeholder()`, never null.
- `Order::transitionTo()` re-reads the status under a row lock, throws `DomainException` on a move
  `OrderStatus::canTransitionTo()` forbids (and on cancelled → refunded when nothing was paid), sets
  `payment_status = refunded` on a refund, and dispatches `OrderStatusChanged` after commit. It does not
  write a history row for the initial `pending` state. `Order::payableTotal()` is the §6 "paid" threshold
  (`amount_due_now` for `payment_option = full`, else `grand_total + deposit_total`);
  `amountOutstanding()` = `payableTotal() − paid_total`, `paymentStatusFromTotals()` applies the §6 rule.
- `Setting.value` is nullable JSON; with `is_encrypted` it is stored as `{"__enc": "<ciphertext>"}` and
  decrypts transparently (also through `pluck('value', 'key')`).
- `users.role` defaults to `content`, the least-privileged role (database default and model default);
  admins are always assigned explicitly (`User::factory()->admin()`, seeder, admin screen). `canAccessPanel()` is
  `is_active`. Decimal columns that are not money (`rating_avg`, `weight_kg`, coordinates, instalment
  rates) are cast to `float`.

### Seed data and rewritten copy

- `DatabaseSeeder` → `AdminUserSeeder`, `CatalogStructureSeeder` (categories, copy in
  `database/seeders/data/catalog/*.php`), `ToshikoCatalogSeeder` (products from the toshiko.vn snapshot
  `database/seeders/data/toshiko/*.json`, read through `Database\Seeders\Support\Snapshot`), `DemoIndustrialSeeder`
  (`site.seed.demo`), `ContentSeeder` (stores, pages, posts, banners, coupons, instalments). All idempotent
  (`updateOrCreate` by slug/code; images, specs, FAQs, variants of a product are rebuilt).
- **No text of toshiko.vn on toshiko.com.vn.** The snapshot is the source of facts (slugs, prices, specs, images,
  categories, store NAP data); prose comes from JSON overlays `{site.seed.rewrite_path}/{products,posts,pages,post_categories}/<slug>.json`
  (default `database/seeders/data/rewrite`, env `SEED_REWRITE_PATH`). `Snapshot::rewrite($kind, $slug)` reads one
  (invalid JSON or a `slug` that does not match the file name throws). A key present in the overlay replaces the
  snapshot field (products: `short_description`, `description_html`, `highlights`, `promotions`, `warranty_text`,
  `faqs[{question, answer}]`, `meta_title`, `meta_description`; posts: `title`, `excerpt`, `content_html`, `meta_*`;
  pages: `title`, `content_html`, `meta_*`; post_categories: `description`, `meta_*`; optional product `image_alts` by
  image position). `benefits` is unused (the product page's commitments come from category flags, `warranty_text`
  and settings); `cover_image_alt` is unused (the cover alt is the post title). Gallery alts are never the snapshot's:
  overlay `image_alts`, else the product name for the primary image and `<name> – ảnh N` for the others. Overlay HTML goes
  through `App\Support\Html\Sanitizer::clean()` then `Snapshot::html()` (toshiko.vn links → relative paths, local images).
- Before writing, each seeder calls `Snapshot::missingRewrites()`: items without an overlay keep the snapshot text and
  are listed in a console warning (`N/M products chưa có bản viết lại`); with `site.seed.require_rewrite`
  (`SEED_REQUIRE_REWRITE=true`) the seeder throws instead, before any write.
- Store descriptions are generated by `Database\Seeders\Support\StoreCopy::describe()` from the store's own fields
  (name, type, address, province, hours, phone), sentence variants chosen by `crc32(slug)`; store meta comes from
  `MetaDefaults::forStore()`.
- `App\Services\Content\DuplicateChecker` (same algorithm as the writers' `dupcheck.py`): strip tags, decode entities,
  NFC, lower case, `\w+` tokens, 5-word shingles; reference set = every string of the snapshot files (except
  slug/url/image keys), cached in `storage/framework/cache/content-duplicates-<hash>.txt` keyed by the files' content.
  `check($texts, $ignore)` returns a `DuplicateReport` (containment %, longest copied run in words); `$ignore` facts
  (product name/model/SKU, category and blog-category name, store name/address/phone/hours/province) are cut out
  before shingling.
  `php artisan content:check-duplicates {--type=} {--max-containment=10} {--max-run=12} {--json}` checks the database
  (products + FAQs + image alts, posts, post categories (`--type=post-categories`), pages, categories + rental copy +
  FAQs, stores) and exits 1 when an item fails.

## 5. Shared kernel (`app/Support`, `app/Services/{Catalog,Rental}`, `app/Contracts`, `app/Events`)

| Class | Purpose |
| --- | --- |
| `App\Support\Money` | `format(int): string` → `27.990.000đ`; `short(int)` → `27,99 triệu` / `1,2 tỷ` (below one million: `499.000đ`); `parse(string): int` reads `27.990.000đ`, `27,99 triệu`, `500k` |
| `App\Support\Vn` | `normalizePhone()`, `isValidPhone()`, `unaccent()`, `slug()`, `searchText()` |
| `App\Support\Provinces` | 34 post-2025 provinces from `config/vn_provinces.php`, codes are slugs (`ha-noi`, `ho-chi-minh`): `all()`, `codes()`, `exists($code)`, `name($code)`, `region($code): ?Region`, `options()` (code => name), `byRegion()`, `groupedOptions()` (optgroups), `fromLegacyName($name): ?string` (any of the 63 pre-merger names, with or without accents / `Tỉnh` / `TP.`) |
| `App\Support\Settings` | `get($key, $default)`, `bool()`, `int()`, `has()`, `many()`, `all()`, `set($key, $value, bool $encrypted = false)`, `setMany()`, `forget()`, `flush()`; see below |
| `App\Support\Seo\SeoData` | Fluent page metadata, see below |
| `App\Support\Seo\Schema` | JSON-LD builders, see below: `organization()`, `website()`, `breadcrumb(array)`, `product(Product, PriceQuote)`, `rentalService(Product)`, `itemList(iterable, string $name)`, `faq(iterable)`, `article(Post)`, `localBusiness(Store)`, `collectionPage(string $name, string $url, ?string $description)`, `url($pathOrUrl)` |
| `App\Support\Media\ImageUrl` | `for(?string $path, int $width = 800): string`, `srcset(?string $path, array $widths = SRCSET_WIDTHS): string`, `original()`, `isResizable()`, `placeholder()`, `snap(int)`, `ALLOWED_WIDTHS`; see below |
| `App\Support\Routing\SlugResolver` | Root-slug resolution (§3): `resolveRoot()`, `isRootSlugTaken()`, `isChildSlugTaken()`, `isReserved()`, `flush()`; result `ResolvedSlug` (readonly `type`, `model`; `category()`, `page()`, `mode()`) |
| `App\Support\Cache\PageCacheVersion` | `current()`, `bump()` |
| `App\Support\Navigation` | Menu data of the layout as plain arrays, cached per `PageCacheVersion` (two queries on a miss, none on a hit, never throws): `get()` (`groups` + `footer`), `menu()` (groups `health`, `industrial`, `rental`, each `{key, label, icon, items: [{name, url, icon, children: [{name, url}]}]}`; only active roots with `show_in_menu`, the rental group lists roots with a `rental_slug` under their `rental_name`), `group($key)`, `categories()` (roots in menu order), `footer()` (links of active pages per `FooterGroup`), `secondaryLinks()` (Showroom, Tin tức, Báo giá doanh nghiệp, Tra cứu đơn hàng), `fallback()` (static, no database: for 500 / 503), `flush()` |
| `App\Support\Attribution` | Reads UTM/click ids captured by `CaptureAttribution` middleware: `app(Attribution::class)->toArray()` gives the attribution columns (`source` "web", `utm_*`, `gclid`, `fbclid`, `referrer`, `landing_page`, `ip`, `user_agent`), always complete, safe to spread into `Order` / `Lead` / `QuoteRequest::create()`. Last non-direct click wins; values are cleaned and cut to 255 chars (`Attribution::clean()`) |
| `App\Services\Catalog\Pricing` | `quote(Product, ?ProductVariant): PriceQuote` (readonly: `price`, `listPrice`, `discountPercent`, `isFlashSale`, `flashEndsAt`, `onRequest`, `flashRemaining`; `saving()`, `hasDiscount()`, `toArray()`); see below |
| `App\Services\Rental\RentalCalculator` | `quote(RentalPlan, int $duration, int $quantity = 1, ?CarbonInterface $start = null): RentalQuote` (readonly: `feeTotal`, `firstPeriodFee`, `depositTotal`, `deliveryFee`, `startDate`, `endDate`, `unit`, `pricePerUnit`, `duration`, `quantity`; `remainingFee()`, `toArray()`); throws `InvalidArgumentException` with a Vietnamese message; see below |
| `App\Contracts\Payment\PaymentGateway` | Gateway driver interface (§7) |
| `App\Support\Payment\PaymentInitResult` | readonly; `redirect(string $url)`, `view(string $view, array $data = [])`, `none()`; `isRedirect()`, `isView()`, `isNone()`; props `redirectUrl`, `view`, `viewData` |
| `App\Support\Payment\GatewayResult` | readonly `(bool $success, ?Payment $payment, string $message, ?string $gatewayTxnId = null, bool $signatureValid = true, array $raw = [])`; `isTrustedSuccess()` |
| `App\Support\Payment\IpnResult` | readonly `(mixed $body, int $status = 200, array $headers = [])`; `toResponse()` (array → JSON, string → plain text) |

`SeoData` (controllers build it, pass it to the view as `$seo`, the layout renders it):

```php
SeoData::make()
    ->title('Ghế massage Toshiko T90')        // suffix " | {site.name}" added unless ->rawTitle() or > 60 chars
    ->description('…')                         // trimmed to 155 chars
    ->canonical($product->url)                 // path or absolute URL; defaults to current URL without query
    ->image($url)                              // og:image
    ->type('product')                          // og:type
    ->noindex()                                // robots noindex,follow
    ->prev($url)->next($url)                   // pagination
    ->schema(Schema::breadcrumb([...]))        // append JSON-LD nodes
```

`SeoData` getters (what the layout head prints): `getTitle()` (at most 60 characters: the suffix is
dropped when it does not fit, then trailing " | …" parts, then a cut at a word), `getDescription()` (falls back to
setting `seo.default_description`), `getCanonical()` (absolute, on `config('app.url')`, tracking
parameters `utm_*`, `gclid`, `fbclid`… and the fragment removed, other query parameters kept),
`getRobots()` (`index, follow, max-image-preview:large, max-snippet:-1` or `noindex, follow`),
`isNoindex()` (also true for every page while setting `seo.index_site` is false), `getImage()` (absolute;
falls back to `site.og_image_path`, else the bundled 1200×630 `/images/og-default.jpg`), `getType()`, `getPrev()`, `getNext()`, `getSiteName()`,
`getSchema()` (list of nodes), `toJsonLd()` (one `{"@context", "@graph"}` document, safe inside
`<script type="application/ld+json">`, null without nodes) and `toArray()`. `->rawTitle('…')` sets a
title without suffix; `->schema()` accepts several nodes and skips empty ones. `SeoData::excerpt($html,
$limit)` gives plain text cut at a word boundary.

`Schema` builders return one node each **without `@context`** and with absolute URLs, or `[]` when there
is nothing truthful to emit (`faq([])`, `rentalService()` without an active plan). Rules:

- `product()`: no `offers` at all for a price-on-request product, a product with `allows_sale = false`
  or a zero price; `price` is an integer string, `priceValidUntil` only during a flash sale.
  `aggregateRating` and up to 5 `review` nodes are emitted **only** when `rating_count > 0` and the
  `approvedReviews` relation is loaded and non-empty (never invented from counters). `brand` only when
  the product has one. Images come from the loaded `images` relation, else the primary image.
- `rentalService()`: a `Product` (`@id` …`#rental`) with one `Offer` per active plan
  (`businessFunction` LeaseOut, `UnitPriceSpecification` with `unitCode` DAY / WEE / MON).
- Eager-load for a product page: `images`, `brand`, `category.parent`, `approvedReviews`,
  `activeRentalPlans`. What is not loaded is loaded once per product, never lazily.
- `faq()` accepts `[q, a]` pairs, `{q, a}` / `{question, answer}` arrays and `ProductFaq` models.

`Settings`: one query loads every row; the map is cached forever under `settings:map` (values as
stored, so encrypted rows stay encrypted in the cache) and dropped by every write through `Settings` or
the `Setting` model. `get()` returns the stored value when it exists and is not null, else
`config("site.defaults.$key")` (nested arrays in `config/site.php`: `site.*`, `seo.*`, `tracking.*`,
`shipping.*`, `checkout.*`, `bank.*`, `policy.*`), else the given default. Reading never throws: without
a database or a `settings` table the defaults are served. Setting values are never logged.

`ImageUrl` (the three path forms are listed under `product_images` in §4): `for()` snaps the width up
to the next of `ALLOWED_WIDTHS` = 120, 240, 360, 480, 640, 800, 1080, 1320, 1600, 1920 (the only widths
the `/img` route may serve) and rawurlencodes every path segment; null or empty gives `placeholder()`
= `/images/placeholder.svg`. `srcset()` is `''` for images that are not resizable.

`Pricing` rules: `price_on_request` → `PriceQuote::onRequest()` (price 0, no discount); a variant's
`price` / `list_price` replace the product's; a running, not sold-out flash-sale item replaces the
regular price only when it is lower (for every variant too) and the higher of list and regular price
becomes `listPrice`; `listPrice` is null unless greater than `price`; `discountPercent` is floored.
The loaded `activeFlashSaleItem` relation is used as it is (`Product::withCardData()`), otherwise it is
loaded once for that product.

`RentalCalculator` implements §6: `firstPeriodFee` is one month for monthly plans and the whole fee for
day / week plans; `endDate` = start + duration in the plan unit (months do not overflow); `deliveryFee`
is the plan's (null = quoted later). It rejects a duration outside the plan's min / max, a quantity
below 1 and a start date before today.

Language files: `lang/vi/{validation,auth,passwords,pagination}.php`; field display names live in
`validation.attributes` (add new form fields there).

Events (`App\Events`): `OrderPlaced(Order)`, `OrderPaid(Order, Payment)`, `OrderStatusChanged(Order,
OrderStatus $from, OrderStatus $to)`, `LeadCreated(Lead)`, `QuoteRequested(QuoteRequest)`. Listeners live
in `app/Listeners/<Module>/` and are auto-discovered.

HTTP kernel (`bootstrap/app.php`, `app/Providers/AppServiceProvider.php`, settings in `config/kernel.php`):

- Middleware alias `page-cache` (`App\Http\Middleware\PageCache`, pass-through until perf implements it).
  `web` group: `SecurityHeaders` (pass-through until perf implements it) and `ApplyRedirects` run first,
  before cookies and session; `EnsureCustomerIsActive` (a customer who was deactivated, or whose password
  changed in another browser, is logged out on every storefront page, not only under `/tai-khoan`) and
  `CaptureAttribution` run last, after the session has started. The admin panel does not use the `web`
  group; it lists `SecurityHeaders` in its own middleware. Routes that answer `Cache-Control: public`
  (`/img`, sitemaps, robots, llms, feeds) run without session, cookies and CSRF, so they never set a cookie.
- `ApplyRedirects`: GET/HEAD only; active `redirects` rows from a map cached per `PageCacheVersion`; sends
  301 or 302 (any other stored code becomes 301); keeps the query string for internal targets; ignores a
  rule that points to the requested path or to a non-http(s) scheme; counts `hits` with a query-builder
  increment (no page-cache bump); a missing table means no redirects.
- `CaptureAttribution`: page views only (GET, not XHR / JSON / prefetch, not `/backend`, `/livewire`,
  `/img`, `/storage`); writes the session only when the click changed; never throws.
- CSRF is not checked for `payment/*/ipn` and `webhooks/*`. `X-Forwarded-*` headers are believed only from
  the proxies listed in `TRUSTED_PROXIES` (`config/trustedproxy.php`; none by default, `*` = whatever
  connects): every per-IP rate limit keys on `$request->ip()`, so an untrusted sender must not choose it.
  Errors are rendered as JSON when the request `expectsJson()`. Guests of an `auth` route are sent to
  `/tai-khoan/dang-nhap`. `/up` is the health route.
- Named rate limiters (`throttle:<name>`): `forms` 6/min per IP, `leads` 5/min per IP, `login` 5/min per
  IP + identifier (`login` / `email` / `phone` input), `payment-ipn` 120/min per IP. A throttled JSON
  request gets 429 `{ok: false, message}`. A numeric throttle always names its bucket
  (`throttle:60,1,search-suggest`): without the third argument every such route shares one counter per IP.
- Eloquent is strict outside production (`Model::shouldBeStrict()`); app and Carbon locale `vi`;
  `Password::defaults()` is min 8; https is forced when `APP_URL` is https; `$paginator->links()` uses
  `components.ui.pagination` once that view exists.
- `VITE_BUILD_DIRECTORY` (→ `config('kernel.vite_build_directory')`, also read by `vite.config.js`) builds
  and serves assets from `public/<dir>` instead of `public/build`, so several checkouts can build side by
  side (`/public/build-*` is git-ignored).

## 6. Order amounts

```
subtotal        = Σ sale lines (unit_price × qty)
rental_total    = Σ rental lines (price_per_unit × duration × qty)
deposit_total   = Σ rental deposits (deposit_amount × qty)          refundable, not revenue
grand_total     = subtotal + rental_total − discount_total + shipping_fee
first_period    = Σ rental lines: unit == month ? price_per_unit × qty : line_total
amount_due_now  = payment_option == deposit
                    ? max(deposit %, min) of (subtotal − discount_total + shipping_fee) + first_period + deposit_total
                    : subtotal − discount_total + shipping_fee + first_period + deposit_total
```

Coupons discount sale lines only. Shipping: free when every line's category has `free_shipping`,
or `subtotal ≥ settings shipping.free_threshold`; otherwise `shipping.flat_fee`. Rental delivery fees
come from the plan (`null` → "báo sau", not charged online).

Rules fixed by the sales module (`App\Services\Sales\OrderCalculator`, the only place that computes these
amounts, for the cart, the checkout page and `OrderService::place()` alike):

- A rental plan with a non-null `delivery_fee` adds that fee **once per rental line** (not per piece) to
  the order `shipping_fee`; a null fee adds nothing. The sale shipping rule above only looks at sale
  lines (a rental-only cart pays no flat fee).
- Unit prices come from `Pricing`: a running flash-sale price also applies to a variant when it is lower
  than the variant price. A coupon's eligible amount is the sum of the sale lines it `appliesTo()`.
- Deposit option: offered when `checkout.deposit_enabled` and `subtotal ≥ checkout.deposit_min_order`;
  deposit = `min(base, max(base × checkout.deposit_percent / 100, checkout.deposit_min_amount))` with
  `base = subtotal − discount_total + shipping_fee` and `checkout.deposit_min_amount` defaulting to
  1.000.000đ. A deposit cannot be paid on delivery (COD).
- `Order::transitionTo()` does not write the first history row and the model does not fill
  `amount_due_now`: `OrderService::place()` does both.

**Reservations and cancellation.** `OrderService::place()` takes, in its transaction, the tracked stock of
each sale line (the variant's when tracked, else the product's: `order_items.stock_source`), the flash-sale quota
(`flash_sale_items.sold_count`, `order_items.flash_sale_item_id`), `products.sold_count` and one coupon use
(`coupons.used_count`). Rental lines reserve nothing. `App\Services\Sales\OrderReservations::release(Order)`
gives exactly that back; `Order::transitionTo(Cancelled)` calls it **inside the cancel transaction, under the
order row lock**, whoever cancels (admin, customer, `orders:cancel-stale`), so the release commits or rolls back
with the status change and never runs twice (`orders.reservations_released_at` is checked and set under the
lock). Counters stop at zero; an untracked stock stays untracked. Placement never changes `stock_status` (staff
manage it), so neither does the release; the page cache is bumped when a sold-out stock or a full flash quota
becomes available again. A refund releases nothing: after a cancellation it was already done, and the goods of
a refunded completed order are physically out (staff restock by hand when they come back).

**Stale unpaid orders.** `orders:cancel-stale` (every 10 minutes) cancels orders still `pending` with
`paid_total = 0` whose `payment_method` is an online gateway (`PaymentGateway::isOnline()`: VNPay, MoMo, ZaloPay,
payOS), placed more than `payment.stale_order_cancel_minutes` ago (120, env `PAYMENT_STALE_ORDER_CANCEL_MINUTES`,
admin setting of the same key), skipping orders with a pending payment that has not expired yet. Note and
cancel reason: "Tự động huỷ do chưa thanh toán sau N phút." COD, bank transfer and instalment orders are never
auto-cancelled (staff confirm them by phone). A success notification that arrives later is still booked (§7):
the order stays cancelled with `paid_total` / `payment_status` updated, the timeline says a refund is needed and
that the reserved stock went back, and the customer's "payment received" mail says the order was cancelled.
Such orders (status `cancelled`, `paid_total > 0`, `payment_status ≠ refunded`:
`OrderOperations::whereNeedsRefund()`) are listed in the admin order tab "Cần hoàn tiền" and counted on the
dashboard until staff move them to `refunded`.

`payment_status`: `paid` when `paid_total ≥ grand_total + deposit_total` (for month rentals: when
`paid_total ≥ amount_due_now` and `payment_option = full`), `deposit_paid` when `0 < paid_total` below
that, else `unpaid`.

## 7. Payment contract

```php
interface PaymentGateway {
    public function code(): string;                 // cod, bank_transfer, vnpay, momo, zalopay, payos, installment
    public function label(): string;                // Vietnamese
    public function description(): string;
    public function isEnabled(): bool;              // configured + switched on
    public function isOnline(): bool;               // true = customer pays now through the gateway
    public function initiate(Payment $payment): PaymentInitResult;   // ->redirectUrl | ->view + ->viewData | none
    public function handleReturn(Request $request): GatewayResult;   // browser return
    public function handleIpn(Request $request): IpnResult;          // server notification; ->toResponse() is sent back verbatim
}
```

`App\Services\Payment\PaymentManager`: `gateways()`, `enabled()`, `gateway($code)`,
`start(Order, string $gateway, ?PaymentPurpose): PaymentInitResult` (creates the `payments` row with a
unique `txn_ref`), `markSucceeded(Payment, array $payload, ?string $gatewayTxnId)`,
`markFailed(Payment, string $reason, array $payload)`, `label($code)` (Vietnamese name of a gateway, or of
an offline method staff book by hand: `PaymentManager::OFFLINE_METHOD_LABELS`, `cash` / `card`).
`markSucceeded` is **idempotent** (row lock,
no double counting), verifies the amount, updates `orders.paid_total` / `payment_status`, and fires
`OrderPaid`. A verified success for a payment row that is already `failed` or `refunded` is not
credited; it is written once to the order timeline (and logged as `payment.paid_closed_payment`) for manual
reconciliation. The bank-transfer webhook (`BankTransferReconciler`) credits only a transfer into the configured
receiving account: the payload's `accountNumber` must equal settings `bank.account_number`
(`PaymentConfig::bankAccount()`) as a digit string (non-digits stripped, leading zeros significant); a transfer to
another account, or any transfer while no receiving account is configured, is answered `{"success": true}`, credits
nothing and logs a warning (last four digits only). A verified browser return opens the order page (remembers the order in the session) only
within 24 hours of the payment being started; replayed later it reports the outcome on the lookup page. Signature verification failures never change state. IPN endpoints answer in the exact
format each gateway expects.

Credentials: `config/payment.php` (from `.env`), one top-level entry per gateway code with an `enabled`
flag, its credentials and its endpoint (sandbox by default): `config('payment.vnpay.hash_secret')`,
`config('payment.momo.endpoint')`, `config('payment.bank_transfer.webhook_secret')`, plus
`payment.pending_expire_minutes` (30) and `payment.stale_order_cancel_minutes` (120, §6). Each value is overridable in admin settings under the same dotted
key, e.g. `Settings::get('payment.vnpay.hash_secret')` (stored encrypted). Never log secrets or full
card data.

## 8. Storefront view contract

Layout: `<x-layouts.app :seo="$seo"> … </x-layouts.app>` (promo bar, header with mega menu + search,
footer, mobile bottom bar, floating contacts, tracking, toasts, callback modal). Props: `seo`
(`SeoData|null`), `:bottom-bar="false"` / `:floating="false"` to drop the mobile bottom bar or the
floating contact buttons, `static` + `title` for pages that must render without the database (500 /
503: settings from `config/site.php`, static menu, no tracking). Minimal layout for checkout / order /
account: `<x-layouts.minimal :seo back-url back-label>` (logo, back link, hotline, slim footer; noindex
when no `seo` is given). Both layouts offer the stacks `head`, `modals` and `scripts`
(`@push('head') <link rel="preload" as="image" …> @endpush`). The layout renders `<x-seo.head>`: title,
description, robots, canonical, prev / next, Open Graph + Twitter tags, icons and **one** JSON-LD
`@graph` (Organization + WebSite + the nodes of `SeoData::schema()`), so views never print these
themselves. A page has exactly one `<h1>`, inside the slot. Only `<title>` is held to 60 characters
(" | Toshiko" is dropped first, then `App\Support\Seo\TitleText::fit()` cuts a trailing " – …" part or
", …" clause, else at a word, never inside a model code, never leaving a number without its unit, a
half bracket or a connector such as "và", "cho", "của", "-", ":"); `og:title` / `twitter:title`
(`SeoData::getSocialTitle()`) and the h1 keep the full name. Rental names: `TitleText::rental($name,
'Thuê'|'Cho thuê')` lower-cases only a generic first word ("Thuê xe nâng tay điện 2 tấn", but "Thuê
Toshiko T90"; a name in Title Case is left as written); `SeoData::title()` applies the same to a title
that starts with "Thuê" / "Cho thuê".

Components (every file under `resources/views/components` starts with a `@props` comment):

`<x-product.card :product mode="sale|rental" />` (needs `Product::withCardData()`),
`<x-product.price :quote>` or `:product` (`size="sm|md|lg|xl"`, `discount`), `<x-product.grid :products
mode cols="3|4|5" :eager="4">`, `<x-ui.button variant="primary|cta|outline|ghost|danger"
size="sm|md|lg|xl" :href icon loading disabled block>`, `<x-ui.breadcrumb :items>` (`[name, url]`
pairs, the same array as `Schema::breadcrumb()`), `<x-ui.rating :value :count stars>`,
`<x-ui.pagination :paginator>` (also what `$paginator->links()` renders), `<x-ui.faq :items>`,
`<x-ui.modal name title size>` (+ `footer` slot), `<x-ui.badge tone="sale|brand|cta|ok|lav|neutral|dark">`,
`<x-ui.alert type="info|success|warning|error" title dismissible>`, `<x-ui.empty-state title icon>`
(+ `action` slot), `<x-ui.section-heading title subtitle eyebrow level href link-label align>`,
`<x-ui.prose :html>` (CMS HTML, class `prose-content`), `<x-form.input|select|textarea|checkbox|radio>`
(`name`, `label`, `required`, `hint`, error of the bag, old input; other attributes such as `inputmode`,
`autocomplete`, `x-model` go to the control; `wrapper-class` to the wrapper; `<x-form.radio card>` for
payment-method / plan cards), `<x-form.qty name :value :min :max>`, `<x-lead.callback-form :product
source button layout="inline|stacked" tone with-name with-message modal>`, `<x-img :src :alt :width
:height sizes loading fetchpriority>` (`width` / `height` required; `src` is a stored path in any form
`ImageUrl` knows), `<x-brand.logo variant="color|white">`, heroicons via `<x-ui.icon name="o-phone"
class="size-5" />` (`o-` outline, `s-` solid, `m-` mini, `c-` micro; `title="…"` for an icon that means
something on its own, else `aria-hidden` is added; other attributes such as `x-bind:class` go onto the
`<svg>`). It prints `<svg …><use href="/images/icons.svg?v={hash}#o-phone"/></svg>`: the paths live once
in the cached sprite `public/images/icons.svg` (`App\View\Icons`; `?v=` is the file's hash), the
presentation attributes stay on the outer `<svg>` so utility classes still apply. Do not use
`<x-heroicon-*>` / `@svg` in storefront views (they inline ~0.5–1.5 KB per icon). After adding an icon name,
regenerate the sprite: `php artisan tinker --execute "App\View\Icons::writeSprite()"` (a test fails while
it is out of date; names are collected from `<x-ui.icon name>`, `heroicon-*` and quoted `'o-…'` strings
in `resources/views`, `app/View`, `Navigation` and the seed data). An icon name that comes from the
database (`categories.icon`) is rendered with `App\View\Storefront::icon($name, $class)`: sprite when
the icon is in it, inline SVG when not, the fallback icon for an unknown name.
`/__styleguide` (local and testing only) shows every component in all its states.

Design tokens (Tailwind theme, `resources/css/app.css`): `brand` #4C2A92, `brand-dark` #1E1140,
`ink` #2A1657, `ink-2` #3D3654, `muted` #5B5670, `lav` #F1ECFC, `line` #E3DCF3, `ground` #F7F6FA,
`cta` #FFC629, `sale` #C8102E, `ok` #1B6B3A, `star` #E8A100 (plus the derived `brand-hover`,
`cta-hover`, `line-2`, `sale-soft`, `ok-soft`, `warn-soft`); fonts `font-sans` Be Vietnam Pro,
`font-display` Bricolage Grotesque (self-hosted from the `@fontsource` packages, latin + vietnamese
subsets, two files preloaded); radius 10/14/20px = `rounded-sm` / `rounded-md` / `rounded-lg` (the
whole scale is redefined: `xs` 6, `xl` 28, `2xl` 36); container 1320px = class `site-container`
(content width + gutters; `max-w-site` for the bare width); shadows `shadow-card` / `shadow-pop` /
`shadow-float`. Dark surfaces carry the class `on-dark` (yellow focus ring). The yellow CTA always has
`text-ink` on it, never white. Markup that a page repeats dozens of times uses short component classes
from `resources/css/app.css` (`@layer components`, written with `@apply`) instead of long utility lists:
`p-card*` (product card), `p-price*` (`<x-product.price>`), `badge badge-{tone} badge-{sm|md}`
(`<x-ui.badge>`), `mega-*` / `drawer-*` (category rows of the mega menu and the menu drawer),
`foot-chips`. Utilities on the same element still win (later layer); keep the `group/card` /
`group/cmp` / `group/item` markers in the HTML. These templates are also written compactly (little
indentation in loops): the card, price, `<x-img>` and menu rows are printed up to ~70 times per page
(home ≈ 290 KB raw, product pages ≤ 270 KB). Tailwind only scans `resources/views`, `resources/js` and `app/View`: a
class name that is built anywhere else (controller, enum, config) is not generated, so pass colours as
component props or keep the class strings in a view.

JavaScript (`resources/js`): Alpine is global. `window.Shop` offers `fetch(url, {method, body, headers,
signal})` (JSON in and out, sends `X-XSRF-TOKEN` from the cookie, retries once after a 419, rejects
with an `Error` carrying `status`, `errors`, `data`), `errorMessage(error)`, `toast(message, type =
success|error|info)`, `money(int)`, `track(event, payload)` (pushes to `dataLayer`, mirrors the
standard events to directly loaded pixels), `refreshCart()` / `setCartCount(n)` (every
`[data-cart-count]`), `refreshCompare()` / `setCompare(ids)` / `toggleCompare(id, button)`
(`[data-compare-count]`, `[data-compare-id]`; clicks on `[data-compare-id]` are already handled),
`recentlyViewed.list()` / `.add({id, name, url, image, price_text})` / `.clear()` (localStorage, 12
items). Alpine components (`resources/js/components`): `leadForm`, `gallery({count})`,
`countdown(iso)`, `qty({value, min, max})`, `modal(name)` + `$store.modal.open(name, payload)` /
`.close()`, `drawer(name)`, `megaMenu`, `searchSuggest`, `filterDrawer({name, autoSubmit})`,
`stickyBar(selector)` (sets `--sticky-bar-h`; position it with
`bottom-[calc(var(--bottom-bar-h)+env(safe-area-inset-bottom,0px))]`). Declarative triggers work
anywhere: `data-modal-open="name"` (other `data-*` become the payload), `data-modal-close`,
`data-drawer-open="name"`, `data-drawer-close`. The callback modal of the layout is
`data-modal-open="callback"` with optional `data-product-id` / `data-source`. Module scripts go in
`resources/js/modules/<module>.js` (auto-imported): register Alpine components in an `alpine:init`
listener or export `default function (Alpine, Shop) {}`.

Page-cache rules for cacheable routes (`->middleware('page-cache')`): render nothing user-specific in
the HTML (no cart contents, no customer name, no flash messages, no `old()` input); `@csrf` is fine
(the middleware swaps the token); the cart badge, compare count and "recently viewed" are filled by JS.
The layouts themselves follow this rule (tested); the form components read `old()` and the error bag
and therefore belong on pages that are not cached. Cart, checkout, order, account and payment pages
are never cached. At most `perf.page_cache.max_variants_per_path` (100) query-string variants of one path are
stored per page-cache version (a made-up query string would otherwise be a new entry of a few hundred
kilobytes each time); further variants are served uncached. The `database` cache store never deletes expired
rows itself: `cache:prune-expired` (scheduled every 15 minutes) does.

Accessibility and performance budget: one `<h1>` per page, labelled controls, visible focus, 44px touch
targets, images with `width`/`height` + `alt`, LCP image `fetchpriority="high"` and not lazy,
everything else `loading="lazy"`, no layout shift from fonts or images, no render-blocking third-party
scripts (the tracking snippets are injected after `load`).

## 9. Integrations

- **Toshiko CRM** (`App\Services\Crm\ToshikoCrmClient`, port of the Python client in `/toshiko_crm`):
  `POST /api/login` → bearer token (cached), re-login once on 401, failures may come back as HTTP 200
  with `status_code ≥ 400` in the body. `createOrder(phone, name, address, source)` →
  `POST /api/ords/create` body `{PhoneNumber, CustomerName, Address, Source}`. Orders, leads and quote
  requests are pushed by queued jobs with retry/backoff; every attempt is written to `crm_sync_logs`.
  Disabled unless `CRM_ENABLED=true`.
- **Tracking**: GTM / GA4 / Meta Pixel / TikTok Pixel IDs from settings; e-commerce events through
  `Shop.track()` (`view_item`, `add_to_cart`, `begin_checkout`, `purchase`, `generate_lead`).
- **Mail**: order confirmation (customer, when an email was given) and new-order / new-lead /
  new-quote notifications (admin address from settings), queued.

## 10. Testing & workflow rules

- PHPUnit feature tests per module in `tests/Feature/<Module>/`, unit tests in `tests/Unit/<Module>/`.
  `Tests\TestCase` disables Vite; strict models come from `AppServiceProvider`. Helpers:
  `actingAsCustomer(?Customer)` (guard `customer`), `actingAsAdmin(?User)` (guard `web`, role admin).
  Tests use in-memory SQLite and run with `CRM_ENABLED=false`.
- Run your own tests with `php artisan test tests/Feature/<Module>`; the whole suite must stay green.
- When several people/agents work in the tree at once: do not touch `database/database.sqlite`
  (use `DB_DATABASE=/some/private/file.sqlite`), do not run `npm run build`, `composer require`,
  `git add/commit/checkout/stash/reset`; only edit files your module owns (below) — if a shared file
  must change, make the smallest additive change and say so in your report.
- Format PHP with `vendor/bin/pint <your files>`.

## 11. Module ownership

| Module | Owns |
| --- | --- |
| kernel | `app/Models`, `app/Enums`, `app/Events`, `app/Support`, `app/Contracts`, `app/Http/Middleware` (except perf's two), `app/Http/Controllers/Catalog/SlugController.php`, `config/kernel.php`, `tests/TestCase.php`, `app/Services/Catalog/Pricing*`, `app/Services/Rental/RentalCalculator*`, `database/migrations`, `database/factories`, `config/site.php`, `config/payment.php`, `config/crm.php`, `config/vn_provinces.php`, `routes/web.php`, `bootstrap/app.php`, `app/Providers`, `resources/views/{layouts,components,errors}`, `resources/views/styleguide.blade.php`, `app/View`, `resources/css`, `resources/js/{app,shop}.js`, `resources/js/components`, `vite.config.js`, `public/images`, `public/favicon.svg`, the `/__styleguide` route at the end of `routes/web/perf.php`, `tests/*/Design` |
| catalog | `routes/web/catalog.php`, `app/Http/Controllers/Catalog`, `app/Services/Catalog` (except Pricing), `resources/views/catalog`, `resources/js/modules/catalog.js`, `tests/*/Catalog` |
| sales | `routes/web/cart.php`, `app/Http/Controllers/Sales`, `app/Services/Sales`, `app/Mail`, `app/Listeners/Sales`, `resources/views/{sales,mail}`, `resources/js/modules/sales.js`, `tests/*/Sales` |
| payment | `routes/web/payment.php`, `app/Http/Controllers/Payment`, `app/Services/Payment`, `resources/views/payment`, `tests/*/Payment` |
| b2b | `routes/web/b2b.php`, `app/Http/Controllers/B2b`, `app/Services/B2b`, `app/Listeners/B2b`, `resources/views/b2b`, `tests/*/B2b` |
| content | `routes/web/content.php`, `app/Http/Controllers/Content`, `app/Services/Content`, `app/Console/Commands/Content`, `resources/views/content`, `tests/*/Content` |
| crm | `app/Services/Crm`, `app/Jobs/Crm`, `app/Listeners/Crm`, `tests/*/Crm` |
| account | `routes/web/account.php`, `app/Http/Controllers/Account`, `resources/views/account`, `tests/*/Account` |
| seo | `routes/web/seo.php`, `app/Http/Controllers/Seo`, `app/Services/Seo`, `resources/views/seo`, `tests/*/Seo` |
| perf | `routes/web/perf.php`, `app/Http/Middleware/{PageCache,SecurityHeaders}.php`, `app/Http/Controllers/Perf`, `app/Services/Perf`, `tests/*/Perf`, `deploy/` |
| admin | `app/Filament`, `app/Providers/Filament`, `resources/views/filament`, `tests/*/Admin` |
| seed | `database/seeders`, `app/Console/Commands/Toshiko`, `database/seeders/data`, `tests/*/Seed` |

## 12. Endpoint contracts

Route-model binding uses slugs for public URLs (`{product:slug}`, `{order:code}`, `{store:slug}`). JSON is returned when the request `expectsJson()`; plain form posts redirect.

**Cart (sales)**
- `POST /gio-hang/them` (`cart.add`): `product_id` (required), `variant_id?`, `quantity` (1–20, default 1), `mode` (`sale`|`rental`, default `sale`), `rental_plan_id` + `rental_duration` (required for rental), `rental_start_date?` (Y-m-d, default tomorrow), `buy_now` (0|1). JSON 200 `{ok: true, message, cart: {count, total, total_text}}`, 422 `{ok: false, message, errors}`. HTML: redirect to `/gio-hang`, or `/thanh-toan` when `buy_now=1`.
- `PATCH /gio-hang/{line}` (`quantity`, `rental_duration?`), `DELETE /gio-hang/{line}`, `POST /gio-hang/ma-giam-gia` (`code`), `DELETE /gio-hang/ma-giam-gia`: same JSON envelope plus `totals`. A plain form post of the two coupon endpoints with `return_to=checkout` (the coupon box of the checkout page, which posts the whole checkout form) redirects to `/thanh-toan` instead of `/gio-hang`, with the other posted fields as old input and a refused code as the error of `code`.
- `GET /gio-hang/tom-tat` (`cart.summary`): `{count, total, total_text}`, `Cache-Control: no-store`.

**Leads (content)**: `POST /yeu-cau-goi-lai` (`leads.callback`): `phone` (required), `name?`, `message?`, `product_id?`, `source?` (≤ 50 chars, e.g. `product-page`, `home`, `post`), `page_url?`, `website` (honeypot, must stay empty). 200 `{ok: true, message}`, 422 `{ok: false, message, errors}`, 429 when throttled.

**Checkout (sales)**: `POST /thanh-toan` also carries `expected_total`, the order total (`grand_total`) the page
showed. It is never used as a price: when the total computed at placement differs (a flash-sale quota that ran
out, a price edit), no order is placed and the checkout page is shown again with the new total.

**Search (catalog)**: `GET /search/goi-y?q=` → `{query, products: [{name, url, image, price_text}], categories: [{name, url}]}` (≤ 6 products, ≤ 4 categories).

**Compare (catalog)**: `POST /so-sanh/them` `{product_id}` → `{ok, message, count, ids, replaced}`; `POST /so-sanh/xoa` `{product_id}`; `POST /so-sanh/xoa-tat-ca`; `GET /so-sanh/trang-thai` → `{count, ids}` (no-store).

**Reviews, questions, views (catalog)**: `POST /san-pham/{product:slug}/danh-gia` (`rating` 1–5, `author_name`, `phone`, `email?`, `content` ≥ 15 chars, `images[]` ≤ 3) → `{ok, message}`; `POST /san-pham/{product:slug}/hoi-dap` (`author_name`, `phone`, `email?`, `content` ≥ 10 chars, `parent_id?`) → `{ok, message}`; `POST /san-pham/{product:slug}/luot-xem` → 204.

**Quote (b2b)**: `GET /bao-gia?product={slug}&need={QuoteNeed}&category={slug}` pre-selects the form. **Instalment (payment)**: `GET /tra-gop/{product:slug}`.

**Payment start (payment)**: `POST /don-hang/{order:code}/thanh-toan` (`payment.start`): `gateway` (code), `t?` (order access token; not needed for the owner or the placing session), `purpose?`.

**Account status (account)**: `GET /tai-khoan/trang-thai` → `{authenticated, name}` (no-store).

**Catch-all dispatch (catalog)**: `App\Http\Controllers\Catalog\SlugController` resolves `/{slug}` and `/{slug}/{child}` and delegates to `CategoryController::show(Request, Category $category, string $mode)` (`sale`|`rental`; `$category` may be a child), `ProductController::show(Request, Product $product, string $mode)` and `App\Http\Controllers\Content\PageController::show(Request, Page $page)`. The delegates are called through the container with the named arguments `request`, `category` / `product` / `page` and `mode` (keep those parameter names; further type-hinted dependencies are injected). In rental mode the dispatcher only reaches `ProductController` for a product that has a `rental_url`; a product that cannot be rented is redirected (301) from `/{rental_slug}/{product}` to its sale URL, and a product requested under another root is redirected (301) to its canonical URL with the query string kept. Child categories exist in sale mode only.
