{{--
    Breadcrumb trail. The last item is the current page and is not linked.

    @props
      items  list of [name, url] pairs (or ['name' => …, 'url' => …]); the same array feeds Schema::breadcrumb()

    A long current-page name is truncated with an ellipsis instead of scrolling off a phone screen.
--}}
@props(['items' => []])

@php
    $crumbs = [];

    foreach ($items as $item) {
        $name = trim((string) (is_array($item) ? ($item['name'] ?? $item['label'] ?? $item[0] ?? '') : $item));

        if ($name !== '') {
            $crumbs[] = ['name' => $name, 'url' => is_array($item) ? ($item['url'] ?? $item['href'] ?? $item[1] ?? null) : null];
        }
    }

    $last = count($crumbs) - 1;
@endphp

@if ($crumbs !== [])
    <nav aria-label="Đường dẫn" {{ $attributes->class('no-scrollbar -mx-(--gutter) overflow-x-auto px-(--gutter)') }}>
        <ol class="flex items-center gap-2 whitespace-nowrap py-1 text-sm lg:py-3">
            @foreach ($crumbs as $index => $crumb)
                <li @class(["flex items-center gap-2", "min-w-0" => $index === $last, "shrink-0" => $index !== $last])>
                    @if ($index > 0)
                        <span class="text-line-2" aria-hidden="true">/</span>
                    @endif
                    @if ($index < $last && filled($crumb['url']))
                        <a href="{{ $crumb['url'] }}" class="inline-flex min-h-11 items-center font-medium text-brand hover:text-ink hover:underline lg:min-h-6">{{ $crumb['name'] }}</a>
                    @else
                        <span @class(["text-muted", "truncate" => $index === $last]) @if ($index === $last) aria-current="page" @endif>{{ $crumb['name'] }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
