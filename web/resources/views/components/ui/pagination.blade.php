{{--
    Pagination. Also the default paginator view: {{ $products->links() }} renders this file.

    @props
      paginator  Illuminate\Contracts\Pagination\Paginator   LengthAware shows page numbers, simple only previous / next

    Hidden when there is a single page. Page 1 links to the URL the paginator gives (keep ?page=1 out
    of it with ->withQueryString() / ->withPath()).
--}}
@props(['paginator'])

@php
    $current = $paginator->currentPage();
    $lastPage = method_exists($paginator, 'lastPage') ? (int) $paginator->lastPage() : null;

    $pages = [];

    if ($lastPage !== null) {
        $window = array_unique(array_filter(
            [1, 2, $current - 1, $current, $current + 1, $lastPage - 1, $lastPage],
            static fn (int $page): bool => $page >= 1 && $page <= $lastPage,
        ));
        sort($window);

        $previous = 0;

        foreach ($window as $page) {
            if ($page - $previous === 2) {
                $pages[] = $previous + 1;
            } elseif ($page - $previous > 2) {
                $pages[] = null;
            }

            $pages[] = $page;
            $previous = $page;
        }
    }

    $step = 'inline-flex min-h-11 min-w-11 items-center justify-center rounded-sm border px-3 text-sm font-semibold transition-colors';
    $idle = 'border-line bg-white text-ink hover:border-brand hover:bg-lav';
    $off = 'border-line bg-ground text-muted/60';
@endphp

@if ($paginator->hasPages())
    <nav aria-label="Phân trang" {{ $attributes->class('flex flex-wrap items-center justify-center gap-1.5 sm:gap-2') }}>
        @if ($paginator->onFirstPage())
            <span class="{{ $step }} {{ $off }}" aria-disabled="true">
                <x-ui.icon name="o-chevron-left" class="mr-1 size-4" />Trang trước
            </span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $step }} {{ $idle }}">
                <x-ui.icon name="o-chevron-left" class="mr-1 size-4" />Trang trước
            </a>
        @endif

        @if ($lastPage !== null)
            {{-- Small screens: position only. From `sm` up: the windowed page numbers. --}}
            <span class="px-2 text-sm font-semibold text-ink sm:hidden">Trang {{ $current }} / {{ $lastPage }}</span>
        @endif

        @foreach ($pages as $page)
            @if ($page === null)
                <span class="inline-flex min-h-11 w-6 items-end justify-center pb-2 text-muted max-sm:hidden" aria-hidden="true">…</span>
            @elseif ($page === $current)
                <span class="{{ $step }} border-brand bg-brand text-white max-sm:hidden" aria-current="page"><span class="sr-only">Trang </span>{{ $page }}</span>
            @else
                <a href="{{ $paginator->url($page) }}" class="{{ $step }} {{ $idle }} max-sm:hidden" @if ($page === $current - 1) rel="prev" @elseif ($page === $current + 1) rel="next" @endif><span class="sr-only">Trang </span>{{ $page }}</a>
            @endif
        @endforeach

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $step }} {{ $idle }}">
                Trang sau<x-ui.icon name="o-chevron-right" class="ml-1 size-4" />
            </a>
        @else
            <span class="{{ $step }} {{ $off }}" aria-disabled="true">
                Trang sau<x-ui.icon name="o-chevron-right" class="ml-1 size-4" />
            </span>
        @endif
    </nav>
@endif
