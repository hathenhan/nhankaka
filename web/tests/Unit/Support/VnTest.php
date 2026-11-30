<?php

namespace Tests\Unit\Support;

use App\Support\Vn;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VnTest extends TestCase
{
    /**
     * @return array<string, array{0: string|null, 1: string|null}>
     */
    public static function phoneNormalisationProvider(): array
    {
        return [
            'already normalised' => ['0981580000', '0981580000'],
            'dots' => ['0981.580.000', '0981580000'],
            'spaces' => ['098 158 0000', '0981580000'],
            'dashes' => ['098-158-0000', '0981580000'],
            'plus 84' => ['+84981580000', '0981580000'],
            'plus 84 with spaces' => ['+84 981 580 000', '0981580000'],
            'bare 84' => ['84981580000', '0981580000'],
            '0084 prefix' => ['0084981580000', '0981580000'],
            'plus 84 keeping trunk zero' => ['+84 (0) 981 580 000', '0981580000'],
            'parentheses' => ['(024) 3856 1234', '02438561234'],
            'landline with +84' => ['+84 24 3856 1234', '02438561234'],
            'non-breaking space' => ["0981\u{00A0}580\u{00A0}000", '0981580000'],
            'surrounding whitespace' => ["  0981580000\n", '0981580000'],
            'number starting with 84 but too short for a country code' => ['8412345', '8412345'],
            'letters are kept so validation can reject them' => ['0981abc000', '0981abc000'],
            'empty string' => ['', null],
            'only separators' => [' .- ', null],
            'null' => [null, null],
        ];
    }

    #[DataProvider('phoneNormalisationProvider')]
    public function test_normalize_phone(?string $input, ?string $expected): void
    {
        $this->assertSame($expected, Vn::normalizePhone($input));
    }

    /**
     * @return array<string, array{0: string|null, 1: bool}>
     */
    public static function phoneValidationProvider(): array
    {
        return [
            'viettel 09x' => ['0981580000', true],
            'viettel 03x' => ['0356789012', true],
            'mobifone 07x' => ['0776543210', true],
            'vinaphone 08x' => ['0812345678', true],
            'vietnamobile 05x' => ['0561234567', true],
            'formatted mobile' => ['+84 981.580.000', true],
            'hanoi landline, 11 digits' => ['02438561234', true],
            'landline, 10 digits' => ['0283856123', true],
            'formatted landline' => ['(028) 3856 1234', true],
            'old 11-digit mobile 012x' => ['01234567890', false],
            'unassigned 04x prefix' => ['0412345678', false],
            'unassigned 06x prefix' => ['0612345678', false],
            'too short' => ['098158000', false],
            'too long mobile' => ['09815800001', false],
            'landline too long' => ['024385612345', false],
            'missing leading zero' => ['981580000', false],
            'letters' => ['0981abc000', false],
            'empty' => ['', false],
            'null' => [null, false],
        ];
    }

    #[DataProvider('phoneValidationProvider')]
    public function test_is_valid_phone(?string $input, bool $expected): void
    {
        $this->assertSame($expected, Vn::isValidPhone($input));
    }

    public function test_unaccent_strips_every_vietnamese_diacritic(): void
    {
        $lower = 'àáảãạăằắẳẵặâầấẩẫậđèéẻẽẹêềếểễệìíỉĩịòóỏõọôồốổỗộơờớởỡợùúủũụưừứửữựỳýỷỹỵ';
        $expected = str_repeat('a', 17).'d'.str_repeat('e', 11).str_repeat('i', 5).str_repeat('o', 17).str_repeat('u', 11).str_repeat('y', 5);

        $this->assertSame($expected, Vn::unaccent($lower));
        $this->assertSame(strtoupper($expected), Vn::unaccent(mb_strtoupper($lower, 'UTF-8')));
    }

    public function test_unaccent_keeps_case_spacing_and_non_vietnamese_text(): void
    {
        $this->assertSame('Ghe massage Toshiko T90 - 27.990.000d', Vn::unaccent('Ghế massage Toshiko T90 - 27.990.000đ'));
        $this->assertSame('Da Nang, DAK LAK', Vn::unaccent('Đà Nẵng, ĐẮK LẮK'));
        $this->assertSame('', Vn::unaccent(''));
        $this->assertSame('ASCII only 123 !?', Vn::unaccent('ASCII only 123 !?'));
    }

    public function test_unaccent_handles_decomposed_input(): void
    {
        // "Máy chạy bộ" typed on macOS / copied from some PDFs arrives in NFD form.
        $decomposed = \Normalizer::normalize('Máy chạy bộ Đường Trường', \Normalizer::FORM_D);

        $this->assertNotSame('Máy chạy bộ Đường Trường', $decomposed);
        $this->assertSame('May chay bo Duong Truong', Vn::unaccent($decomposed));

        // Hand-built sequences: base letter + combining marks, and precomposed + combining tone.
        $this->assertSame('a', Vn::unaccent("a\u{0306}\u{0301}"));
        $this->assertSame('o', Vn::unaccent("\u{01A1}\u{0323}"));
        $this->assertSame('E', Vn::unaccent("\u{00CA}\u{0303}"));
    }

    public function test_slug(): void
    {
        $this->assertSame('ghe-massage-toshiko-t90', Vn::slug('Ghế massage Toshiko T90'));
        $this->assertSame('thue-xe-nang-dien', Vn::slug('  Thuê xe nâng điện  '));
        $this->assertSame('duong-dien-bien-phu-da-nang', Vn::slug('Đường Điện Biên Phủ, Đà Nẵng'));
        // Same convention as the live site: punctuation is dropped, not turned into a dash.
        $this->assertSame('ghe-massage-35d-toshiko-t88-pro', Vn::slug('Ghế massage 3.5D Toshiko T88 Pro'));
        $this->assertSame('pin-lithium-48v100ah', Vn::slug('Pin Lithium 48V/100Ah'));
        $this->assertSame('', Vn::slug(''));
    }

    public function test_search_text(): void
    {
        $this->assertSame('may chay bo toshiko x9', Vn::searchText('Máy  chạy bộ', ' TOSHIKO   X9 '));
        $this->assertSame('ghe massage tsk-t90 t90', Vn::searchText('Ghế massage', 'TSK-T90', 'T90'));
        $this->assertSame('xe nang dien', Vn::searchText("Xe\tnâng\nđiện", null, ''));
        $this->assertSame('', Vn::searchText());
        $this->assertSame('', Vn::searchText(null, '   '));
    }

    public function test_search_text_makes_accented_and_plain_spellings_equal(): void
    {
        $this->assertSame(Vn::searchText('may chay bo'), Vn::searchText('Máy Chạy Bộ'));
        $this->assertSame(Vn::searchText('PHONG XONG HOI'), Vn::searchText('phòng xông hơi'));
    }

    public function test_in_sentence_lowers_only_a_common_noun(): void
    {
        $this->assertSame('xe nâng stacker điện 1 tấn FLT-ST10', Vn::inSentence('Xe nâng stacker điện 1 tấn FLT-ST10'));
        $this->assertSame('máy làm đá viên 30 kg/ngày', Vn::inSentence('Máy làm đá viên 30 kg/ngày'));
        $this->assertSame('Toshiko T21 Pro', Vn::inSentence('Toshiko T21 Pro'));
        $this->assertSame('LED cảm ứng', Vn::inSentence('LED cảm ứng'));
        $this->assertSame('T63 bản đặc biệt', Vn::inSentence('T63 bản đặc biệt'));
        $this->assertSame('', Vn::inSentence('  '));
    }

    public function test_format_phone_groups_digits_for_reading(): void
    {
        $this->assertSame('0981 580 000', Vn::formatPhone('0981580000'));
        $this->assertSame('0981 580 000', Vn::formatPhone('+84 981.580.000'));
        $this->assertSame('028 3812 3456', Vn::formatPhone('02838123456'));
        $this->assertSame('1900 123 456', Vn::formatPhone('1900123456'));
        $this->assertSame('Liên hệ', Vn::formatPhone(' Liên hệ '));
        $this->assertSame('', Vn::formatPhone(null));
    }
}
