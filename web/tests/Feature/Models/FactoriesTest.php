<?php

namespace Tests\Feature\Models;

use App\Enums\LineType;
use App\Enums\NavGroup;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTxnStatus;
use App\Enums\RentalUnit;
use App\Enums\StockStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Post;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Models\RentalContract;
use App\Models\Review;
use App\Models\User;
use App\Support\Vn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

class FactoriesTest extends ModelTestCase
{
    /**
     * Every concrete model class under app/Models.
     *
     * @return array<string, array{0: class-string<Model>}>
     */
    public static function modelProvider(): array
    {
        $models = [];

        foreach (glob(__DIR__.'/../../../app/Models/*.php') ?: [] as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            $models[basename($file, '.php')] = [$class];
        }

        return $models;
    }

    public function test_the_model_list_is_complete(): void
    {
        $expected = [
            'Banner', 'Brand', 'Category', 'Coupon', 'CrmSyncLog', 'Customer', 'CustomerAddress', 'FilterGroup',
            'FilterOption', 'FlashSale', 'FlashSaleItem', 'InstallmentPlan', 'Lead', 'Order', 'OrderItem',
            'OrderStatusHistory', 'Page', 'Payment', 'Post', 'PostCategory', 'Product', 'ProductFaq', 'ProductImage',
            'ProductQuestion', 'ProductSpec', 'ProductVariant', 'QuoteRequest', 'Redirect', 'RentalContract',
            'RentalPlan', 'Review', 'Setting', 'Store', 'User',
        ];

        $this->assertSame([], array_values(array_diff($expected, array_keys(self::modelProvider()))));
    }

    /**
     * @param  class-string<Model>  $class
     */
    #[DataProvider('modelProvider')]
    public function test_factory_creates_a_valid_row(string $class): void
    {
        // Factories must work offline and without touching real files.
        Http::preventStrayRequests();
        Storage::fake('public');

        $model = $class::factory()->create();

        $this->assertTrue($model->exists);
        $this->assertDatabaseHas($model->getTable(), [$model->getKeyName() => $model->getKey()]);

        // The stored row hydrates back through every cast without errors.
        $fresh = $class::query()->findOrFail($model->getKey());
        $this->assertIsArray($fresh->toArray());

        // A second row never collides on a unique column.
        $this->assertTrue($class::factory()->create()->exists);
        $this->assertSame(2, $class::query()->count());
    }

    /**
     * @param  class-string<Model>  $class
     */
    #[DataProvider('modelProvider')]
    public function test_factory_make_does_not_touch_the_database_for_the_model_itself(string $class): void
    {
        $model = $class::factory()->make();

        $this->assertFalse($model->exists);
        $this->assertInstanceOf($class, $model);
    }

    /**
     * @param  class-string<Model>  $class
     */
    #[DataProvider('modelProvider')]
    public function test_model_declares_fillable_and_never_unguards_everything(string $class): void
    {
        /** @var Model $model */
        $model = new $class;

        $this->assertNotEmpty($model->getFillable(), "{$class} must list its fillable attributes.");
        $this->assertNotSame(['id'], $model->getGuarded());
        $this->assertNotSame([], $model->getGuarded(), "{$class} must not be unguarded.");
        $this->assertNotContains('id', $model->getFillable());

        // Every fillable attribute is a real column.
        $columns = Schema::getColumnListing($model->getTable());
        $this->assertSame([], array_values(array_diff($model->getFillable(), $columns)), "{$class} lists fillable attributes that are not columns.");
    }

    /**
     * @param  class-string<Model>  $class
     */
    #[DataProvider('modelProvider')]
    public function test_model_casts_every_boolean_json_date_and_enum_column(string $class): void
    {
        /** @var Model $model */
        $model = new $class;
        $casts = $model->getCasts();

        foreach (Schema::getColumns($model->getTable()) as $column) {
            $name = $column['name'];

            if (in_array($name, ['id', 'created_at', 'updated_at', 'remember_token'], true)) {
                continue;
            }

            $needsCast = str_starts_with($name, 'is_')
                || in_array($name, ['free_shipping', 'show_in_menu', 'allows_sale', 'allows_rental', 'price_on_request', 'installment_available', 'wants_vat_invoice', 'success'], true)
                || str_ends_with($name, '_at')
                || str_ends_with($name, '_date')
                || in_array($name, ['faqs', 'rental_faqs', 'highlights', 'promotions', 'images', 'scope_ids', 'installment', 'meta', 'request_payload', 'response_payload', 'ipn_payload', 'request', 'response'], true);

            if ($needsCast) {
                $this->assertTrue(
                    array_key_exists($name, $casts) || $model->hasSetMutator($name) || $model->hasAttributeMutator($name),
                    "{$class}::\${$name} has no cast.",
                );
            }
        }

        $this->addToAssertionCount(1);
    }

    public function test_product_factory_defaults_and_states(): void
    {
        $product = Product::factory()->create();

        $this->assertTrue($product->is_active);
        $this->assertTrue($product->allows_sale);
        $this->assertFalse($product->allows_rental);
        $this->assertFalse($product->price_on_request);
        $this->assertSame(StockStatus::InStock, $product->stock_status);
        $this->assertGreaterThan(0, $product->price);
        $this->assertSame(0, $product->price % 10_000);
        $this->assertNull($product->list_price);
        $this->assertStringStartsWith(Vn::slug($product->name), $product->slug);
        $this->assertSame(Vn::searchText($product->name, $product->sku, $product->model), $product->search_text);

        $rentable = Product::factory()->rentable()->create();
        $this->assertTrue($rentable->allows_rental);
        $this->assertCount(1, $rentable->rentalPlans);
        $this->assertSame(RentalUnit::Month, $rentable->rentalPlans->first()->unit);
        $this->assertTrue($rentable->rentalPlans->first()->is_active);
        $this->assertSame(1, Product::query()->whereKey($rentable->id)->rentable()->count());

        $onRequest = Product::factory()->onRequest()->create();
        $this->assertTrue($onRequest->price_on_request);
        $this->assertSame(0, $onRequest->price);
        $this->assertSame(StockStatus::Contact, $onRequest->stock_status);

        $withImages = Product::factory()->withImages(4)->create();
        $this->assertCount(4, $withImages->images);
        $this->assertSame(1, $withImages->images->where('is_primary', true)->count());
        $this->assertTrue($withImages->images->first()->is_primary);

        $this->assertFalse(Product::factory()->inactive()->create()->is_active);
        $this->assertTrue(Product::factory()->featured()->create()->is_featured);
        $this->assertTrue(Product::factory()->hotSale()->create()->is_hot_sale);

        $discounted = Product::factory()->discounted(30)->create(['price' => 27_990_000]);
        $this->assertSame(39_990_000, $discounted->list_price);
    }

    public function test_category_factory_states(): void
    {
        $category = Category::factory()->create();
        $this->assertNull($category->rental_slug);
        $this->assertNull($category->parent_id);
        $this->assertSame(NavGroup::Health, $category->nav_group);
        $this->assertIsArray($category->faqs);

        $rental = Category::factory()->industrial()->withRental()->create(['name' => 'Xe nâng điện']);
        $this->assertSame(NavGroup::Industrial, $rental->nav_group);
        $this->assertStringStartsWith('thue-xe-nang-dien', $rental->rental_slug);
        $this->assertSame('Thuê xe nâng điện', $rental->rental_name);
        $this->assertNotNull($rental->rental_url);

        $child = Category::factory()->childOf($rental)->create();
        $this->assertSame($rental->id, $child->parent_id);
        $this->assertSame(NavGroup::Industrial, $child->nav_group);
    }

    public function test_order_factory_states(): void
    {
        $order = Order::factory()->create();
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(PaymentStatus::Unpaid, $order->payment_status);
        $this->assertSame($order->subtotal, $order->grand_total);
        $this->assertSame($order->grand_total, $order->amount_due_now);
        $this->assertSame(0, $order->paid_total);
        $this->assertTrue(Vn::isValidPhone($order->customer_phone));

        $paid = Order::factory()->paid()->create();
        $this->assertSame(PaymentStatus::Paid, $paid->payment_status);
        $this->assertSame($paid->grand_total + $paid->deposit_total, $paid->paid_total);
        $this->assertTrue($paid->isPaid());
        $this->assertSame(0, $paid->amountOutstanding());

        $withItems = Order::factory()->withItems(3)->create(['shipping_fee' => 50_000]);
        $this->assertCount(3, $withItems->items);
        $this->assertSame((int) $withItems->items->sum('line_total'), $withItems->subtotal);
        $this->assertSame($withItems->subtotal + 50_000, $withItems->grand_total);
        $this->assertSame($withItems->grand_total, $withItems->amount_due_now);
        $this->assertTrue($withItems->items->every(fn (OrderItem $item): bool => $item->line_type === LineType::Sale));

        $paidWithItems = Order::factory()->paid()->withItems(2)->create();
        $this->assertSame($paidWithItems->grand_total, $paidWithItems->paid_total);
        $this->assertSame(PaymentStatus::Paid, $paidWithItems->paymentStatusFromTotals());

        $rental = Order::factory()->withRentalItems()->create();
        $line = $rental->items->first();
        $this->assertSame(LineType::Rental, $line->line_type);
        $this->assertSame($line->unit_price * 3, $rental->rental_total);
        $this->assertSame($line->rental_deposit, $rental->deposit_total);
        $this->assertSame($rental->rental_total, $rental->grand_total);
        // Month rental, paid in full: only the first month plus the deposit is due now.
        $this->assertSame($line->unit_price + $line->rental_deposit, $rental->amount_due_now);

        $deposit = Order::factory()->depositPaid()->create();
        $this->assertSame(PaymentStatus::DepositPaid, $deposit->payment_status);
        $this->assertSame(PaymentStatus::DepositPaid, $deposit->paymentStatusFromTotals());
        $this->assertGreaterThan(0, $deposit->amountOutstanding());

        $customer = Customer::factory()->create();
        $own = Order::factory()->forCustomer($customer)->create();
        $this->assertTrue($own->customer->is($customer));
        $this->assertSame($customer->phone, $own->customer_phone);

        $this->assertNotNull(Order::factory()->completed()->create()->completed_at);
        $this->assertNotNull(Order::factory()->cancelled()->create()->cancelled_at);
    }

    public function test_other_named_states(): void
    {
        $this->assertTrue(Post::factory()->published()->create()->isPublished());
        $this->assertFalse(Post::factory()->create()->isPublished());
        $this->assertFalse(Post::factory()->scheduled()->create()->isPublished());

        $percent = Coupon::factory()->percent(15, 500_000)->create();
        $this->assertSame(15, $percent->value);
        $this->assertSame(500_000, $percent->max_discount);
        $this->assertSame(300_000, Coupon::factory()->fixed(300_000)->create()->value);
        $this->assertTrue(Coupon::factory()->expired()->create()->hasExpired());

        $this->assertTrue(Review::factory()->approved()->create()->is_approved);
        $this->assertFalse(Review::factory()->create()->is_approved);

        $question = ProductQuestion::factory()->approved()->create();
        $reply = ProductQuestion::factory()->staffReplyTo($question)->create();
        $this->assertTrue($reply->parent->is($question));
        $this->assertTrue($reply->is_staff);
        $this->assertSame($question->product_id, $reply->product_id);

        $payment = Payment::factory()->succeeded()->create();
        $this->assertSame(PaymentTxnStatus::Succeeded, $payment->status);
        $this->assertSame($payment->order->amount_due_now, $payment->amount);

        $contract = RentalContract::factory()->active()->create();
        $this->assertTrue($contract->isOngoing());
        $this->assertSame($contract->order_id, $contract->orderItem->order_id);
        $this->assertSame($contract->orderItem->product_id, $contract->product_id);

        $this->assertSame(UserRole::Content, User::factory()->create()->role);
        $this->assertSame(UserRole::Admin, User::factory()->admin()->create()->role);
        $this->assertSame(UserRole::Sales, User::factory()->sales()->create()->role);
        $this->assertFalse(User::factory()->inactive()->create()->is_active);
    }

    public function test_factories_generate_valid_vietnamese_phone_numbers_and_unique_customers(): void
    {
        $customers = Customer::factory()->count(25)->create();

        $this->assertCount(25, $customers->pluck('phone')->unique());
        $this->assertCount(25, $customers->pluck('email')->unique());
        $this->assertTrue($customers->every(fn (Customer $customer): bool => Vn::isValidPhone($customer->phone)));
        $this->assertTrue($customers->every(fn (Customer $customer): bool => str_ends_with((string) $customer->email, '@example.com')));
    }
}
