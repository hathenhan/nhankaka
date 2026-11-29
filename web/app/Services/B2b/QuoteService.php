<?php

namespace App\Services\B2b;

use App\Enums\NavGroup;
use App\Enums\QuoteNeed;
use App\Events\QuoteRequested;
use App\Models\Category;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Support\Attribution;
use Illuminate\Support\Collection;

/**
 * Stores quote requests (code, attribution, event) and lists the products a quote can be asked for.
 * Input is expected to be validated by StoreQuoteRequest.
 */
final class QuoteService
{
    public function __construct(private readonly Attribution $attribution) {}

    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public function create(array $data): QuoteRequest
    {
        $need = $data['need'] instanceof QuoteNeed ? $data['need'] : QuoteNeed::from((string) $data['need']);
        $productId = filled($data['product_id'] ?? null) && $this->isQuotableProduct((int) $data['product_id'])
            ? (int) $data['product_id']
            : null;

        $quote = QuoteRequest::create([
            ...$this->attribution->toArray(),
            'customer_name' => $this->text($data['customer_name'], 120),
            'phone' => (string) $data['phone'],
            'email' => $this->text($data['email'] ?? null, 190),
            'company_name' => $this->text($data['company_name'] ?? null, 190),
            'tax_code' => $this->text($data['tax_code'] ?? null, 20),
            'province_code' => filled($data['province_code'] ?? null) ? (string) $data['province_code'] : null,
            'need' => $need,
            'product_id' => $productId,
            'quantity' => max(1, (int) ($data['quantity'] ?? 1)),
            'rental_duration' => $this->rents($need) ? $this->text($data['rental_duration'] ?? null, 100) : null,
            'message' => $this->text($data['message'] ?? null, 2000),
        ]);

        QuoteRequested::dispatch($quote);

        return $quote;
    }

    public function rents(QuoteNeed $need): bool
    {
        return in_array($need, [QuoteNeed::Rent, QuoteNeed::BatteryRent], true);
    }

    /**
     * An active product that belongs to an industrial category (forklifts, batteries, ice machines).
     */
    public function isQuotableProduct(int $id): bool
    {
        return $id > 0 && Product::query()
            ->active()
            ->whereKey($id)
            ->whereIn('category_id', $this->industrialCategoryIds())
            ->exists();
    }

    /**
     * Products offered in the form's product picker: name, slug, category name.
     *
     * @return Collection<int, array{id: int, slug: string, name: string, group: string, root: string, price_on_request: bool}>
     */
    public function pickerProducts(): Collection
    {
        $roots = Category::query()->active()->where('nav_group', NavGroup::Industrial->value)->whereNull('parent_id')->orderBy('sort_order')->get(['id', 'name', 'slug', 'sort_order']);
        $ids = $this->industrialCategoryIds();

        if ($ids === []) {
            return collect();
        }

        $categories = Category::query()->whereIn('id', $ids)->get(['id', 'parent_id', 'name'])->keyBy('id');
        $rootNames = $roots->pluck('name', 'id');
        $rootSlugs = $roots->pluck('slug', 'id');

        return Product::query()
            ->active()
            ->whereIn('category_id', $ids)
            ->orderBy('category_id')
            ->orderBy('price')
            ->get(['id', 'slug', 'name', 'category_id', 'price_on_request'])
            ->map(function (Product $product) use ($categories, $rootNames, $rootSlugs): array {
                $category = $categories->get($product->category_id);
                $rootId = $category?->parent_id ?? $category?->id;

                return [
                    'id' => $product->id,
                    'slug' => $product->slug,
                    'name' => $product->name,
                    'group' => (string) ($rootNames->get($rootId) ?? $category?->name),
                    'root' => (string) $rootSlugs->get($rootId),
                    'price_on_request' => (bool) $product->price_on_request,
                ];
            })
            ->values();
    }

    /**
     * Ids of the industrial root categories and their children.
     *
     * @return list<int>
     */
    public function industrialCategoryIds(): array
    {
        $rootIds = Category::query()->where('nav_group', NavGroup::Industrial->value)->whereNull('parent_id')->pluck('id');

        if ($rootIds->isEmpty()) {
            return [];
        }

        return Category::query()
            ->whereIn('id', $rootIds)
            ->orWhereIn('parent_id', $rootIds)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    private function text(mixed $value, int $limit): ?string
    {
        $value = trim(strip_tags((string) $value));

        return $value === '' ? null : mb_substr($value, 0, $limit);
    }
}
