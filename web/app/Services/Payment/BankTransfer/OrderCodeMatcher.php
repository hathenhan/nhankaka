<?php

namespace App\Services\Payment\BankTransfer;

use App\Models\Order;

/**
 * Finds the order a bank transfer belongs to from its free-text content.
 *
 * Customers type the code in any case and banks reformat the content (prefixes,
 * extra spaces, dashes or dots, text glued on both sides), so the text is
 * reduced to upper-case letters and digits and searched for the shape of an
 * order code: "DH" + yymmdd + 5 characters ("DH251129-4F7K2", written with or
 * without the dash). A code typed exactly as stored is matched as a whole word
 * too, which also covers codes of another shape.
 */
final class OrderCodeMatcher
{
    /**
     * Candidates looked up per transfer.
     */
    private const MAX_CANDIDATES = 20;

    public function find(?string ...$texts): ?Order
    {
        $candidates = [];

        foreach ($texts as $text) {
            if (is_string($text) && $text !== '') {
                array_push($candidates, ...self::candidates($text));
            }
        }

        $candidates = array_slice(array_values(array_unique($candidates)), 0, self::MAX_CANDIDATES);

        if ($candidates === []) {
            return null;
        }

        $orders = Order::query()->whereIn('code', $candidates)->get()->keyBy('code');

        // First code in reading order wins.
        foreach ($candidates as $code) {
            if ($orders->has($code)) {
                return $orders->get($code);
            }
        }

        return null;
    }

    /**
     * Possible order codes in a text, in the stored form, in reading order.
     *
     * @return list<string>
     */
    public static function candidates(string $text): array
    {
        $upper = strtoupper($text);
        $compact = (string) preg_replace('/[^A-Z0-9]/', '', $upper);
        $prefix = preg_quote(Order::CODE_PREFIX, '/');

        $codes = [];

        // Overlapping search: the content may contain several "DH…" runs.
        if (preg_match_all('/(?=('.$prefix.'\d{6})([A-Z0-9]{5}))/', $compact, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $match) {
                $codes[] = $match[1].'-'.$match[2];
            }
        }

        foreach (preg_split('/[^A-Z0-9\-]+/', $upper) ?: [] as $word) {
            if (strlen($word) >= 6 && strlen($word) <= 30 && str_starts_with($word, Order::CODE_PREFIX)) {
                $codes[] = $word;
            }
        }

        return array_values(array_unique($codes));
    }
}
