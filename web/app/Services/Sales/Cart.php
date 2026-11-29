<?php

namespace App\Services\Sales;

use App\Enums\LineType;
use App\Enums\PaymentOption;
use App\Enums\StockStatus;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\RentalPlan;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;
use InvalidArgumentException;
use Throwable;

/**
 * The shopping cart of the browser session (session key "cart").
 *
 * The session only holds ids and quantities:
 *
 *     ['lines' => [<line id> => ['product_id', 'variant_id', 'mode', 'rental_plan_id', 'duration', 'start_date', 'quantity']],
 *      'coupon' => 'CODE'|null]
 *
 * Names, prices and availability are read from the database every time the cart
 * is loaded (a constant number of queries, whatever the number of lines) and
 * priced by {@see OrderCalculator}. A line that can no longer be bought (product
 * switched off, not for sale, price on request, variant or rental plan gone, out
 * of stock, start date in the past) is dropped and reported through
 * {@see self::notices()}; a quantity above what is left is lowered.
 *
 * A line id is a hash of product, variant, mode, rental plan, duration and start
 * date: adding the same thing twice raises the quantity of one line. Ids only
 * exist inside the session they were created in, so another visitor's id matches
 * nothing here.
 *
 * Not a singleton on purpose: resolve one instance per request (controller
 * method injection); loaded lines are memoised on the instance.
 */
class Cart
{
    public const SESSION_KEY = 'cart';

    public const MIN_QUANTITY = 1;

    public const MAX_QUANTITY = 20;

    /**
     * Distinct lines one cart may hold.
     */
    public const MAX_LINES = 30;

    /** @var array<string, CartLine>|null */
    private ?array $lines = null;

    /** @var list<string> */
    private array $notices = [];

    private ?Coupon $coupon = null;

    private bool $couponLoaded = false;

    public function __construct(
        private readonly Session $session,
        private readonly OrderCalculator $calculator,
    ) {}

    // -----------------------------------------------------------------
    // Reading
    // -----------------------------------------------------------------

    /**
     * The valid lines, priced now, in the order they were added.
     *
     * @return array<string, CartLine>
     */
    public function lines(): array
    {
        if ($this->lines === null) {
            $this->load();
        }

        return $this->lines;
    }

    public function line(string $id): ?CartLine
    {
        return $this->lines()[$id] ?? null;
    }

    /**
     * Whether the session holds a line with this id (no database access).
     */
    public function has(string $id): bool
    {
        return isset($this->raw()[$id]);
    }

    /**
     * Sum of the quantities of the valid lines.
     */
    public function count(): int
    {
        return array_sum(array_map(static fn (CartLine $line): int => $line->quantity, $this->lines()));
    }

    public function isEmpty(): bool
    {
        return $this->lines() === [];
    }

    public function totals(PaymentOption $option = PaymentOption::Full): CartTotals
    {
        return $this->calculator->totals($this->lines(), $this->coupon(), $option);
    }

    /**
     * Messages about lines or a coupon that had to be dropped or changed while
     * loading. Read them after {@see self::lines()} / {@see self::totals()}.
     *
     * @return list<string>
     */
    public function notices(): array
    {
        return $this->notices;
    }

    /**
     * The applied coupon when it is still valid for the lines; an invalid one is
     * removed from the session with a notice.
     */
    public function coupon(): ?Coupon
    {
        if ($this->couponLoaded) {
            return $this->coupon;
        }

        $this->couponLoaded = true;
        $this->coupon = null;

        $code = $this->couponCode();

        if ($code === null) {
            return null;
        }

        $coupon = Coupon::findByCode($code);
        $error = $coupon === null
            ? 'Mã giảm giá không tồn tại hoặc đã ngừng áp dụng.'
            : $this->calculator->couponError($coupon, $this->lines());

        if ($error !== null) {
            // An empty cart keeps the code quietly: nothing to tell the customer yet.
            if ($this->lines() !== [] || $coupon === null) {
                $this->forgetCoupon();
                $this->notices[] = "Đã gỡ mã giảm giá {$code}: {$error}";
            }

            return null;
        }

        return $this->coupon = $coupon;
    }

    /**
     * The code stored in the session, valid or not.
     */
    public function couponCode(): ?string
    {
        $code = $this->state()['coupon'] ?? null;

        return is_string($code) && $code !== '' ? $code : null;
    }

    // -----------------------------------------------------------------
    // Writing
    // -----------------------------------------------------------------

    /**
     * Add a sale or rental line (or raise the quantity of the same line).
     *
     * @param  array{product_id: int, variant_id?: int|null, quantity?: int, mode?: string, rental_plan_id?: int|null, rental_duration?: int|null, rental_start_date?: string|null}  $input  validated input
     *
     * @throws CartException with a Vietnamese message
     */
    public function add(array $input): CartLine
    {
        $mode = ($input['mode'] ?? 'sale') === 'rental' ? LineType::Rental : LineType::Sale;
        $quantity = (int) ($input['quantity'] ?? 1);

        $this->assertQuantity($quantity);

        $entry = [
            'product_id' => (int) $input['product_id'],
            'variant_id' => null,
            'mode' => $mode->value,
            'rental_plan_id' => null,
            'duration' => null,
            'start_date' => null,
            'quantity' => $quantity,
        ];

        if ($mode === LineType::Rental) {
            $entry['rental_plan_id'] = (int) ($input['rental_plan_id'] ?? 0);
            $entry['duration'] = (int) ($input['rental_duration'] ?? 0);
            $entry['start_date'] = $this->startDate($input['rental_start_date'] ?? null);
        } else {
            $entry['variant_id'] = isset($input['variant_id']) && (int) $input['variant_id'] > 0
                ? (int) $input['variant_id']
                : $this->defaultVariantId($entry['product_id']);
        }

        $id = self::lineId($entry);
        $raw = $this->raw();

        if (isset($raw[$id])) {
            $entry['quantity'] += (int) $raw[$id]['quantity'];
        } elseif (count($raw) >= self::MAX_LINES) {
            throw new CartException('Giỏ hàng đã có quá nhiều sản phẩm. Vui lòng đặt hàng hoặc xoá bớt trước khi thêm.');
        }

        $line = $this->resolveOne($id, $entry);

        $raw[$id] = $entry;
        $this->store($raw);

        return $line;
    }

    /**
     * Change the quantity of a line and, for a rental line, its duration. A new
     * duration gives the line a new id (returned on the line).
     *
     * @throws CartException when the line does not exist here or the change is not possible
     */
    public function update(string $id, int $quantity, ?int $duration = null): CartLine
    {
        $raw = $this->raw();

        if (! isset($raw[$id])) {
            throw new CartException('Sản phẩm không còn trong giỏ hàng.', 'line');
        }

        $this->assertQuantity($quantity);

        $entry = $raw[$id];
        $entry['quantity'] = $quantity;

        if ($duration !== null && $entry['mode'] === LineType::Rental->value) {
            $entry['duration'] = $duration;
        }

        $newId = self::lineId($entry);

        if ($newId !== $id && isset($raw[$newId])) {
            $entry['quantity'] += (int) $raw[$newId]['quantity'];
        }

        $line = $this->resolveOne($newId, $entry);

        // Keep the position of the line in the cart.
        $next = [];

        foreach ($raw as $key => $value) {
            if ($key === $id) {
                $next[$newId] = $entry;
            } elseif ($key !== $newId) {
                $next[$key] = $value;
            }
        }

        $this->store($next);

        return $line;
    }

    /**
     * @return bool whether the line existed in this session
     */
    public function remove(string $id): bool
    {
        $raw = $this->raw();

        if (! isset($raw[$id])) {
            return false;
        }

        unset($raw[$id]);
        $this->store($raw);

        return true;
    }

    /**
     * Empty the cart, coupon included.
     */
    public function clear(): void
    {
        $this->session->forget(self::SESSION_KEY);
        $this->reset();
    }

    /**
     * Apply a coupon code to the current lines.
     *
     * @throws CartException with a Vietnamese message when the code cannot be used
     */
    public function applyCoupon(string $code): Coupon
    {
        if ($this->isEmpty()) {
            throw new CartException('Giỏ hàng đang trống nên chưa thể áp dụng mã giảm giá.', 'code');
        }

        $coupon = Coupon::findByCode($code);

        if ($coupon === null) {
            throw new CartException('Mã giảm giá không tồn tại hoặc đã ngừng áp dụng.', 'code');
        }

        $error = $this->calculator->couponError($coupon, $this->lines());

        if ($error !== null) {
            throw new CartException($error, 'code');
        }

        $state = $this->state();
        $state['coupon'] = $coupon->code;
        $this->session->put(self::SESSION_KEY, $state);

        $this->coupon = $coupon;
        $this->couponLoaded = true;

        return $coupon;
    }

    public function forgetCoupon(): void
    {
        $state = $this->state();
        $state['coupon'] = null;
        $this->session->put(self::SESSION_KEY, $state);

        $this->coupon = null;
        $this->couponLoaded = true;
    }

    /**
     * Load the lines again from the database, optionally under a row lock on the
     * products (order placement inside a transaction).
     *
     * @return array<string, CartLine>
     */
    public function reload(bool $lock = false): array
    {
        $this->reset();
        $this->load($lock);

        return $this->lines;
    }

    // -----------------------------------------------------------------
    // Internals
    // -----------------------------------------------------------------

    /**
     * Stable id of a line: 16 hex characters.
     *
     * @param  array<string, mixed>  $entry
     */
    public static function lineId(array $entry): string
    {
        return substr(hash('sha256', implode('|', [
            (int) $entry['product_id'],
            (int) ($entry['variant_id'] ?? 0),
            (string) $entry['mode'],
            (int) ($entry['rental_plan_id'] ?? 0),
            (int) ($entry['duration'] ?? 0),
            (string) ($entry['start_date'] ?? ''),
        ])), 0, 16);
    }

    private function load(bool $lock = false): void
    {
        $raw = $this->raw();
        $this->lines = [];

        if ($raw === []) {
            return;
        }

        $models = $this->models($raw, $lock);
        $kept = [];

        foreach ($raw as $id => $entry) {
            $max = null;

            try {
                $line = $this->build($id, $entry, $models, $max);
            } catch (CartException $e) {
                // Lower the quantity to what is left instead of losing the line.
                if ($max !== null && $max >= 1 && $entry['quantity'] > $max) {
                    $entry['quantity'] = $max;

                    try {
                        $line = $this->build($id, $entry, $models, $max);
                        $this->notices[] = sprintf('Số lượng "%s" đã được điều chỉnh còn %d do không đủ hàng.', $line->name(), $max);
                    } catch (CartException $again) {
                        $this->notices[] = $again->getMessage();

                        continue;
                    }
                } else {
                    $this->notices[] = $e->getMessage();

                    continue;
                }
            }

            $kept[$id] = $entry;
            $this->lines[$id] = $line;
        }

        if ($kept !== $raw) {
            $state = $this->state();
            $state['lines'] = $kept;
            $this->session->put(self::SESSION_KEY, $state);
        }
    }

    /**
     * @param  array<string, mixed>  $entry
     *
     * @throws CartException
     */
    private function resolveOne(string $id, array $entry): CartLine
    {
        $max = null;

        return $this->build($id, $entry, $this->models([$id => $entry]), $max);
    }

    /**
     * Everything the lines refer to, in a constant number of queries.
     *
     * @param  array<string, array<string, mixed>>  $raw
     * @return array{products: array<int, Product>, variants: array<int, ProductVariant>, plans: array<int, RentalPlan>}
     */
    private function models(array $raw, bool $lock = false): array
    {
        $productIds = array_values(array_unique(array_column($raw, 'product_id')));
        $variantIds = array_values(array_unique(array_filter(array_column($raw, 'variant_id'))));
        $planIds = array_values(array_unique(array_filter(array_column($raw, 'rental_plan_id'))));

        $products = Product::query()
            ->active()
            ->whereKey($productIds)
            ->with(['primaryImage', 'category.parent', 'activeFlashSaleItem.flashSale'])
            ->when($lock, static fn ($query) => $query->lockForUpdate())
            ->get()
            ->keyBy(static fn (Product $product): int => (int) $product->getKey())
            ->all();

        $variants = $variantIds === [] ? [] : ProductVariant::query()
            ->active()
            ->whereKey($variantIds)
            ->when($lock, static fn ($query) => $query->lockForUpdate())
            ->get()
            ->keyBy(static fn (ProductVariant $variant): int => (int) $variant->getKey())
            ->all();

        $plans = $planIds === [] ? [] : RentalPlan::query()
            ->active()
            ->whereKey($planIds)
            ->get()
            ->keyBy(static fn (RentalPlan $plan): int => (int) $plan->getKey())
            ->all();

        return ['products' => $products, 'variants' => $variants, 'plans' => $plans];
    }

    /**
     * Validate one stored line against the loaded models and price it.
     *
     * @param  array<string, mixed>  $entry
     * @param  array{products: array<int, Product>, variants: array<int, ProductVariant>, plans: array<int, RentalPlan>}  $models
     * @param  int|null  $max  set to the highest possible quantity when the quantity is the problem
     *
     * @throws CartException
     */
    private function build(string $id, array $entry, array $models, ?int &$max): CartLine
    {
        $product = $models['products'][(int) $entry['product_id']] ?? null;
        $quantity = (int) $entry['quantity'];

        if ($product === null) {
            throw new CartException('Một sản phẩm trong giỏ hàng đã ngừng kinh doanh nên được gỡ khỏi giỏ.');
        }

        $name = $product->name;

        if ($entry['mode'] === LineType::Rental->value) {
            $plan = $models['plans'][(int) $entry['rental_plan_id']] ?? null;

            if (! $product->allows_rental) {
                throw new CartException("Sản phẩm \"{$name}\" hiện không cho thuê.");
            }

            if ($plan === null || (int) $plan->product_id !== (int) $product->getKey() || $plan->price_per_unit <= 0) {
                throw new CartException("Gói thuê của \"{$name}\" không còn áp dụng. Vui lòng chọn lại gói thuê.", 'rental_plan_id');
            }

            if ($quantity > self::MAX_QUANTITY) {
                $max = self::MAX_QUANTITY;

                throw new CartException(sprintf('Mỗi sản phẩm được đặt tối đa %d chiếc trong một đơn. Vui lòng liên hệ để đặt số lượng lớn.', self::MAX_QUANTITY), 'quantity');
            }

            try {
                $start = CarbonImmutable::createFromFormat('!Y-m-d', (string) $entry['start_date']);

                return $this->calculator->rentalLine($id, $product, $plan, (int) $entry['duration'], $quantity, $start);
            } catch (InvalidArgumentException $e) {
                $field = str_contains($e->getMessage(), 'Ngày') ? 'rental_start_date' : 'rental_duration';

                throw new CartException("{$name}: {$e->getMessage()}", $field);
            } catch (Throwable) {
                throw new CartException("Ngày bắt đầu thuê của \"{$name}\" không hợp lệ.", 'rental_start_date');
            }
        }

        if (! $product->allows_sale) {
            throw new CartException("Sản phẩm \"{$name}\" hiện không bán trực tuyến.");
        }

        if ($product->price_on_request) {
            throw new CartException("Sản phẩm \"{$name}\" cần báo giá riêng. Vui lòng gửi yêu cầu báo giá.");
        }

        $variant = null;

        if ($entry['variant_id'] !== null) {
            $variant = $models['variants'][(int) $entry['variant_id']] ?? null;

            if ($variant === null || (int) $variant->product_id !== (int) $product->getKey()) {
                throw new CartException("Phiên bản đã chọn của \"{$name}\" không còn bán. Vui lòng chọn lại.", 'variant_id');
            }
        }

        if (in_array($product->stock_status, [StockStatus::OutOfStock, StockStatus::Contact], true)) {
            throw new CartException("Sản phẩm \"{$name}\" tạm hết hàng.");
        }

        $available = $variant?->stock_qty ?? $product->stock_qty;

        if ($available !== null && $available <= 0) {
            throw new CartException("Sản phẩm \"{$name}\" tạm hết hàng.");
        }

        $limit = $available === null ? self::MAX_QUANTITY : min(self::MAX_QUANTITY, $available);
        $line = $this->calculator->saleLine($id, $product, $variant, $quantity, $limit);

        if ($line->unitPrice <= 0) {
            throw new CartException("Sản phẩm \"{$name}\" cần báo giá riêng. Vui lòng gửi yêu cầu báo giá.");
        }

        if ($quantity > $line->maxQuantity) {
            $max = $line->maxQuantity;

            throw new CartException(match (true) {
                $available !== null && $max === $available => "Sản phẩm \"{$name}\" chỉ còn {$max} chiếc.",
                $max < $limit => "Giá flash sale của \"{$name}\" chỉ còn {$max} suất.",
                default => sprintf('Mỗi sản phẩm được đặt tối đa %d chiếc trong một đơn. Vui lòng liên hệ để đặt số lượng lớn.', self::MAX_QUANTITY),
            }, 'quantity');
        }

        return $line;
    }

    private function assertQuantity(int $quantity): void
    {
        if ($quantity < self::MIN_QUANTITY || $quantity > self::MAX_QUANTITY) {
            throw new CartException(sprintf('Số lượng phải từ %d đến %d.', self::MIN_QUANTITY, self::MAX_QUANTITY), 'quantity');
        }
    }

    /**
     * First rental day: the given Y-m-d date, tomorrow by default.
     */
    private function startDate(mixed $value): string
    {
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return $value;
        }

        return CarbonImmutable::tomorrow()->toDateString();
    }

    /**
     * A product with variants is always bought as one of them: the default one unless chosen.
     */
    private function defaultVariantId(int $productId): ?int
    {
        $id = ProductVariant::query()
            ->active()
            ->where('product_id', $productId)
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * @return array{lines?: mixed, coupon?: mixed}
     */
    private function state(): array
    {
        $state = $this->session->get(self::SESSION_KEY);

        return is_array($state) ? $state : [];
    }

    /**
     * The stored lines, cleaned of anything that does not look like one.
     *
     * @return array<string, array{product_id: int, variant_id: int|null, mode: string, rental_plan_id: int|null, duration: int|null, start_date: string|null, quantity: int}>
     */
    private function raw(): array
    {
        $lines = $this->state()['lines'] ?? [];
        $clean = [];

        foreach (is_array($lines) ? $lines : [] as $id => $entry) {
            if (! is_array($entry) || ! isset($entry['product_id'], $entry['mode'], $entry['quantity'])) {
                continue;
            }

            $clean[(string) $id] = [
                'product_id' => (int) $entry['product_id'],
                'variant_id' => isset($entry['variant_id']) ? (int) $entry['variant_id'] : null,
                'mode' => $entry['mode'] === LineType::Rental->value ? LineType::Rental->value : LineType::Sale->value,
                'rental_plan_id' => isset($entry['rental_plan_id']) ? (int) $entry['rental_plan_id'] : null,
                'duration' => isset($entry['duration']) ? (int) $entry['duration'] : null,
                'start_date' => isset($entry['start_date']) ? (string) $entry['start_date'] : null,
                'quantity' => (int) $entry['quantity'],
            ];
        }

        return $clean;
    }

    /**
     * @param  array<string, array<string, mixed>>  $lines
     */
    private function store(array $lines): void
    {
        $state = $this->state();
        $state['lines'] = $lines;
        $this->session->put(self::SESSION_KEY, $state);

        $this->reset();
    }

    private function reset(): void
    {
        $this->lines = null;
        $this->notices = [];
        $this->coupon = null;
        $this->couponLoaded = false;
    }
}
