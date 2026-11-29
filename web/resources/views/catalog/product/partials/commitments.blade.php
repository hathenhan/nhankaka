{{--
    Service commitments (shipping, warranty, returns…) as 2×2 cards. Needs $page; $class sets the
    visibility (the block sits under the gallery on desktop and under the buy box on phones).
--}}
@php
    $icons = ['heroicon-o-truck', 'heroicon-o-shield-check', 'heroicon-o-arrow-path', 'heroicon-o-check-badge', 'heroicon-o-wrench-screwdriver'];
@endphp

@if ($page->commitments !== [])
    <ul class="{{ $class ?? 'grid' }} grid-cols-1 gap-3 sm:grid-cols-2" aria-label="Cam kết dịch vụ">
        @foreach ($page->commitments as $index => $line)
            <li class="flex min-h-16 items-center gap-3 rounded-md border border-line bg-white px-4 py-3 text-sm font-medium text-ink">
                <span class="grid size-10 shrink-0 place-items-center rounded-full bg-lav text-brand">
                    {{ \App\View\Storefront::icon($icons[$index % count($icons)], 'size-5') }}
                </span>
                <span>{{ $line }}</span>
            </li>
        @endforeach
    </ul>
@endif
