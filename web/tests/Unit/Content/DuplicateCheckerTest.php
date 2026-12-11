<?php

namespace Tests\Unit\Content;

use App\Services\Content\DuplicateChecker;
use PHPUnit\Framework\TestCase;

class DuplicateCheckerTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/dupcheck-test-'.bin2hex(random_bytes(6));
        mkdir($this->dir.'/corpus', 0777, true);
        mkdir($this->dir.'/cache', 0777, true);

        $this->writeCorpus([
            [
                'slug' => 'mot hai ba bon nam sau bay',
                'source_url' => 'https://example.test/mot-hai-ba-bon-nam',
                'name' => 'Ghế massage toàn thân Toshiko T9',
                'content_html' => '<p>Ghế massage <strong>toàn thân</strong> giúp thư giãn &amp; giảm mỏi vai gáy sau giờ làm việc.</p>',
                'faqs' => [['question' => 'Bảo hành bao lâu?', 'answer' => 'Động cơ được bảo hành mười năm tại nhà.']],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->files($this->dir)) as $path) {
            is_dir($path) ? rmdir($path) : unlink($path);
        }

        parent::tearDown();
    }

    public function test_words_strip_tags_decode_entities_normalise_and_lowercase(): void
    {
        $decomposed = "Ghe\u{0302}\u{0301} MASSAGE"; // "Ghế" written with combining marks

        $this->assertSame(['ghế', 'massage'], DuplicateChecker::words($decomposed));
        $this->assertSame(['a', 'b', 'c', 'd', '5', 'e'], DuplicateChecker::words('<p>A<br>b</p>&nbsp;C &amp; d-5 <em>e</em>'));
        $this->assertSame([], DuplicateChecker::words(null));
    }

    public function test_texts_of_skips_url_slug_and_image_keys(): void
    {
        $texts = DuplicateChecker::textsOf([
            'slug' => 'a-b', 'url' => 'u', 'image' => 'i', 'images' => [['url' => 'x', 'alt' => 'Ảnh']],
            'title' => 'Tiêu đề', 'faqs' => [['question' => 'Q', 'answer' => 'A']], 'price' => 5,
        ]);

        $this->assertSame(['Tiêu đề', 'Q', 'A'], $texts);
    }

    public function test_identical_text_is_fully_contained(): void
    {
        $report = $this->checker()->check(['Ghế massage toàn thân giúp thư giãn & giảm mỏi vai gáy sau giờ làm việc.']);

        $this->assertSame(11, $report->shingles);
        $this->assertSame(11, $report->copied);
        $this->assertSame(100.0, $report->containment());
        $this->assertSame(15, $report->longestRun);
        $this->assertSame('ghế massage toàn thân giúp thư giãn giảm mỏi vai gáy sau giờ làm việc', $report->runText);
        $this->assertFalse($report->passes());
    }

    public function test_new_text_passes_and_partial_overlap_is_measured(): void
    {
        $fresh = $this->checker()->check(['Một đoạn văn hoàn toàn mới viết riêng cho cửa hàng.']);
        $this->assertSame(0, $fresh->copied);
        $this->assertSame(0, $fresh->longestRun);
        $this->assertTrue($fresh->passes());

        // 7 copied words among 22: 3 of 18 shingles hit, run of 7 words.
        $partial = $this->checker()->check(['Hôm nay trời đẹp nên chúng tôi viết rằng động cơ được bảo hành mười năm cho mọi người cùng biết rõ']);
        $this->assertSame(18, $partial->shingles);
        $this->assertSame(3, $partial->copied);
        $this->assertEqualsWithDelta(16.67, $partial->containment(), 0.01);
        $this->assertSame(7, $partial->longestRun);
        $this->assertSame('động cơ được bảo hành mười năm', $partial->runText);
        $this->assertSame(['shingles' => 18, 'copied' => 3, 'containment' => 16.7, 'longest_run' => 7, 'run_text' => 'động cơ được bảo hành mười năm'], $partial->toArray());
        $this->assertFalse($partial->passes(10, 12));
        $this->assertTrue($partial->passes(20, 12));
        $this->assertFalse($partial->passes(20, 6));
    }

    public function test_shingles_do_not_span_separate_texts(): void
    {
        // Joined, these two texts would be eight copied words.
        $report = $this->checker()->check(['massage toàn thân giúp', 'thư giãn giảm mỏi']);

        $this->assertSame(0, $report->shingles);
        $this->assertSame(0, $report->copied);
        $this->assertSame(0.0, $report->containment());
    }

    public function test_ignored_facts_are_cut_out_before_shingling(): void
    {
        $text = 'Ghế massage toàn thân Toshiko T9 có mặt tại cửa hàng mới.';

        $plain = $this->checker()->check([$text]);
        $this->assertSame(8, $plain->shingles);
        $this->assertSame(2, $plain->copied);

        $ignored = $this->checker()->check([$text], ['Ghế massage toàn thân Toshiko T9', null, '']);
        $this->assertSame(0, $ignored->copied);
        $this->assertSame(2, $ignored->shingles); // "có mặt tại cửa hàng mới" = 6 words
    }

    public function test_corpus_is_cached_by_file_hash(): void
    {
        $checker = $this->checker();
        $expected = array_unique([
            ...DuplicateChecker::shingles('Ghế massage toàn thân Toshiko T9'),
            ...DuplicateChecker::shingles('Ghế massage toàn thân giúp thư giãn & giảm mỏi vai gáy sau giờ làm việc'),
            ...DuplicateChecker::shingles('Động cơ được bảo hành mười năm tại nhà'),
        ]);
        $this->assertSame(count($expected), $checker->corpusSize());

        $cached = glob($this->dir.'/cache/content-duplicates-*.txt');
        $this->assertCount(1, $cached);

        // A second checker reads the cache file instead of the corpus.
        file_put_contents($cached[0], 'mot hai ba bon nam');
        $this->assertSame(1, $this->checker()->corpusSize());

        // Changing the corpus changes the key: rebuilt, old cache removed.
        $this->writeCorpus([['content_html' => 'một hai ba bốn năm sáu']]);
        $this->assertSame(2, $this->checker()->corpusSize());
        $this->assertCount(1, glob($this->dir.'/cache/content-duplicates-*.txt'));
        $this->assertNotSame($cached, glob($this->dir.'/cache/content-duplicates-*.txt'));
    }

    private function checker(): DuplicateChecker
    {
        return new DuplicateChecker($this->dir.'/corpus', $this->dir.'/cache', ['products']);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function writeCorpus(array $rows): void
    {
        file_put_contents($this->dir.'/corpus/products.json', json_encode($rows, JSON_UNESCAPED_UNICODE));
    }

    /**
     * @return list<string>
     */
    private function files(string $dir): array
    {
        $out = [$dir];

        foreach (glob($dir.'/*') ?: [] as $path) {
            array_push($out, ...(is_dir($path) ? $this->files($path) : [$path]));
        }

        return $out;
    }
}
