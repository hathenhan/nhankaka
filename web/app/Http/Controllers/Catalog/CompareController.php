<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\CompareRequest;
use App\Models\Product;
use App\Services\Catalog\CompareService;
use App\Support\Seo\Schema;
use App\Support\Seo\SeoData;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Product comparison kept in the session (`compare.*`, docs/ARCHITECTURE.md §12):
 * at most 3 products of one root category. Never page-cached; noindex.
 *
 * JSON: {ok, message, count, ids, replaced}. Plain form posts are redirected to /so-sanh.
 */
class CompareController extends Controller
{
    public function __construct(private readonly CompareService $compare) {}

    public function show(Request $request): Response
    {
        $products = $this->compare->products(with: ['specs', 'brand']);
        $root = $products->first()?->rootCategory();

        $seo = SeoData::make()
            ->title($products->isEmpty() ? 'So sánh sản phẩm' : 'So sánh '.$products->pluck('name')->implode(' và '))
            ->description('So sánh giá, thông số kỹ thuật và chính sách của tối đa 3 sản phẩm cùng loại để chọn mẫu phù hợp nhất.')
            ->canonical('/so-sanh')
            ->noindex()
            ->schema(Schema::breadcrumb([['Trang chủ', '/'], ['So sánh sản phẩm', '/so-sanh']]));

        return response()
            ->view('catalog.compare.show', [
                'seo' => $seo,
                'products' => $products,
                'root' => $root,
                'rows' => $this->specRows($products),
                'max' => CompareService::MAX,
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function add(CompareRequest $request): Response
    {
        $product = Product::query()->active()->whereKey($request->productId())->with('category.parent')->first();

        if ($product === null) {
            return $this->respond($request, [
                'ok' => false,
                'message' => 'Sản phẩm không tồn tại hoặc đã ngừng kinh doanh.',
                'count' => count($this->compare->ids()),
                'ids' => $this->compare->ids(),
                'replaced' => false,
            ], 422);
        }

        $result = $this->compare->add($product);

        // The limit is a normal outcome (ok: false + message), not a validation error.
        return $this->respond($request, $result);
    }

    public function remove(CompareRequest $request): Response
    {
        return $this->respond($request, $this->compare->remove($request->productId()));
    }

    public function clear(Request $request): Response
    {
        return $this->respond($request, $this->compare->clear());
    }

    public function status(): Response
    {
        $ids = $this->compare->ids();

        return response()
            ->json(['count' => count($ids), 'ids' => $ids])
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function respond(Request $request, array $result, int $status = 200): Response
    {
        if ($request->expectsJson()) {
            return response()->json($result, $status)->header('Cache-Control', 'no-store, private');
        }

        return redirect('/so-sanh')->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    /**
     * Union of the spec labels of the compared products, in order of first
     * appearance: [label, values (one per product, null when missing), same].
     *
     * @param  iterable<Product>  $products
     * @return list<array{label: string, group: ?string, values: list<?string>, same: bool}>
     */
    private function specRows(iterable $products): array
    {
        $labels = [];
        $values = [];
        $index = 0;

        foreach ($products as $product) {
            foreach ($product->specs as $spec) {
                $key = mb_strtolower(trim((string) $spec->label));

                if ($key === '') {
                    continue;
                }

                $labels[$key] ??= ['label' => trim((string) $spec->label), 'group' => $spec->group_name];
                $values[$key][$index] ??= trim((string) $spec->value);
            }

            $index++;
        }

        $rows = [];

        foreach ($labels as $key => $meta) {
            $cells = [];

            for ($i = 0; $i < $index; $i++) {
                $cells[] = $values[$key][$i] ?? null;
            }

            $normalised = array_map(static fn (?string $value): string => mb_strtolower(preg_replace('/\s+/u', ' ', (string) $value) ?? ''), $cells);

            $rows[] = [
                'label' => $meta['label'],
                'group' => $meta['group'],
                'values' => $cells,
                'same' => $index > 1 && count(array_unique($normalised)) === 1,
            ];
        }

        return $rows;
    }
}
