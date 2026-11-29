<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catalog domain (docs/ARCHITECTURE.md §4 "Catalog").
 *
 * Conventions for all four domain migrations: money is unsignedBigInteger (VND),
 * counters are unsignedInteger, enum columns are string(30) validated by App\Enums,
 * business date-times use dateTime (never auto-updating timestamps), every foreign
 * key column is the leading column of an index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('logo_path')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('nav_group', 30)->default('health');
            $table->text('short_description')->nullable();
            $table->longText('content')->nullable();
            $table->string('image_path')->nullable();
            $table->string('icon', 100)->nullable();
            $table->string('banner_path')->nullable();
            $table->json('faqs')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->string('rental_slug')->nullable()->unique();
            $table->string('rental_name')->nullable();
            $table->text('rental_short_description')->nullable();
            $table->longText('rental_content')->nullable();
            $table->json('rental_faqs')->nullable();
            $table->string('rental_meta_title')->nullable();
            $table->string('rental_meta_description', 500)->nullable();
            $table->boolean('free_shipping')->default(true);
            $table->boolean('show_in_menu')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['parent_id', 'sort_order']);
            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('filter_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 100);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // Also serves as the index of the category_id foreign key.
            $table->unique(['category_id', 'code']);
        });

        Schema::create('filter_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('filter_group_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug', 150);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['filter_group_id', 'slug']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('brand_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('sku', 100)->nullable()->unique();
            $table->string('model', 100)->nullable();
            $table->text('short_description')->nullable();
            $table->longText('description')->nullable();
            $table->json('highlights')->nullable();
            $table->json('promotions')->nullable();
            $table->unsignedBigInteger('price')->default(0);
            $table->unsignedBigInteger('list_price')->nullable();
            $table->boolean('price_on_request')->default(false);
            $table->boolean('allows_sale')->default(true);
            $table->boolean('allows_rental')->default(false);
            $table->boolean('installment_available')->default(false);
            $table->string('stock_status', 30)->default('in_stock');
            $table->unsignedInteger('stock_qty')->nullable();
            $table->string('warranty_text')->nullable();
            $table->string('video_url', 500)->nullable();
            $table->unsignedInteger('sold_count')->default(0);
            $table->unsignedInteger('view_count')->default(0);
            $table->decimal('rating_avg', 2, 1)->default(0);
            $table->unsignedInteger('rating_count')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_hot_sale')->default(false);
            $table->boolean('is_demo')->default(false);
            $table->text('rental_summary')->nullable();
            $table->longText('rental_terms')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->string('rental_meta_title')->nullable();
            $table->string('rental_meta_description', 500)->nullable();
            $table->text('search_text');
            $table->decimal('weight_kg', 8, 2)->nullable();
            $table->dateTime('published_at')->nullable();
            $table->string('source_url', 500)->nullable();
            $table->timestamps();

            $table->index(['category_id', 'is_active']);
            $table->index(['is_active', 'is_featured']);
            $table->index(['is_active', 'is_hot_sale']);
            $table->index('price');
        });

        Schema::create('filter_option_product', function (Blueprint $table) {
            $table->foreignId('filter_option_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->index()->constrained()->cascadeOnDelete();

            $table->primary(['filter_option_id', 'product_id']);
        });

        // Extra listing categories of a product, on top of products.category_id.
        Schema::create('category_product', function (Blueprint $table) {
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->index()->constrained()->cascadeOnDelete();

            $table->primary(['category_id', 'product_id']);
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('path', 500);
            $table->string('alt')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->index(['product_id', 'is_primary', 'sort_order']);
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('sku', 100)->nullable()->index();
            $table->unsignedBigInteger('price');
            $table->unsignedBigInteger('list_price')->nullable();
            $table->unsignedInteger('stock_qty')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'sort_order']);
        });

        Schema::create('product_specs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('group_name')->nullable();
            $table->string('label');
            $table->text('value');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'sort_order']);
        });

        Schema::create('product_faqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('question', 500);
            $table->text('answer');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'sort_order']);
        });

        Schema::create('product_compatibilities', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('compatible_product_id')->index()->constrained('products')->cascadeOnDelete();

            $table->primary(['product_id', 'compatible_product_id']);
        });

        Schema::create('rental_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('unit', 30);
            $table->unsignedBigInteger('price_per_unit');
            $table->unsignedInteger('min_duration')->default(1);
            $table->unsignedInteger('max_duration')->nullable();
            $table->unsignedBigInteger('deposit_amount')->default(0);
            $table->unsignedBigInteger('delivery_fee')->nullable();
            $table->text('includes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'is_active', 'price_per_unit']);
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            // The foreign key to customers is added by the customers & sales migration.
            $table->unsignedBigInteger('customer_id')->nullable()->index();
            $table->string('author_name');
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->unsignedTinyInteger('rating');
            $table->text('content');
            $table->json('images')->nullable();
            $table->boolean('is_approved')->default(false);
            $table->boolean('is_verified_purchase')->default(false);
            $table->text('admin_reply')->nullable();
            $table->dateTime('replied_at')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'is_approved']);
        });

        Schema::create('product_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->index()->constrained('product_questions')->cascadeOnDelete();
            // The foreign key to customers is added by the customers & sales migration.
            $table->unsignedBigInteger('customer_id')->nullable()->index();
            $table->string('author_name');
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->text('content');
            $table->boolean('is_approved')->default(false);
            $table->boolean('is_staff')->default(false);
            $table->timestamps();

            $table->index(['product_id', 'is_approved']);
        });

        Schema::create('flash_sales', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'starts_at', 'ends_at']);
        });

        Schema::create('flash_sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flash_sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->index()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('sale_price');
            $table->unsignedInteger('quantity_limit')->nullable();
            $table->unsignedInteger('sold_count')->default(0);
            $table->timestamps();

            $table->unique(['flash_sale_id', 'product_id']);
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('description')->nullable();
            $table->string('type', 30);
            $table->unsignedBigInteger('value');
            $table->unsignedBigInteger('max_discount')->nullable();
            $table->unsignedBigInteger('min_order_amount')->default(0);
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->string('scope', 30)->default('all');
            $table->json('scope_ids')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('flash_sale_items');
        Schema::dropIfExists('flash_sales');
        Schema::dropIfExists('product_questions');
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('rental_plans');
        Schema::dropIfExists('product_compatibilities');
        Schema::dropIfExists('product_faqs');
        Schema::dropIfExists('product_specs');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('category_product');
        Schema::dropIfExists('filter_option_product');
        Schema::dropIfExists('products');
        Schema::dropIfExists('filter_options');
        Schema::dropIfExists('filter_groups');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('brands');
    }
};
