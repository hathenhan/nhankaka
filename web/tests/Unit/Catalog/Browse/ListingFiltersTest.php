<?php

namespace Tests\Unit\Catalog\Browse;

use App\Models\FilterGroup;
use App\Models\FilterOption;
use App\Services\Catalog\FacetBuilder;
use App\Services\Catalog\ListingFilters;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Tests\TestCase;

class ListingFiltersTest extends TestCase
{
    /**
     * @return Collection<int, FilterGroup>
     */
    private function filterGroups(): Collection
    {
        $make = function (int $id, string $code, array $slugs): FilterGroup {
            $group = new FilterGroup(['code' => $code, 'name' => $code]);
            $group->id = $id;
            $options = [];

            foreach ($slugs as $index => $slug) {
                $option = new FilterOption(['slug' => $slug, 'name' => strtoupper($slug)]);
                $option->id = $id * 10 + $index;
                $options[] = $option;
            }

            $group->setRelation('options', new Collection($options));

            return $group;
        };

        return new Collection([$make(1, 'con-lan', ['3d', '4d', '5d']), $make(2, 'ray', ['ray-l', 'ray-s']), $make(3, 'sort', ['x'])]);
    }

    public function test_parses_comma_and_array_values_and_drops_unknown_ones(): void
    {
        $filters = ListingFilters::fromRequest(Request::create('/x', 'GET', ['con-lan' => '5D, 3d,zz', 'ray' => ['ray-s'], 'mau' => 'do']), $this->filterGroups());

        $this->assertSame(['con-lan' => ['3d', '5d'], 'ray' => ['ray-s']], $filters->options);
        $this->assertSame(['con-lan' => [10, 12], 'ray' => [21]], $filters->optionIds);
        $this->assertTrue($filters->isFiltered());
        $this->assertSame(3, $filters->activeCount());
        $this->assertSame(['con-lan' => '3d,5d', 'ray' => 'ray-s'], $filters->query());
    }

    public function test_reserved_codes_never_become_filters(): void
    {
        $this->assertSame(['con-lan', 'ray', 'gia', 'thuong-hieu'], ListingFilters::filterKeys($this->filterGroups()));
    }

    public function test_price_ranges(): void
    {
        $this->assertSame([[10_000_000, 20_000_000], '10-20'], ListingFilters::parsePrice('10-20'));
        $this->assertSame([[50_000_000, null], '50-'], ListingFilters::parsePrice('50-'));
        $this->assertSame([[0, 5_000_000], '0-5'], ListingFilters::parsePrice('-5'));
        $this->assertSame([[500_000, 1_000_000], '0.5-1'], ListingFilters::parsePrice('0,5-1'));
        $this->assertSame([[10_000_000, 20_000_000], '10-20'], ListingFilters::parsePrice('20-10'));
        $this->assertSame([null, null], ListingFilters::parsePrice('abc'));
        $this->assertSame([null, null], ListingFilters::parsePrice('-'));
        $this->assertSame([null, null], ListingFilters::parsePrice(['1-2']));
    }

    public function test_sort_and_page_fall_back_to_defaults(): void
    {
        $filters = ListingFilters::fromRequest(Request::create('/x', 'GET', ['sort' => 'hack', 'page' => '-3']), $this->filterGroups());
        $this->assertSame(ListingFilters::SORT_FEATURED, $filters->sort);
        $this->assertSame(1, $filters->page);

        $rental = ListingFilters::fromRequest(Request::create('/x', 'GET', ['sort' => 'gia-giam']), $this->filterGroups(), null, ListingFilters::RENTAL_SORTS);
        $this->assertSame(ListingFilters::SORT_RENT_ASC, $rental->sort);
    }

    public function test_urls_without_one_value(): void
    {
        $filters = ListingFilters::fromRequest(Request::create('/x', 'GET', ['con-lan' => '3d,4d', 'gia' => '10-20', 'sort' => 'gia-tang']), $this->filterGroups());

        $this->assertSame('/ghe?con-lan=4d&gia=10-20&sort=gia-tang', $filters->url('/ghe', ['con-lan', '3d']));
        $this->assertSame('/ghe?con-lan=3d,4d&sort=gia-tang', $filters->url('/ghe', ['gia', null]));
        $this->assertSame('/ghe?con-lan=3d,4d&gia=10-20', $filters->url('/ghe', withSort: false));
    }

    public function test_price_buckets_snap_to_round_edges_and_skip_empty_ones(): void
    {
        $prices = [4_990_000, 8_500_000, 9_900_000, 12_000_000, 16_500_000, 24_900_000, 25_900_000, 28_900_000, 39_900_000, 47_900_000, 99_000_000];
        $buckets = FacetBuilder::buckets($prices);

        $this->assertGreaterThanOrEqual(3, count($buckets));
        $this->assertSame(count($prices), array_sum(array_column($buckets, 'count')));
        $this->assertStringStartsWith('Dưới', $buckets[0]['label']);
        $this->assertStringStartsWith('Từ', end($buckets)['label']);

        foreach ($buckets as $bucket) {
            [$range] = ListingFilters::parsePrice($bucket['key']);
            $this->assertNotNull($range);
            $this->assertGreaterThan(0, $bucket['count']);
        }

        $this->assertSame([], FacetBuilder::buckets([5_000_000]));
        $this->assertSame([], FacetBuilder::buckets([5_000_000, 5_000_000]));

        $custom = FacetBuilder::buckets([], '3-4', [3_000_000, 4_000_000]);
        $this->assertSame([['key' => '3-4', 'label' => '3 triệu – 4 triệu', 'count' => 0, 'selected' => true]], $custom);
    }
}
