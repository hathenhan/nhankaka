<?php

namespace App\Services\Catalog;

use App\Models\Product;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Product comparison kept in the session: at most MAX products, all of the same
 * root category. Adding a product of another root starts a new list with it
 * (the caller tells the visitor through the returned message).
 */
final class CompareService
{
    public const MAX = 3;

    public const SESSION_KEY = 'compare.ids';

    public function __construct(private readonly Session $session) {}

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        $ids = $this->session->get(self::SESSION_KEY, []);

        return is_array($ids)
            ? array_values(array_unique(array_map('intval', array_filter($ids, 'is_numeric'))))
            : [];
    }

    /**
     * @return array{ok: bool, message: string, count: int, ids: list<int>, replaced: bool}
     */
    public function add(Product $product): array
    {
        $ids = $this->ids();
        $id = (int) $product->getKey();

        if (in_array($id, $ids, true)) {
            return $this->result(true, 'Sản phẩm đã có trong danh sách so sánh.', $ids);
        }

        $current = $this->products($ids);
        $root = $product->rootCategory();
        $currentRoot = $current->first()?->rootCategory();

        if ($currentRoot !== null && $root !== null && ! $currentRoot->is($root)) {
            $this->store([$id]);

            return $this->result(
                true,
                "Chỉ so sánh được sản phẩm cùng danh mục. Danh sách đã được làm mới với sản phẩm {$root->name}.",
                [$id],
                replaced: true,
            );
        }

        // Ids of products that disappeared meanwhile do not count.
        $ids = $current->modelKeys();

        if (count($ids) >= self::MAX) {
            return $this->result(false, 'Bạn chỉ có thể so sánh tối đa '.self::MAX.' sản phẩm. Hãy bỏ bớt một sản phẩm trước khi thêm.', $ids);
        }

        $ids[] = $id;
        $this->store($ids);

        return $this->result(true, 'Đã thêm vào so sánh ('.count($ids).'/'.self::MAX.').', $ids);
    }

    /**
     * @return array{ok: bool, message: string, count: int, ids: list<int>, replaced: bool}
     */
    public function remove(int $productId): array
    {
        $ids = array_values(array_filter($this->ids(), static fn (int $id): bool => $id !== $productId));
        $this->store($ids);

        return $this->result(true, 'Đã bỏ sản phẩm khỏi danh sách so sánh.', $ids);
    }

    /**
     * @return array{ok: bool, message: string, count: int, ids: list<int>, replaced: bool}
     */
    public function clear(): array
    {
        $this->session->forget(self::SESSION_KEY);

        return $this->result(true, 'Đã xóa danh sách so sánh.', []);
    }

    /**
     * Active products of the list in the order they were added.
     *
     * @param  list<int>|null  $ids
     * @param  list<string>  $with  extra relations (specs, brand…)
     * @return EloquentCollection<int, Product>
     */
    public function products(?array $ids = null, array $with = []): EloquentCollection
    {
        $ids ??= $this->ids();

        if ($ids === []) {
            return new EloquentCollection;
        }

        $products = Product::query()
            ->active()
            ->whereKey($ids)
            ->withCardData()
            ->with($with)
            ->get()
            ->keyBy('id');

        return new EloquentCollection(array_values(array_filter(array_map(static fn (int $id) => $products[$id] ?? null, $ids))));
    }

    /**
     * @param  list<int>  $ids
     */
    private function store(array $ids): void
    {
        $this->session->put(self::SESSION_KEY, array_values(array_slice($ids, 0, self::MAX)));
    }

    /**
     * @param  list<int>  $ids
     * @return array{ok: bool, message: string, count: int, ids: list<int>, replaced: bool}
     */
    private function result(bool $ok, string $message, array $ids, bool $replaced = false): array
    {
        return ['ok' => $ok, 'message' => $message, 'count' => count($ids), 'ids' => array_values($ids), 'replaced' => $replaced];
    }
}
