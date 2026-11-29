{{--
    CMS page (policy, guide, about) at /{slug}. Data: App\Http\Controllers\Content\PageController::show().
--}}
<x-layouts.app :seo="$seo">
    <div class="border-b border-line bg-white">
        <div class="site-container pb-5 pt-1 lg:pb-7">
            <x-ui.breadcrumb :items="$breadcrumb" />
            <h1 class="mt-2 font-display text-[1.75rem] font-bold leading-tight text-ink sm:text-4xl lg:text-[2.5rem]">{{ $page->title }}</h1>
            <p class="mt-2 text-sm text-muted">Cập nhật ngày <time datetime="{{ $page->updated_at?->toDateString() }}">{{ $page->updated_at?->format('d/m/Y') }}</time></p>
        </div>
    </div>

    <div class="site-container py-6 lg:grid lg:grid-cols-[17rem_minmax(0,1fr)] lg:gap-10 lg:py-10">
        <aside class="mb-6 space-y-5 lg:order-first lg:mb-0" aria-label="Thông tin hỗ trợ">
            @if ($siblings->count() > 1)
                <nav class="rounded-md border border-line bg-white p-2" aria-label="{{ $groupLabel ?? 'Trang liên quan' }}">
                    @if ($groupLabel)
                        <p class="px-3 pb-1 pt-2 text-xs font-bold uppercase tracking-[0.14em] text-brand">{{ $groupLabel }}</p>
                    @endif
                    <ul>
                        @foreach ($siblings as $item)
                            @php $current = $item->id === $page->id; @endphp
                            <li>
                                <a href="{{ $item->url }}" @class([
                                    'flex min-h-11 items-center rounded-sm px-3 text-[15px] transition-colors',
                                    'bg-lav font-bold text-brand' => $current,
                                    'font-medium text-ink-2 hover:bg-ground hover:text-brand' => ! $current,
                                ]) @if ($current) aria-current="page" @endif>{{ $item->title }}</a>
                            </li>
                        @endforeach
                    </ul>
                </nav>
            @endif

            <div class="on-dark hidden rounded-md bg-brand p-5 text-white lg:block">
                <h2 class="font-display text-lg font-bold text-white">Cần hỗ trợ?</h2>
                <p class="mt-1 text-sm text-white/80">Đội ngũ Toshiko luôn sẵn sàng giải đáp.</p>
                @include('content.pages.partials.help', ['hotline' => $hotline])
            </div>
        </aside>

        <article class="min-w-0">
            <x-ui.prose :html="$page->content" class="max-w-none" />

            <div class="on-dark mt-8 rounded-md bg-brand p-5 text-white lg:hidden">
                <h2 class="font-display text-lg font-bold text-white">Cần hỗ trợ?</h2>
                @include('content.pages.partials.help', ['hotline' => $hotline])
            </div>
        </article>
    </div>
</x-layouts.app>
