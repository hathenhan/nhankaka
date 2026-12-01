{{--
    FAQ accordion (native <details>, works without JavaScript).

    @props
      items      list of [q, a] pairs, {q, a} / {question, answer} arrays or ProductFaq models
      openFirst  bool   open the first question (default true)
      html       bool   answers are trusted CMS HTML (default false: plain text, line breaks kept)

    The matching JSON-LD comes from the controller: SeoData::schema(Schema::faq($items)).
--}}
@props(['items' => [], 'openFirst' => true, 'html' => false])

@php
    $faqs = [];

    foreach ($items as $item) {
        if (is_object($item)) {
            $question = $item->question ?? $item->q ?? null;
            $answer = $item->answer ?? $item->a ?? null;
        } else {
            $question = $item['q'] ?? $item['question'] ?? $item[0] ?? null;
            $answer = $item['a'] ?? $item['answer'] ?? $item[1] ?? null;
        }

        if (filled($question) && filled($answer)) {
            $faqs[] = ['q' => trim((string) $question), 'a' => (string) $answer];
        }
    }
@endphp

@if ($faqs !== [])
    <div {{ $attributes->class('divide-y divide-line overflow-hidden rounded-md border border-line bg-white') }}>
        @foreach ($faqs as $index => $faq)
            <details class="group/faq" @if ($openFirst && $index === 0) open @endif>
                <summary class="flex min-h-14 items-center justify-between gap-4 px-4 py-3 font-semibold text-ink transition-colors hover:bg-lav/60 sm:px-5">
                    <span>{{ $faq['q'] }}</span>
                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-lav text-brand transition-transform group-open/faq:rotate-180">
                        <x-ui.icon name="o-chevron-down" class="size-4" />
                    </span>
                </summary>
                <div class="prose-content px-4 pb-4 text-[15px] sm:px-5">
                    @if ($html)
                        {!! $faq['a'] !!}
                    @else
                        <p>{!! nl2br(e($faq['a'])) !!}</p>
                    @endif
                </div>
            </details>
        @endforeach
    </div>
@endif
