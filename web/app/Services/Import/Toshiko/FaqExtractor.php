<?php

namespace App\Services\Import\Toshiko;

use App\Services\Import\Toshiko\Support\Dom;
use App\Services\Import\Toshiko\Support\Text;
use DOMNode;

/**
 * Reads the "Câu hỏi thường gặp" accordion (<div class="faq"><details class="faq__item">…).
 */
final class FaqExtractor
{
    public function __construct(private readonly HtmlSanitizer $sanitizer = new HtmlSanitizer) {}

    /**
     * @return list<array{question: string, answer: string, answer_html: string}>
     */
    public function extract(Dom $dom, string $baseUrl, ?DOMNode $context = null): array
    {
        $faqs = [];
        $seen = [];

        foreach ($dom->all('.faq details.faq__item', $context) as $item) {
            $summary = $dom->first('summary', $item);
            $answerNode = $dom->first('.faq__a', $item);

            if ($summary === null || $answerNode === null) {
                continue;
            }

            $question = Text::clean($summary->textContent);
            $answerHtml = $this->sanitizer->cleanNode($answerNode, $baseUrl);
            $answer = $this->sanitizer->plainText($answerHtml);

            if ($question === '' || $answer === '' || isset($seen[$question])) {
                continue;
            }

            $seen[$question] = true;
            $faqs[] = ['question' => $question, 'answer' => $answer, 'answer_html' => $answerHtml];
        }

        return $faqs;
    }
}
