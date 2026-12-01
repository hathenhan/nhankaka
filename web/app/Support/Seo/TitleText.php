<?php

namespace App\Support\Seo;

/**
 * Plain-text title helpers shared by {@see SeoData} and `App\Services\Seo\MetaDefaults`.
 *
 * - {@see self::fit()}: a `<title>` of at most N characters. Trailing " | …" / " – …" parts go
 *   first, then a trailing clause after ", " / ": " / "; ", then a cut at a word boundary. A cut
 *   never splits a word, so a model code ("CPD20", "RB-20", "T90") or a number ("2,5") stays
 *   whole; a number whose unit was cut off ("… 2" of "2 tấn") is dropped with it, and the result
 *   never ends on a connector ("và", "cho", "của", "với", "-", "–", "|", ":"…).
 * - {@see self::rental()} / {@see self::lowerGeneric()}: "Thuê xe nâng tay điện 2 tấn" but
 *   "Thuê Toshiko T90": only a generic category word right after "Thuê" / "Cho thuê" loses its
 *   capital, never a brand or a model.
 */
final class TitleText
{
    /**
     * Words that cannot end a title (lower case).
     *
     * @var list<string>
     */
    public const CONNECTORS = [
        'và', 'của', 'cho', 'với', 'để', 'là', 'có', 'tại', 'từ', 'trong', 'theo', 'hoặc', 'các', 'những', 'một',
        'dành', 'về', 'khi', 'bằng', 'như', 'giữa', 'trên', 'dưới', 'đến', 'tới', 'qua', 'mà', 'nhưng', 'thì', 'nên',
        'cùng', 'kèm', 'vì', 'do', 'nếu', 'hay', 'ở', 'gồm', 'bao',
        'the', 'and', 'for', 'of', 'to', 'in', 'with', 'or', 'by',
        '&', '+', '-', '–', '—', '|', '/', ',', ':', ';',
    ];

    /**
     * Words that open a clause: a cut inside that clause falls back to just before them.
     *
     * @var list<string>
     */
    private const CLAUSE_WORDS = ['và', 'hoặc', 'có', 'kèm', 'với', 'cho', 'dành', 'để', 'khi', 'tại', 'and', 'with', 'for'];

    /**
     * Words after a number that belong to it ("2 tấn", "20 năm", "15 inch"): when such a word is
     * cut off, the number goes too. A number followed by anything else ("Toshiko 7000 Pro") is a
     * model number and stays.
     *
     * @var list<string>
     */
    private const UNITS = [
        'tấn', 'tạ', 'kg', 'g', 'gram', 'năm', 'tháng', 'tuần', 'ngày', 'giờ', 'phút', 'giây', 'inch', 'in', 'lít', 'l',
        'ml', 'w', 'kw', 'v', 'ah', 'mah', 'kwh', 'mm', 'cm', 'm', 'm2', 'm²', 'm3', 'km', 'km/h', 'triệu', 'tỷ', 'nghìn',
        'ngàn', 'đồng', 'đ', 'vnđ', '%', 'tuổi', 'người', 'chỗ', 'cái', 'chiếc', 'bộ', 'chế', 'chương', 'bài', 'bước',
        'cách', 'lý', 'mẹo', 'sai', 'điều', 'loại', 'mẫu', 'kiểu', 'vòng', 'cấp', 'lớp', 'tầng', 'hp', 'rpm', 'độ', 'lần',
        'x', 'mét', 'phần', 'số',
    ];

    /**
     * First words of generic product / category names ("Xe nâng…", "Máy làm đá…"), lower case.
     * Only these lose their capital after "Thuê" / "Cho thuê"; anything else may be a brand.
     *
     * @var list<string>
     */
    public const GENERIC_WORDS = [
        'xe', 'máy', 'ghế', 'bộ', 'pin', 'ắc', 'bình', 'sạc', 'phòng', 'bồn', 'thiết', 'dụng', 'đai', 'gối', 'súng',
        'đệm', 'nệm', 'giường', 'tủ', 'bàn', 'cân', 'kệ', 'giá', 'dàn', 'giàn', 'tạ', 'thảm', 'lều', 'khung', 'xà', 'túi',
        'gậy', 'dây', 'đèn', 'quạt', 'bếp', 'tấm', 'ống', 'bơm', 'bánh', 'lốp', 'càng', 'phụ', 'linh', 'thanh', 'hệ',
        'trạm', 'cột', 'xích', 'con', 'vỏ', 'đầu', 'dầu', 'nồi', 'buồng', 'lò', 'màn', 'thùng', 'pallet', 'thang',
    ];

    /**
     * At most $limit characters (see the class comment). No ellipsis: search results add their own.
     */
    public static function fit(string $title, int $limit = SeoData::TITLE_LIMIT): string
    {
        $title = trim(preg_replace('/\s+/u', ' ', $title) ?? $title);

        if (mb_strlen($title) <= $limit) {
            return $title;
        }

        $head = mb_substr($title, 0, $limit + 1);

        // 1. Trailing " | …" / " – …" parts (site names, slogans) when at least half survives.
        foreach ([' | ', ' – ', ' — ', ' - '] as $separator) {
            $at = mb_strrpos($head, $separator);

            if ($at !== false && $at >= intdiv($limit, 2)) {
                return self::clean(self::dropOpenBracket(mb_substr($title, 0, $at), $limit));
            }
        }

        // 2. A trailing clause after ", " / "; " / ": " when two thirds survive.
        foreach ([', ', '; ', ': '] as $separator) {
            // +2: a separator right after the limit still allows a cut at exactly $limit characters.
            $at = mb_strrpos(mb_substr($title, 0, $limit + 2), $separator);

            if ($at !== false && $at >= intdiv($limit * 2, 3)) {
                return self::clean(self::dropOpenBracket(mb_substr($title, 0, $at), $limit));
            }
        }

        // 3. A cut at a word boundary.
        return self::truncate($title, $limit);
    }

    /**
     * Cut at a word boundary within $limit characters: no split word, no number without its unit,
     * no trailing connector; a clause cut in the middle ("… và nhận biết tập", "… có màn") is
     * dropped back to the word that opened it when two thirds of the limit survive.
     */
    public static function truncate(string $text, int $limit): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);

        if ($limit <= 0) {
            return '';
        }

        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        $words = explode(' ', $text);
        $kept = [];
        $length = -1;

        foreach ($words as $word) {
            if ($length + 1 + mb_strlen($word) > $limit) {
                // "hãng," fits without its comma: keep the word, the comma would be trimmed anyway.
                $bare = rtrim($word, ',.;:!?');

                if ($bare !== $word && $bare !== '' && $length + 1 + mb_strlen($bare) <= $limit) {
                    $kept[] = $bare;
                }

                break;
            }

            $kept[] = $word;
            $length += 1 + mb_strlen($word);
        }

        if ($kept === []) {
            // One word longer than the limit (a URL, a code): a hard cut is all there is.
            return self::clean(mb_substr($text, 0, $limit));
        }

        $next = $words[count($kept)] ?? null;

        // A number whose unit was cut off.
        if ($next !== null && self::isNumber(end($kept)) && in_array(mb_strtolower(rtrim($next, ',.;:!?)')), self::UNITS, true)) {
            array_pop($kept);
        }

        // A clause cut in the middle ("… có màn", "… và nhận biết tập"): keep the text before the
        // word that opened it, when two thirds of the limit survive.
        $min = intdiv($limit * 2, 3);

        for ($i = count($kept) - 1; $i > 0; $i--) {
            if (in_array(mb_strtolower($kept[$i]), self::CLAUSE_WORDS, true) && mb_strlen(implode(' ', array_slice($kept, 0, $i))) >= $min) {
                $kept = array_slice($kept, 0, $i);

                break;
            }
        }

        $kept = explode(' ', self::dropOpenBracket(implode(' ', $kept), $limit));

        while ($kept !== [] && (self::isConnector(end($kept)) || self::isNumber(end($kept)) && count($kept) > 1 && self::isConnector($kept[count($kept) - 2]))) {
            array_pop($kept);
        }

        return self::clean(implode(' ', $kept));
    }

    /**
     * "Thuê" / "Cho thuê" + name, the name's first word lower-cased only when it is a generic
     * category word: rental('Xe nâng tay điện 2 tấn') = "Thuê xe nâng tay điện 2 tấn",
     * rental('Toshiko T90') = "Thuê Toshiko T90". A name that already starts with "Thuê" / "Cho
     * thuê" keeps its own prefix (only the word after it is normalised).
     *
     * @param  list<string>  $generic  more generic first words, e.g. the first word of the category name
     */
    public static function rental(string $name, string $prefix = 'Thuê', array $generic = []): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);

        if (preg_match('/^(cho thuê|thuê)\s+(.+)$/iu', $name, $match) === 1) {
            return self::capitalize($match[1]).' '.self::lowerGeneric($match[2], $generic);
        }

        return $prefix.' '.self::lowerGeneric($name, $generic);
    }

    /**
     * A title that starts with "Thuê …" / "Cho thuê …": the generic word after it is lower-cased
     * ("Cho thuê Xe nâng điện" → "Cho thuê xe nâng điện"). Any other text is returned unchanged.
     */
    public static function normalizeRental(string $title): string
    {
        return preg_match('/^(cho thuê|thuê)\s+\S/iu', $title) === 1 ? self::rental($title) : $title;
    }

    /**
     * Lower-case the first letter of the first word when that word is generic ("Xe", "Máy",
     * "Ghế"…) and written "Xxxx"; a brand, a model, an all-caps word or a name in Title Case
     * ("Xe Nâng Điện": not decidable without a dictionary) is left as it is.
     *
     * @param  list<string>  $generic
     */
    public static function lowerGeneric(string $name, array $generic = []): string
    {
        $words = explode(' ', trim($name));
        $first = $words[0];
        $capitalized = static fn (?string $word): bool => $word !== null && preg_match('/^\p{Lu}\p{Ll}+$/u', $word) === 1;

        if (preg_match('/^\p{Lu}\p{Ll}*$/u', $first) !== 1) {
            return $name;
        }

        // "Xe Nâng Điện", "Ghế Massage Toshiko T21": Title Case cannot be told apart from a brand
        // ("Xe Toshiko FB25" is fine), so such a name is left exactly as written.
        if ($capitalized($words[1] ?? null) && $capitalized($words[2] ?? null)) {
            return $name;
        }

        $known = [...self::GENERIC_WORDS, ...array_map(static fn (string $word): string => mb_strtolower(trim($word)), $generic)];

        if (! in_array(mb_strtolower($first), $known, true)) {
            return $name;
        }

        return mb_strtolower(mb_substr($name, 0, 1)).mb_substr($name, 1);
    }

    /**
     * "Toshiko Trung An - Đồng Tháp (Địa chỉ cũ TP Mỹ Tho" → "Toshiko Trung An - Đồng Tháp": a
     * bracket whose closing half was cut off goes, when a third of the limit remains before it.
     */
    private static function dropOpenBracket(string $text, int $limit): string
    {
        $open = mb_strrpos($text, '(');

        if ($open === false || mb_strpos($text, ')', $open) !== false || $open < intdiv($limit, 3)) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, $open));
    }

    private static function isConnector(string $word): bool
    {
        return in_array(mb_strtolower(rtrim($word, ',.;:')), self::CONNECTORS, true) || preg_match('/^[\p{P}\p{S}]+$/u', $word) === 1;
    }

    private static function isNumber(string $word): bool
    {
        return preg_match('/^[\d][\d.,]*$/u', rtrim($word, ',.;:')) === 1;
    }

    private static function capitalize(string $text): string
    {
        $text = mb_strtolower($text);

        return mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }

    private static function clean(string $text): string
    {
        return rtrim($text, " \t,.;:!?|–—-/&+(");
    }
}
