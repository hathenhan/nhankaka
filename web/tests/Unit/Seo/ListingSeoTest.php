<?php

namespace Tests\Unit\Seo;

use App\Services\Seo\ListingSeo;
use App\Support\Seo\SeoData;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ListingSeoTest extends TestCase
{
    private const BASE = '/ghe-massage';

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://shop.test']);
    }

    /**
     * @return array<string, array{0: string, 1: int, 2: int, 3: string, 4: bool, 5: ?string, 6: ?string, 7: ?string}>
     */
    public static function decisions(): array
    {
        $base = 'https://shop.test/ghe-massage';

        // query, current page, last page, canonical, noindex, prev, next, title suffix
        return [
            'plain page 1' => ['', 1, 5, $base, false, null, $base.'?page=2', null],
            'page=1 canonicalises to the base' => ['page=1', 1, 5, $base, false, null, $base.'?page=2', null],
            'page 2' => ['page=2', 2, 5, $base.'?page=2', false, $base, $base.'?page=3', ' – Trang 2'],
            'page 3' => ['page=3', 3, 5, $base.'?page=3', false, $base.'?page=2', $base.'?page=4', ' – Trang 3'],
            'last page' => ['page=5', 5, 5, $base.'?page=5', false, $base.'?page=4', null, ' – Trang 5'],
            'single page' => ['', 1, 1, $base, false, null, null, null],
            'unknown params are ignored' => ['page=2&utm_source=x&foo=bar', 2, 5, $base.'?page=2', false, $base, $base.'?page=3', ' – Trang 2'],
            'filter on page 1' => ['con-lan=4d', 1, 5, $base, true, null, null, null],
            'filter on page 2' => ['con-lan=4d&page=2', 2, 5, $base, true, null, null, ' – Trang 2'],
            'array filter' => ['thuong-hieu[]=toshiko', 1, 5, $base, true, null, null, null],
            'non-default sort' => ['sort=gia-tang', 1, 5, $base, true, null, null, null],
            'default sort is not a variant' => ['sort=default', 1, 5, $base, false, null, $base.'?page=2', null],
            'empty filter value' => ['con-lan=&sort=', 1, 5, $base, false, null, $base.'?page=2', null],
            'unlisted key is not a filter' => ['mau=do', 1, 5, $base, false, null, $base.'?page=2', null],
        ];
    }

    #[DataProvider('decisions')]
    public function test_decision_table(string $query, int $page, int $lastPage, string $canonical, bool $noindex, ?string $prev, ?string $next, ?string $titleSuffix): void
    {
        $request = Request::create(self::BASE.($query === '' ? '' : '?'.$query));
        $paginator = new LengthAwarePaginator(array_fill(0, 12, 'x'), $lastPage * 12, 12, $page);
        $seo = SeoData::make('Ghế massage chính hãng', 'Mô tả.');

        $returned = ListingSeo::apply($seo, $request, self::BASE, $paginator, ['con-lan', 'thuong-hieu']);

        $this->assertSame($seo, $returned);
        $this->assertSame($canonical, $seo->getCanonical());
        $this->assertSame($noindex, $seo->isNoindex());
        $this->assertSame($noindex ? 'noindex, follow' : SeoData::ROBOTS_INDEX, $seo->getRobots());
        $this->assertSame($prev, $seo->getPrev());
        $this->assertSame($next, $seo->getNext());
        $this->assertSame('Ghế massage chính hãng'.$titleSuffix, $seo->getBaseTitle());
    }

    public function test_title_suffix_is_not_added_twice(): void
    {
        $seo = SeoData::make('Ghế massage – Trang 2');

        ListingSeo::apply($seo, Request::create('/ghe-massage?page=2'), self::BASE, new LengthAwarePaginator([], 40, 12, 2), []);

        $this->assertSame('Ghế massage – Trang 2', $seo->getBaseTitle());
    }

    public function test_base_url_may_carry_a_query_or_be_absolute(): void
    {
        $seo = SeoData::make('Tin tức');

        ListingSeo::apply($seo, Request::create('/tin-tuc?page=2'), 'https://shop.test/tin-tuc?x=1', new LengthAwarePaginator([], 40, 12, 2), []);

        $this->assertSame('https://shop.test/tin-tuc?page=2', $seo->getCanonical());
        $this->assertSame('https://shop.test/tin-tuc', $seo->getPrev());
    }

    public function test_simple_paginator_and_custom_default_sort(): void
    {
        $seo = SeoData::make('Tin tức');
        $paginator = new Paginator(array_fill(0, 11, 'x'), 10, 1);

        ListingSeo::apply($seo, Request::create('/tin-tuc?sort=moi-nhat'), '/tin-tuc', $paginator, [], 'moi-nhat');

        $this->assertFalse($seo->isNoindex());
        $this->assertSame('https://shop.test/tin-tuc?page=2', $seo->getNext());
    }

    public function test_page_url_helper(): void
    {
        $this->assertSame('/a', ListingSeo::pageUrl('/a', 1));
        $this->assertSame('/a?page=4', ListingSeo::pageUrl('/a?sort=x', 4));
    }
}
