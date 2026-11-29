<?php

namespace Tests\Feature\Seed;

use Database\Seeders\Support\Snapshot;
use Database\Seeders\Support\ToshikoMapping;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SnapshotHelpersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Snapshot::flush();
    }

    protected function tearDown(): void
    {
        Snapshot::flush();

        parent::tearDown();
    }

    public function test_keyword_list_short_descriptions_are_replaced(): void
    {
        $keywords = 'Ghế massage, ghế mát xa, ghế massage toàn thân, ghế massage gia đình, ghế massage 3D, ghế massage 4D, ghế massage giá rẻ, ghế massage cao cấp';

        $this->assertSame('Meta mô tả.', Snapshot::shortDescription($keywords, 'Meta mô tả.', '<p>Đoạn đầu.</p>'));
        $this->assertSame('Đoạn đầu của bài.', Snapshot::shortDescription($keywords, '', '<p>Đoạn <strong>đầu</strong> của bài.</p>'));
        $this->assertSame('Một câu hẳn hoi, có vài dấu phẩy.', Snapshot::shortDescription('Một câu hẳn hoi, có vài dấu phẩy.', 'Meta', null));
        $this->assertSame(
            'Xe đạp tập chắc chắn, êm ái.',
            Snapshot::shortDescription('Xe đạp tập chắc chắn, êm ái. Xe đạp thể dục, xe đạp trong nhà, xe đạp tập, xe đạp tại chỗ, máy đạp xe', 'Meta', null)
        );
    }

    public function test_internal_links_are_rewritten_and_external_ones_kept(): void
    {
        $html = '<p><a href="https://toshiko.vn/ghe-massage-gia-re">a</a> <a href="https://toshiko.vn/ghe-massage/ghe-massage-toshiko-t90#x">b</a>'
            .' <a href="https://toshiko.vn/tin-tuc/khong-co-bai-nay">c</a> <a href="https://www.who.int/news">d</a>'
            .' <a href="https://toshiko.vn/chinh-sach-bao-hanh">e</a> <a href="https://toshiko.vn/">f</a></p>';

        $out = Snapshot::html($html);

        $this->assertStringContainsString('href="/ghe-massage/ghe-massage-pho-thong"', $out);
        $this->assertStringContainsString('href="/ghe-massage/ghe-massage-toshiko-t90"', $out);
        $this->assertStringContainsString('href="https://toshiko.vn/tin-tuc/khong-co-bai-nay"', $out);
        $this->assertStringContainsString('href="https://www.who.int/news"', $out);
        $this->assertStringContainsString('href="/chinh-sach-bao-hanh"', $out);
        $this->assertStringContainsString('href="/"', $out);
    }

    public function test_downloaded_images_win_over_remote_urls_only_when_the_file_exists(): void
    {
        Storage::fake('public');

        $map = is_file(Snapshot::path('image-map.json')) ? json_decode((string) file_get_contents(Snapshot::path('image-map.json')), true) : [];

        if ($map === []) {
            $this->markTestSkipped('image-map.json is machine-specific and not present.');
        }

        $url = array_key_first($map);
        $this->assertSame($url, Snapshot::image($url), 'file missing on the disk: remote URL stays');

        Storage::disk('public')->put($map[$url], 'x');
        Snapshot::flush();

        $this->assertSame($map[$url], Snapshot::image($url));
        $this->assertNull(Snapshot::image(null));
        $this->assertSame('https://example.test/a.jpg', Snapshot::image('https://example.test/a.jpg'));
    }

    public function test_every_snapshot_product_gets_a_category_of_the_new_tree(): void
    {
        $parents = ToshikoMapping::parents();
        $roots = ['ghe-massage', 'may-chay-bo', 'xe-dap-tap', 'may-massage', 'phong-xong-hoi', 'thiet-bi-ho-tro', 'dung-cu-the-thao'];

        foreach (Snapshot::read('products') as $product) {
            $placement = ToshikoMapping::placement($product);

            $this->assertTrue(isset($parents[$placement['category']]) || in_array($placement['category'], $roots, true), $product['slug']);

            foreach ($placement['extra'] as $extra) {
                $this->assertArrayHasKey($extra, $parents);
            }
        }

        $byName = static fn (string $slug): array => ToshikoMapping::placement(collect(Snapshot::read('products'))->firstWhere('slug', $slug));

        $this->assertSame('phong-xong-hoi', $byName('phong-xong-hoi-sauna-box-toshiko-s1')['category']);
        $this->assertSame('ghe-nang-ha-benh-nhan', $byName('ghe-nang-ha-da-nang-toshiko-p1')['category']);
        $this->assertSame('xe-lan-da-nang', $byName('xe-lan-ket-hop-giuong-4-trong-1-toshiko-p9')['category']);
        $this->assertSame('may-massage-mat', $byName('may-massage-mat-toshiko-m3')['category']);
        $this->assertSame('dung-cu-the-thao', $byName('may-gap-bung-toshiko-gb01')['category']);
        $this->assertSame(['ghe-massage-nhat-ban', 'ghe-massage-cao-cap'], collect($byName('ghe-massage-toshiko-sakura-anmaohiv')['extra'])->sortDesc()->values()->all());
    }
}
