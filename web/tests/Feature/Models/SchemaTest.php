<?php

namespace Tests\Feature\Models;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

class SchemaTest extends ModelTestCase
{
    private const DOMAIN_TABLES = [
        // catalog
        'brands', 'categories', 'filter_groups', 'filter_options', 'filter_option_product', 'products',
        'category_product', 'product_images', 'product_variants', 'product_specs', 'product_faqs', 'product_compatibilities',
        'rental_plans', 'reviews', 'product_questions', 'flash_sales', 'flash_sale_items', 'coupons',
        // customers & sales
        'customers', 'customer_addresses', 'customer_password_reset_tokens', 'orders', 'order_items',
        'order_status_histories', 'payments', 'installment_plans', 'rental_contracts', 'quote_requests',
        'leads', 'crm_sync_logs',
        // content
        'post_categories', 'posts', 'pages', 'stores', 'banners', 'redirects',
        // settings & framework
        'settings', 'users', 'password_reset_tokens', 'sessions', 'cache', 'jobs', 'failed_jobs',
    ];

    public function test_migrations_create_every_table_of_the_contract(): void
    {
        foreach (self::DOMAIN_TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "Table [{$table}] is missing.");
        }
    }

    public function test_migrations_roll_back_and_run_again_from_scratch(): void
    {
        Artisan::call('migrate:rollback', ['--force' => true]);

        $this->assertFalse(Schema::hasTable('products'));
        $this->assertFalse(Schema::hasTable('orders'));
        $this->assertFalse(Schema::hasTable('settings'));
        $this->assertFalse(Schema::hasTable('users'));

        Artisan::call('migrate', ['--force' => true]);

        foreach (self::DOMAIN_TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "Table [{$table}] is missing after re-running the migrations.");
        }
    }

    public function test_users_table_has_role_and_is_active(): void
    {
        $this->assertTrue(Schema::hasColumns('users', ['role', 'is_active']));
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function contractColumnsProvider(): array
    {
        $attribution = ['source', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'gclid', 'fbclid', 'referrer', 'landing_page', 'ip', 'user_agent'];
        $crm = ['crm_order_id', 'crm_synced_at', 'crm_sync_error', 'crm_sync_attempts'];

        return [
            'brands' => ['brands', ['name', 'slug', 'logo_path', 'description', 'is_active', 'sort_order']],
            'categories' => ['categories', [
                'parent_id', 'name', 'slug', 'nav_group', 'short_description', 'content', 'image_path', 'icon', 'banner_path',
                'faqs', 'meta_title', 'meta_description', 'rental_slug', 'rental_name', 'rental_short_description',
                'rental_content', 'rental_faqs', 'rental_meta_title', 'rental_meta_description', 'free_shipping',
                'show_in_menu', 'is_featured', 'is_active', 'sort_order',
            ]],
            'filter_groups' => ['filter_groups', ['category_id', 'name', 'code', 'sort_order', 'is_active']],
            'filter_options' => ['filter_options', ['filter_group_id', 'name', 'slug', 'sort_order']],
            'filter_option_product' => ['filter_option_product', ['filter_option_id', 'product_id']],
            'category_product' => ['category_product', ['category_id', 'product_id']],
            'products' => ['products', [
                'category_id', 'brand_id', 'name', 'slug', 'sku', 'model', 'short_description', 'description', 'highlights',
                'promotions', 'price', 'list_price', 'price_on_request', 'allows_sale', 'allows_rental',
                'installment_available', 'stock_status', 'stock_qty', 'warranty_text', 'video_url', 'sold_count',
                'view_count', 'rating_avg', 'rating_count', 'is_active', 'is_featured', 'is_hot_sale', 'is_demo',
                'rental_summary', 'rental_terms', 'meta_title', 'meta_description', 'rental_meta_title',
                'rental_meta_description', 'search_text', 'weight_kg', 'published_at', 'source_url',
            ]],
            'product_images' => ['product_images', ['product_id', 'path', 'alt', 'sort_order', 'is_primary']],
            'product_variants' => ['product_variants', ['product_id', 'name', 'sku', 'price', 'list_price', 'stock_qty', 'is_default', 'is_active', 'sort_order']],
            'product_specs' => ['product_specs', ['product_id', 'group_name', 'label', 'value', 'sort_order']],
            'product_faqs' => ['product_faqs', ['product_id', 'question', 'answer', 'sort_order']],
            'product_compatibilities' => ['product_compatibilities', ['product_id', 'compatible_product_id']],
            'rental_plans' => ['rental_plans', ['product_id', 'name', 'unit', 'price_per_unit', 'min_duration', 'max_duration', 'deposit_amount', 'delivery_fee', 'includes', 'is_active', 'sort_order']],
            'reviews' => ['reviews', ['product_id', 'customer_id', 'author_name', 'phone', 'email', 'rating', 'content', 'images', 'is_approved', 'is_verified_purchase', 'admin_reply', 'replied_at']],
            'product_questions' => ['product_questions', ['product_id', 'parent_id', 'customer_id', 'author_name', 'phone', 'email', 'content', 'is_approved', 'is_staff']],
            'flash_sales' => ['flash_sales', ['name', 'starts_at', 'ends_at', 'is_active']],
            'flash_sale_items' => ['flash_sale_items', ['flash_sale_id', 'product_id', 'sale_price', 'quantity_limit', 'sold_count']],
            'coupons' => ['coupons', ['code', 'description', 'type', 'value', 'max_discount', 'min_order_amount', 'usage_limit', 'used_count', 'starts_at', 'ends_at', 'scope', 'scope_ids', 'is_active']],
            'customers' => ['customers', ['name', 'phone', 'email', 'password', 'company_name', 'tax_code', 'is_active', 'last_login_at', 'remember_token']],
            'customer_addresses' => ['customer_addresses', ['customer_id', 'recipient_name', 'phone', 'province_code', 'ward', 'address_line', 'is_default']],
            'customer_password_reset_tokens' => ['customer_password_reset_tokens', ['email', 'token', 'created_at']],
            'orders' => ['orders', [
                'code', 'access_token', 'customer_id', 'status', 'payment_status', 'payment_method', 'payment_option',
                'customer_name', 'customer_phone', 'customer_email', 'province_code', 'province_name', 'ward', 'address_line',
                'note', 'wants_vat_invoice', 'company_name', 'company_tax_code', 'company_address', 'subtotal',
                'rental_total', 'discount_total', 'shipping_fee', 'deposit_total', 'grand_total', 'amount_due_now',
                'paid_total', 'coupon_code', 'installment', ...$attribution, ...$crm, 'placed_at', 'confirmed_at',
                'completed_at', 'cancelled_at', 'cancel_reason', 'reservations_released_at',
            ]],
            'order_items' => ['order_items', [
                'order_id', 'product_id', 'variant_id', 'stock_source', 'flash_sale_item_id', 'product_name', 'variant_name', 'sku', 'image_path', 'line_type',
                'unit_price', 'quantity', 'line_total', 'rental_plan_id', 'rental_unit', 'rental_duration',
                'rental_start_date', 'rental_end_date', 'rental_deposit', 'meta',
            ]],
            'order_status_histories' => ['order_status_histories', ['order_id', 'from_status', 'to_status', 'note', 'user_id', 'created_at']],
            'payments' => ['payments', ['order_id', 'gateway', 'purpose', 'amount', 'status', 'txn_ref', 'gateway_txn_id', 'bank_code', 'pay_url', 'request_payload', 'response_payload', 'ipn_payload', 'failure_reason', 'paid_at', 'expires_at']],
            'installment_plans' => ['installment_plans', ['provider', 'type', 'tenor_months', 'interest_rate_percent', 'fee_percent', 'min_amount', 'max_amount', 'min_down_payment_percent', 'is_active', 'sort_order']],
            'rental_contracts' => ['rental_contracts', ['code', 'order_id', 'order_item_id', 'customer_id', 'product_id', 'quantity', 'unit', 'price_per_unit', 'start_date', 'end_date', 'deposit_amount', 'deposit_status', 'status', 'next_billing_date', 'returned_at', 'note']],
            'quote_requests' => ['quote_requests', [
                'code', 'customer_name', 'phone', 'email', 'company_name', 'tax_code', 'province_code', 'need', 'product_id',
                'quantity', 'rental_duration', 'message', 'status', 'quoted_amount', 'assigned_user_id', 'internal_note',
                ...$attribution, ...$crm,
            ]],
            'leads' => ['leads', ['type', 'name', 'phone', 'email', 'message', 'product_id', 'page_url', 'status', ...$attribution, ...$crm]],
            'crm_sync_logs' => ['crm_sync_logs', ['syncable_type', 'syncable_id', 'action', 'request', 'response', 'http_status', 'success', 'error', 'created_at']],
            'post_categories' => ['post_categories', ['name', 'slug', 'description', 'meta_title', 'meta_description', 'sort_order', 'is_active']],
            'posts' => ['posts', ['post_category_id', 'title', 'slug', 'excerpt', 'content', 'image_path', 'author_name', 'faqs', 'is_published', 'published_at', 'view_count', 'meta_title', 'meta_description', 'source_url']],
            'pages' => ['pages', ['title', 'slug', 'content', 'footer_group', 'meta_title', 'meta_description', 'is_active', 'sort_order']],
            'stores' => ['stores', ['name', 'slug', 'type', 'region', 'province_code', 'address', 'phone', 'opening_hours', 'latitude', 'longitude', 'map_url', 'image_path', 'description', 'is_active', 'sort_order']],
            'banners' => ['banners', ['placement', 'title', 'subtitle', 'image_path', 'mobile_image_path', 'link_url', 'category_id', 'starts_at', 'ends_at', 'is_active', 'sort_order']],
            'redirects' => ['redirects', ['from_path', 'to_url', 'status_code', 'hits', 'is_active']],
            'settings' => ['settings', ['key', 'value', 'is_encrypted']],
        ];
    }

    /**
     * @param  list<string>  $columns
     */
    #[DataProvider('contractColumnsProvider')]
    public function test_table_has_the_columns_of_the_contract(string $table, array $columns): void
    {
        $actual = Schema::getColumnListing($table);

        $this->assertSame([], array_values(array_diff($columns, $actual)), "Columns missing from [{$table}].");
    }

    public function test_tables_have_timestamps_except_the_documented_ones(): void
    {
        $createdAtOnly = ['order_status_histories', 'crm_sync_logs', 'customer_password_reset_tokens'];
        $pivots = ['filter_option_product', 'product_compatibilities', 'category_product'];
        $framework = ['users', 'password_reset_tokens', 'sessions', 'cache', 'jobs', 'failed_jobs'];

        foreach (array_diff(self::DOMAIN_TABLES, $createdAtOnly, $pivots, $framework) as $table) {
            $this->assertTrue(Schema::hasColumns($table, ['id', 'created_at', 'updated_at']), "[{$table}] needs id + timestamps.");
        }

        foreach ($createdAtOnly as $table) {
            $this->assertTrue(Schema::hasColumn($table, 'created_at'));
            $this->assertFalse(Schema::hasColumn($table, 'updated_at'), "[{$table}] is append-only: no updated_at.");
        }
    }

    public function test_every_foreign_key_column_leads_an_index(): void
    {
        $foreignKeys = 0;

        foreach (self::DOMAIN_TABLES as $table) {
            $indexes = Schema::getIndexes($table);

            foreach (Schema::getForeignKeys($table) as $foreignKey) {
                $foreignKeys++;
                $column = $foreignKey['columns'][0];

                $covered = collect($indexes)->contains(fn (array $index): bool => ($index['columns'][0] ?? null) === $column);

                $this->assertTrue($covered, "Foreign key [{$table}.{$column}] is not the leading column of any index.");
            }
        }

        $this->assertGreaterThanOrEqual(41, $foreignKeys);
    }

    public function test_identifier_names_fit_mysql_limit_of_64_characters(): void
    {
        foreach (self::DOMAIN_TABLES as $table) {
            foreach (Schema::getIndexes($table) as $index) {
                $this->assertLessThanOrEqual(64, strlen($index['name']), "Index name [{$index['name']}] is too long for MySQL.");
            }

            foreach (Schema::getForeignKeys($table) as $foreignKey) {
                // Laravel's default constraint name, which is what MySQL will receive.
                $name = $table.'_'.implode('_', $foreignKey['columns']).'_foreign';

                $this->assertLessThanOrEqual(64, strlen($name), "Foreign key name [{$name}] is too long for MySQL.");
            }
        }
    }

    /**
     * @return array<string, array{0: string, 1: list<string>, 2?: bool}>
     */
    public static function namedIndexProvider(): array
    {
        return [
            'products (category_id, is_active)' => ['products', ['category_id', 'is_active']],
            'products (is_active, is_featured)' => ['products', ['is_active', 'is_featured']],
            'products (is_active, is_hot_sale)' => ['products', ['is_active', 'is_hot_sale']],
            'products price' => ['products', ['price']],
            'orders customer_phone' => ['orders', ['customer_phone']],
            'orders (status, placed_at)' => ['orders', ['status', 'placed_at']],
            'products slug unique' => ['products', ['slug'], true],
            'products sku unique' => ['products', ['sku'], true],
            'categories slug unique' => ['categories', ['slug'], true],
            'categories rental_slug unique' => ['categories', ['rental_slug'], true],
            'brands slug unique' => ['brands', ['slug'], true],
            'posts slug unique' => ['posts', ['slug'], true],
            'post_categories slug unique' => ['post_categories', ['slug'], true],
            'pages slug unique' => ['pages', ['slug'], true],
            'stores slug unique' => ['stores', ['slug'], true],
            'filter_groups code unique per category' => ['filter_groups', ['category_id', 'code'], true],
            'filter_options slug unique per group' => ['filter_options', ['filter_group_id', 'slug'], true],
            'flash_sale_items unique per sale and product' => ['flash_sale_items', ['flash_sale_id', 'product_id'], true],
            'coupons code unique' => ['coupons', ['code'], true],
            'customers phone unique' => ['customers', ['phone'], true],
            'customers email unique' => ['customers', ['email'], true],
            'orders code unique' => ['orders', ['code'], true],
            'payments txn_ref unique' => ['payments', ['txn_ref'], true],
            'rental_contracts code unique' => ['rental_contracts', ['code'], true],
            'quote_requests code unique' => ['quote_requests', ['code'], true],
            'redirects from_path unique' => ['redirects', ['from_path'], true],
            'settings key unique' => ['settings', ['key'], true],
            'filter_option_product composite primary key' => ['filter_option_product', ['filter_option_id', 'product_id'], true],
            'product_compatibilities composite primary key' => ['product_compatibilities', ['product_id', 'compatible_product_id'], true],
            'category_product composite primary key' => ['category_product', ['category_id', 'product_id'], true],
            'category_product product_id' => ['category_product', ['product_id']],
        ];
    }

    /**
     * @param  list<string>  $columns
     */
    #[DataProvider('namedIndexProvider')]
    public function test_contract_indexes_exist(string $table, array $columns, bool $unique = false): void
    {
        $match = collect(Schema::getIndexes($table))->first(
            fn (array $index): bool => $index['columns'] === $columns && (! $unique || $index['unique']),
        );

        $this->assertNotNull($match, sprintf('Missing %sindex on %s(%s).', $unique ? 'unique ' : '', $table, implode(', ', $columns)));
    }

    public function test_foreign_keys_use_the_delete_rules_of_the_contract(): void
    {
        $rule = function (string $table, string $column): ?string {
            $foreignKey = collect(Schema::getForeignKeys($table))->first(fn (array $fk): bool => $fk['columns'] === [$column]);

            return $foreignKey === null ? null : strtolower($foreignKey['on_delete']);
        };

        $this->assertSame('restrict', $rule('products', 'category_id'));
        $this->assertSame('set null', $rule('products', 'brand_id'));
        $this->assertSame('set null', $rule('categories', 'parent_id'));
        $this->assertSame('cascade', $rule('filter_groups', 'category_id'));
        $this->assertSame('cascade', $rule('category_product', 'category_id'));
        $this->assertSame('cascade', $rule('category_product', 'product_id'));
        $this->assertSame('cascade', $rule('product_images', 'product_id'));
        $this->assertSame('cascade', $rule('rental_plans', 'product_id'));
        $this->assertSame('set null', $rule('reviews', 'customer_id'));
        $this->assertSame('set null', $rule('product_questions', 'customer_id'));
        $this->assertSame('cascade', $rule('product_questions', 'parent_id'));
        $this->assertSame('set null', $rule('orders', 'customer_id'));
        $this->assertSame('cascade', $rule('order_items', 'order_id'));
        $this->assertSame('set null', $rule('order_items', 'product_id'));
        $this->assertSame('set null', $rule('order_items', 'variant_id'));
        $this->assertSame('set null', $rule('order_items', 'rental_plan_id'));
        $this->assertSame('set null', $rule('order_items', 'flash_sale_item_id'));
        $this->assertSame('set null', $rule('order_status_histories', 'user_id'));
        $this->assertSame('cascade', $rule('payments', 'order_id'));
        $this->assertSame('cascade', $rule('rental_contracts', 'order_item_id'));
        $this->assertSame('set null', $rule('quote_requests', 'assigned_user_id'));
        $this->assertSame('set null', $rule('leads', 'product_id'));
        $this->assertSame('set null', $rule('posts', 'post_category_id'));
        $this->assertSame('set null', $rule('banners', 'category_id'));
    }
}
