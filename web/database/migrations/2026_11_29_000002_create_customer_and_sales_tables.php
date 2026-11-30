<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customers & sales domain (docs/ARCHITECTURE.md §4 "Customers & sales").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 20)->nullable()->unique();
            $table->string('email')->nullable()->unique();
            $table->string('password')->nullable();
            $table->string('company_name')->nullable();
            $table->string('tax_code', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->dateTime('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('customer_password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('recipient_name');
            $table->string('phone', 20);
            $table->string('province_code', 32);
            $table->string('ward')->nullable();
            $table->string('address_line');
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['customer_id', 'is_default']);
        });

        // Reviews and questions were created with the catalog; customers exist only now.
        Schema::table('reviews', function (Blueprint $table) {
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
        });

        Schema::table('product_questions', function (Blueprint $table) {
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('access_token', 64);
            $table->foreignId('customer_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->string('status', 30)->default('pending');
            $table->string('payment_status', 30)->default('unpaid');
            $table->string('payment_method', 30);
            $table->string('payment_option', 30)->default('full');

            // Customer snapshot.
            $table->string('customer_name');
            $table->string('customer_phone', 20);
            $table->string('customer_email')->nullable();
            $table->string('province_code', 32)->nullable();
            $table->string('province_name', 100)->nullable();
            $table->string('ward')->nullable();
            $table->string('address_line')->nullable();
            $table->text('note')->nullable();

            // VAT invoice.
            $table->boolean('wants_vat_invoice')->default(false);
            $table->string('company_name')->nullable();
            $table->string('company_tax_code', 20)->nullable();
            $table->string('company_address', 500)->nullable();

            // Amounts in VND (docs/ARCHITECTURE.md §6).
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('rental_total')->default(0);
            $table->unsignedBigInteger('discount_total')->default(0);
            $table->unsignedBigInteger('shipping_fee')->default(0);
            $table->unsignedBigInteger('deposit_total')->default(0);
            $table->unsignedBigInteger('grand_total')->default(0);
            $table->unsignedBigInteger('amount_due_now')->default(0);
            $table->unsignedBigInteger('paid_total')->default(0);
            $table->string('coupon_code', 50)->nullable();
            $table->json('installment')->nullable();

            $this->attributionColumns($table);
            $this->crmColumns($table);

            // Lifecycle.
            $table->dateTime('placed_at');
            $table->dateTime('confirmed_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            // Set once the stock, flash-sale quota and coupon use taken at placement were given back
            // (App\Services\Sales\OrderReservations), so a cancellation never releases twice.
            $table->dateTime('reservations_released_at')->nullable();
            $table->timestamps();

            $table->index('customer_phone');
            $table->index(['status', 'placed_at']);
            $table->index('placed_at');
            $table->index('coupon_code');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('variant_id')->nullable()->index()->constrained('product_variants')->nullOnDelete();

            // What placement reserved for a sale line, so a cancellation gives back exactly that:
            // the tracked stock it took ("variant" | "product", null = untracked) and the flash-sale
            // item whose quota it counted (null = bought at the normal price).
            $table->string('stock_source', 20)->nullable();
            $table->foreignId('flash_sale_item_id')->nullable()->index()->constrained()->nullOnDelete();

            // Snapshot of what was bought, immune to later catalog edits.
            $table->string('product_name');
            $table->string('variant_name')->nullable();
            $table->string('sku', 100)->nullable();
            $table->string('image_path', 500)->nullable();

            $table->string('line_type', 30)->default('sale');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('line_total');

            // Rental lines only.
            $table->foreignId('rental_plan_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->string('rental_unit', 30)->nullable();
            $table->unsignedInteger('rental_duration')->nullable();
            $table->date('rental_start_date')->nullable();
            $table->date('rental_end_date')->nullable();
            $table->unsignedBigInteger('rental_deposit')->default(0);

            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->index()->constrained()->cascadeOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->text('note')->nullable();
            $table->foreignId('user_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('gateway', 30);
            $table->string('purpose', 30)->default('full');
            $table->unsignedBigInteger('amount');
            $table->string('status', 30)->default('pending');
            $table->string('txn_ref', 64)->unique();
            $table->string('gateway_txn_id', 100)->nullable()->index();
            $table->string('bank_code', 30)->nullable();
            $table->text('pay_url')->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->json('ipn_payload')->nullable();
            $table->string('failure_reason', 500)->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'status']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('installment_plans', function (Blueprint $table) {
            $table->id();
            $table->string('provider');
            $table->string('type', 30);
            $table->unsignedSmallInteger('tenor_months');
            $table->decimal('interest_rate_percent', 5, 2)->default(0);
            $table->decimal('fee_percent', 5, 2)->default(0);
            $table->unsignedBigInteger('min_amount')->default(0);
            $table->unsignedBigInteger('max_amount')->nullable();
            $table->unsignedTinyInteger('min_down_payment_percent')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('rental_contracts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->foreignId('order_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->string('unit', 30);
            $table->unsignedBigInteger('price_per_unit');
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedBigInteger('deposit_amount')->default(0);
            $table->string('deposit_status', 30)->default('pending');
            $table->string('status', 30)->default('pending');
            $table->date('next_billing_date')->nullable();
            $table->dateTime('returned_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['status', 'end_date']);
            $table->index('next_billing_date');
        });

        Schema::create('quote_requests', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('customer_name');
            $table->string('phone', 20)->index();
            $table->string('email')->nullable();
            $table->string('company_name')->nullable();
            $table->string('tax_code', 20)->nullable();
            $table->string('province_code', 32)->nullable();
            $table->string('need', 30);
            $table->foreignId('product_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->string('rental_duration')->nullable();
            $table->text('message')->nullable();
            $table->string('status', 30)->default('new');
            $table->unsignedBigInteger('quoted_amount')->nullable();
            $table->foreignId('assigned_user_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->text('internal_note')->nullable();

            $this->attributionColumns($table);
            $this->crmColumns($table);

            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            $table->string('name')->nullable();
            $table->string('phone', 20)->index();
            $table->string('email')->nullable();
            $table->text('message')->nullable();
            $table->foreignId('product_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->text('page_url')->nullable();
            $table->string('status', 30)->default('new');

            $this->attributionColumns($table);
            $this->crmColumns($table);

            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('crm_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->morphs('syncable');
            $table->string('action', 50);
            $table->json('request')->nullable();
            $table->json('response')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->boolean('success')->default(false);
            $table->text('error')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_sync_logs');
        Schema::dropIfExists('leads');
        Schema::dropIfExists('quote_requests');
        Schema::dropIfExists('rental_contracts');
        Schema::dropIfExists('installment_plans');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_status_histories');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');

        Schema::table('product_questions', function (Blueprint $table) {
            $table->dropForeign(['customer_id']);
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->dropForeign(['customer_id']);
        });

        Schema::dropIfExists('customer_addresses');
        Schema::dropIfExists('customer_password_reset_tokens');
        Schema::dropIfExists('customers');
    }

    /**
     * Marketing attribution captured at submit time (orders, quote requests, leads).
     * Click ids and URLs come straight from the query string, hence the generous types;
     * the models clamp the string(255) ones before saving.
     */
    private function attributionColumns(Blueprint $table): void
    {
        $table->string('source', 50)->default('web');
        $table->string('utm_source')->nullable();
        $table->string('utm_medium')->nullable();
        $table->string('utm_campaign')->nullable();
        $table->string('utm_content')->nullable();
        $table->string('utm_term')->nullable();
        $table->string('gclid')->nullable();
        $table->string('fbclid')->nullable();
        $table->text('referrer')->nullable();
        $table->text('landing_page')->nullable();
        $table->string('ip', 45)->nullable();
        $table->text('user_agent')->nullable();
    }

    /**
     * Toshiko CRM push bookkeeping (orders, quote requests, leads).
     */
    private function crmColumns(Blueprint $table): void
    {
        $table->string('crm_order_id', 100)->nullable();
        $table->dateTime('crm_synced_at')->nullable();
        $table->text('crm_sync_error')->nullable();
        $table->unsignedInteger('crm_sync_attempts')->default(0);
    }
};
