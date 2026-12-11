<?php

/*
|--------------------------------------------------------------------------
| Cấu hình cửa hàng
|--------------------------------------------------------------------------
|
| "defaults" is the fallback of App\Support\Settings: Settings::get('site.name')
| returns the row of the `settings` table when one exists, else the value
| below. Everything under "defaults" can therefore be changed in the admin
| panel without a deploy; the other keys of this file are code-level settings.
|
*/

return [

    'defaults' => [

        'site' => [
            'name' => env('SITE_NAME', 'Toshiko'),
            'tagline' => env('SITE_TAGLINE', 'Thiết bị chăm sóc sức khỏe và thiết bị công nghiệp chính hãng'),
            'legal_name' => 'CÔNG TY TNHH ĐẦU TƯ VÀ THƯƠNG MẠI DỊCH VỤ NHÂN HÒA',
            'tax_code' => '0111271439',
            'address' => '745-747 Quang Trung, phường Kiến Hưng, Hà Nội',
            'hotline_sales' => env('SITE_HOTLINE_SALES', '0981 580 000'),
            'hotline_warranty' => env('SITE_HOTLINE_WARRANTY', '0916 150 000'),
            'email' => env('SITE_EMAIL'),
            'opening_hours' => '08:00 – 22:00',
            'zalo_url' => env('SITE_ZALO_URL', 'https://zalo.me/30490392610391947'),
            'facebook_url' => env('SITE_FACEBOOK_URL', 'https://www.facebook.com/vn.toshiko/'),
            'youtube_url' => env('SITE_YOUTUBE_URL', 'https://www.youtube.com/c/ToshikoVi%E1%BB%87tNam'),
            'tiktok_url' => env('SITE_TIKTOK_URL', 'https://www.tiktok.com/@toshiko.vn'),
            'messenger_url' => env('SITE_MESSENGER_URL', 'https://m.me/vn.toshiko'),
            // Paths on the public disk, or "/..." for a file under public/ (see ImageUrl).
            'logo_path' => null,
            'og_image_path' => null,
            'founding_year' => 2014,
            // Thin bar above the header; hidden when the text is empty.
            'promo_bar_text' => 'Miễn phí giao hàng và lắp đặt toàn quốc · Trả góp 0% · Bảo hành tại nhà',
            'promo_bar_url' => null,
        ],

        'seo' => [
            // Appended to page titles as " | {suffix}"; null = site.name.
            'title_suffix' => null,
            'default_description' => 'Toshiko – ghế massage, máy chạy bộ, xe đạp tập, phòng xông hơi, máy làm đá, xe nâng điện và pin xe nâng chính hãng. Bán và cho thuê, trả góp 0%, giao hàng lắp đặt toàn quốc.',
            'google_site_verification' => env('GOOGLE_SITE_VERIFICATION'),
            // false sends "noindex" on every page (staging / preview copies).
            'index_site' => (bool) env('SEO_INDEX_SITE', true),
        ],

        'tracking' => [
            'gtm_id' => env('TRACKING_GTM_ID'),
            'ga4_id' => env('TRACKING_GA4_ID'),
            'meta_pixel_id' => env('TRACKING_META_PIXEL_ID'),
            'tiktok_pixel_id' => env('TRACKING_TIKTOK_PIXEL_ID'),
            'head_html' => null,
            'body_html' => null,
        ],

        'shipping' => [
            // Order subtotal (VND) from which shipping is free; 0 = no threshold rule.
            'free_threshold' => 0,
            // Fee (VND) charged when the order does not ship free.
            'flat_fee' => 0,
            'note' => 'Miễn phí giao hàng và lắp đặt toàn quốc với ghế massage, máy chạy bộ, xe đạp tập. Thiết bị công nghiệp: phí vận chuyển được báo khi xác nhận đơn.',
        ],

        'checkout' => [
            'deposit_enabled' => true,
            // Deposit = max(percent of the sale amount, a floor decided by the checkout); see ARCHITECTURE §6.
            'deposit_percent' => 20,
            // Smallest order (VND) that may be paid by deposit.
            'deposit_min_order' => 10_000_000,
            'order_notify_email' => env('ORDER_NOTIFY_EMAIL'),
            'lead_notify_email' => env('LEAD_NOTIFY_EMAIL'),
        ],

        // Account shown on the bank-transfer page and encoded in the VietQR.
        'bank' => [
            'name' => env('BANK_NAME', 'Vietcombank'),
            'bin' => env('BANK_BIN', '970436'),
            'account_number' => env('BANK_ACCOUNT_NUMBER', '1062266999'),
            'account_name' => env('BANK_ACCOUNT_NAME', 'CONG TY TNHH DAU TU VA TMDV NHAN HOA'),
        ],

        'policy' => [
            'return_days' => 15,
            'free_shipping' => true,
        ],

        // Values of the structured data (JSON-LD) of a sale offer: shipping and return policy
        // ("Lỗi 1 đổi 1 trong vòng 15 ngày": policy.return_days days, exchange). Must match the policy pages.
        'schema' => [
            // by_mail | in_store | at_kiosk
            'return_method' => 'by_mail',
            // free | customer_pays | original_shipping
            'return_fees' => 'free',
            // exchange | full | store_credit
            'refund_type' => 'exchange',
            // Working days from order to dispatch, and from dispatch to delivery.
            'handling_days_min' => 0,
            'handling_days_max' => 2,
            'transit_days_min' => 1,
            'transit_days_max' => 5,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Reserved root slugs
    |--------------------------------------------------------------------------
    |
    | Every first path segment used by a route or a public directory. A root
    | category, rental landing or CMS page may not take one of these slugs
    | (App\Support\Routing\SlugResolver, admin forms).
    |
    */

    'reserved_slugs' => [
        'search', 'so-sanh', 'gio-hang', 'thanh-toan', 'don-hang', 'tra-cuu-don-hang', 'payment', 'webhooks',
        'tra-gop', 'bao-gia', 'chon-pin-xe-nang', 'tin-tuc', 'cua-hang', 'lien-he', 'yeu-cau-goi-lai',
        'tai-khoan', 'san-pham', 'sitemap', 'sitemap.xml', 'robots.txt', 'llms.txt', 'feed', 'img',
        'backend', 'storage', 'build', 'up', 'livewire', 'filament', 'api', 'css', 'js', 'fonts', 'images',
        'vendor', 'favicon.ico', 'favicon.svg', '__styleguide',
    ],

    /*
    | Seeding (database/seeders). Read here, never with env() inside a seeder: after
    | `config:cache` env() no longer sees .env, so SEED_DEMO=false and ADMIN_* would be ignored.
    */
    'seed' => [
        'demo' => filter_var(env('SEED_DEMO', true), FILTER_VALIDATE_BOOLEAN),
        'admin_email' => env('ADMIN_EMAIL'),
        'admin_password' => env('ADMIN_PASSWORD'),
        // Rewritten copy (JSON overlays per product / post / page) that replaces the text of
        // the toshiko.vn snapshot; require_rewrite makes seeding fail when an item has none.
        'rewrite_path' => env('SEED_REWRITE_PATH', database_path('seeders/data/rewrite')),
        'require_rewrite' => filter_var(env('SEED_REQUIRE_REWRITE', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'admin' => [
        // First path segment of the Filament panel. Keep it in reserved_slugs when changed.
        'path' => env('ADMIN_PATH', 'backend'),
    ],

];
