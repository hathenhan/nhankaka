<?php

namespace App\Services\B2b;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Forklift battery finder: parses voltage / capacity / technology from the product specs of the
 * battery category and filters by voltage, capacity range, technology or a forklift model of the
 * catalogue (product_compatibilities).
 *
 * Filters come from GET parameters: `dien-ap` (volts), `dung-luong` (a key of CAPACITY_RANGES),
 * `cong-nghe` (a key of TECHNOLOGIES) and `xe` (slug of a forklift). Unknown values are ignored.
 */
final class BatteryFinder
{
    public const ROOT_SLUG = 'pin-xe-nang';

    /** @var array<string, array{0: int, 1: int, 2: string}> key => [min Ah, max Ah, label] */
    public const CAPACITY_RANGES = [
        'duoi-150' => [0, 149, 'Dưới 150 Ah'],
        '150-300' => [150, 300, '150 – 300 Ah'],
        '301-500' => [301, 500, '301 – 500 Ah'],
        'tren-500' => [501, 100000, 'Trên 500 Ah'],
    ];

    /** @var array<string, string> */
    public const TECHNOLOGIES = [
        'lithium' => 'Pin lithium LiFePO4',
        'axit-chi' => 'Ắc quy axit-chì',
    ];

    public const FILTER_KEYS = ['dien-ap', 'dung-luong', 'cong-nghe', 'xe'];

    /**
     * @return array{items: Collection<int, array<string, mixed>>, options: array<string, mixed>, filters: array<string, ?string>, filtered: bool, forklift: ?array<string, mixed>}
     */
    public function search(Request|array $input): array
    {
        $batteries = $this->batteries();
        $options = $this->options($batteries);
        $filters = $this->normalise($input instanceof Request ? $input->query() : $input, $options);

        $forklift = $filters['xe'] !== null ? $options['forklifts']->firstWhere('slug', $filters['xe']) : null;
        $forkliftId = $forklift['id'] ?? null;

        $items = $batteries->filter(function (array $item) use ($filters, $forkliftId): bool {
            if ($filters['dien-ap'] !== null && $item['voltage'] !== (int) $filters['dien-ap']) {
                return false;
            }

            if ($filters['dung-luong'] !== null) {
                [$min, $max] = self::CAPACITY_RANGES[$filters['dung-luong']];

                if ($item['capacity'] < $min || $item['capacity'] > $max) {
                    return false;
                }
            }

            if ($filters['cong-nghe'] !== null && $item['technology'] !== $filters['cong-nghe']) {
                return false;
            }

            return $forkliftId === null || in_array($forkliftId, $item['forklift_ids'], true);
        })->values();

        return [
            'items' => $items,
            'options' => $options,
            'filters' => $filters,
            'filtered' => array_filter($filters, fn ($value): bool => $value !== null) !== [],
            'forklift' => $forklift,
        ];
    }

    /**
     * Active batteries (products with a voltage and a capacity) of the battery category, parsed.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function batteries(): Collection
    {
        $root = Category::query()->active()->whereNull('parent_id')->where('slug', self::ROOT_SLUG)->first();

        if ($root === null) {
            return collect();
        }

        return Product::query()
            ->active()
            ->withCardData()
            ->inCategoryTree($root, true)
            ->with(['specs', 'compatibleProducts' => fn ($query) => $query->active()->with('category.parent')->orderBy('name')])
            ->orderBy('price')
            ->get()
            ->map(fn (Product $product): ?array => $this->parse($product))
            ->filter()
            ->sortBy([['voltage', 'asc'], ['capacity', 'asc'], ['technology', 'asc']])
            ->values();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parse(Product $product): ?array
    {
        $specs = $product->specs->pluck('value', 'label');
        $voltage = $this->number($this->spec($specs, ['Điện áp danh định', 'Điện áp'])) ?? $this->fromName($product->name, 'V');
        $capacity = $this->number($this->spec($specs, ['Dung lượng'])) ?? $this->fromName($product->name, 'Ah');

        if ($voltage === null || $capacity === null) {
            return null;
        }

        $techText = mb_strtolower((string) ($this->spec($specs, ['Công nghệ']) ?? $product->name));
        $technology = (str_contains($techText, 'lithium') || str_contains($techText, 'lifepo')) ? 'lithium' : 'axit-chi';

        return [
            'product' => $product,
            'voltage' => $voltage,
            'capacity' => $capacity,
            'technology' => $technology,
            'energy' => $this->spec($specs, ['Năng lượng']),
            'cycles' => $this->spec($specs, ['Số chu kỳ sạc xả']),
            'charge' => $this->spec($specs, ['Thời gian sạc']),
            'forklift_ids' => $product->compatibleProducts->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            'forklifts' => $product->compatibleProducts->map(fn (Product $forklift): array => ['name' => $forklift->name, 'url' => $forklift->url])->all(),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $batteries
     * @return array{voltages: list<int>, capacities: array<string, string>, technologies: array<string, string>, forklifts: Collection<int, array{id: int, slug: string, name: string}>}
     */
    private function options(Collection $batteries): array
    {
        $capacities = [];

        foreach (self::CAPACITY_RANGES as $key => [$min, $max, $label]) {
            if ($batteries->contains(fn (array $item): bool => $item['capacity'] >= $min && $item['capacity'] <= $max)) {
                $capacities[$key] = $label;
            }
        }

        $technologies = array_intersect_key(self::TECHNOLOGIES, array_flip($batteries->pluck('technology')->unique()->all()));

        $forklifts = $batteries
            ->flatMap(fn (array $item) => $item['product']->compatibleProducts)
            ->unique('id')
            ->sortBy('name')
            ->map(fn (Product $forklift): array => ['id' => (int) $forklift->id, 'slug' => $forklift->slug, 'name' => $forklift->name])
            ->values();

        return [
            'voltages' => $batteries->pluck('voltage')->unique()->sort()->values()->all(),
            'capacities' => $capacities,
            'technologies' => $technologies,
            'forklifts' => $forklifts,
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $options
     * @return array{dien-ap: ?string, dung-luong: ?string, cong-nghe: ?string, xe: ?string}
     */
    private function normalise(array $query, array $options): array
    {
        $pick = fn (string $key): ?string => is_string($query[$key] ?? null) && trim($query[$key]) !== '' ? trim($query[$key]) : null;

        $voltage = $pick('dien-ap');
        $capacity = $pick('dung-luong');
        $technology = $pick('cong-nghe');
        $forklift = $pick('xe');

        return [
            'dien-ap' => $voltage !== null && ctype_digit($voltage) && in_array((int) $voltage, $options['voltages'], true) ? $voltage : null,
            'dung-luong' => $capacity !== null && isset($options['capacities'][$capacity]) ? $capacity : null,
            'cong-nghe' => $technology !== null && isset($options['technologies'][$technology]) ? $technology : null,
            'xe' => $forklift !== null && $options['forklifts']->contains('slug', $forklift) ? $forklift : null,
        ];
    }

    /**
     * @param  Collection<string, string>  $specs
     * @param  list<string>  $labels
     */
    private function spec(Collection $specs, array $labels): ?string
    {
        foreach ($labels as $label) {
            $value = $specs->get($label);

            if (filled($value)) {
                return (string) $value;
            }
        }

        return null;
    }

    private function number(?string $text): ?int
    {
        if ($text === null || ! preg_match('/\d+/', str_replace('.', '', $text), $match)) {
            return null;
        }

        return (int) $match[0];
    }

    private function fromName(string $name, string $unit): ?int
    {
        return preg_match('/(\d+)\s*'.$unit.'\b/i', $name, $match) ? (int) $match[1] : null;
    }
}
