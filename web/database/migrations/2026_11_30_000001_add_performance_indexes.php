<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 | Indexes for the queries implied by docs/ARCHITECTURE.md (module perf).
 |
 | Reviewed and already covered by the create migrations (nothing added):
 | - order lookup by code + phone: `orders.code` is unique, the phone is then compared on one row;
 | - payments by txn_ref: `payments.txn_ref` unique; by gateway id: `gateway_txn_id` index;
 | - redirects by path: `redirects.from_path` unique (ApplyRedirects also caches the whole map);
 | - posts by published_at: `posts (is_published, published_at)`;
 | - product filters: `filter_option_product` primary key (filter_option_id, product_id) serves the
 |   EXISTS sub-query per selected option, its `product_id` index the reverse direction;
 | - extra listing categories: `category_product` primary key (category_id, product_id);
 | - card data: `product_images (product_id, is_primary, sort_order)`, `rental_plans (product_id,
 |   is_active, price_per_unit)`, `flash_sale_items.product_id`, `flash_sales (is_active, starts_at, ends_at)`;
 | - reviews / questions per product: `(product_id, is_approved)`.
 |
 | Deliberately not indexed:
 | - sort by discount: (list_price - price) / list_price is an expression; a B-tree index cannot serve
 |   it without a stored generated column, and the per-category result sets are small;
 | - search: `search_text LIKE '%word%'` cannot use a B-tree index and FULLTEXT is MySQL-only
 |   (the contract forbids database-specific SQL); the catalogue is a few thousand rows.
 |
 | Every index below is additive (no column changes), so the migration is safe to run online on
 | MySQL 8 (InnoDB builds secondary indexes in place without blocking reads or writes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // "Xem nhiều" sort, popular rails and `page-cache:warm` (50 most viewed active products):
            // WHERE is_active = 1 ORDER BY view_count DESC LIMIT n reads the index backwards, no filesort.
            $table->index(['is_active', 'view_count'], 'products_active_views_index');

            // "Bán chạy" sort / best-seller rails: same shape on sold_count.
            $table->index(['is_active', 'sold_count'], 'products_active_sold_index');

            // "Mới nhất" sort, and the `published_at <= now` half of Product::scopeActive().
            $table->index(['is_active', 'published_at'], 'products_active_published_index');

            // Category listing sorted by price: WHERE category_id IN (root + children) AND is_active = 1
            // ORDER BY price. Extends the existing (category_id, is_active) index, which stays for the FK.
            $table->index(['category_id', 'is_active', 'price'], 'products_category_active_price_index');
        });

        Schema::table('orders', function (Blueprint $table) {
            // Account "Đơn hàng của tôi": WHERE customer_id = ? ORDER BY placed_at DESC (paginated).
            $table->index(['customer_id', 'placed_at'], 'orders_customer_placed_index');
        });

        Schema::table('posts', function (Blueprint $table) {
            // Blog category page /tin-tuc/{category}: WHERE post_category_id = ? AND is_published = 1
            // ORDER BY published_at DESC; the single-column FK index would need a filesort.
            $table->index(['post_category_id', 'is_published', 'published_at'], 'posts_category_published_index');
        });

        Schema::table('failed_jobs', function (Blueprint $table) {
            // `queue:prune-failed` (scheduled daily) deletes WHERE failed_at < ?; the framework index
            // (connection, queue, failed_at) cannot serve a filter on failed_at alone.
            $table->index('failed_at', 'failed_jobs_failed_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('failed_jobs', function (Blueprint $table) {
            $table->dropIndex('failed_jobs_failed_at_index');
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex('posts_category_published_index');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_customer_placed_index');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_category_active_price_index');
            $table->dropIndex('products_active_published_index');
            $table->dropIndex('products_active_sold_index');
            $table->dropIndex('products_active_views_index');
        });
    }
};
