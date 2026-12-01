{{--
    Post page (/tin-tuc/{slug}). Data: App\Http\Controllers\Content\PostController::post().
    Nothing user-specific is rendered: the page is cached.
--}}
@php
    $date = $post->published_at ?? $post->created_at;
    $updated = $post->updated_at;
@endphp

<x-layouts.app :seo="$seo">
    <div class="site-container pb-2 pt-1">
        <x-ui.breadcrumb :items="$breadcrumb" />
    </div>

    <div class="site-container pb-8 lg:grid lg:grid-cols-[minmax(0,1fr)_20rem] lg:gap-10 lg:pb-12" x-data="postPage({ viewUrl: @js(route('posts.view', $post, false)) })">
        <article class="min-w-0">
            <header>
                @if ($post->category)
                    <a href="{{ $post->category->url }}" class="inline-flex min-h-8 items-center text-sm font-bold uppercase tracking-wide text-brand hover:underline">{{ $post->category->name }}</a>
                @endif
                <h1 class="mt-1 font-display text-[1.75rem] font-bold leading-tight text-ink sm:text-4xl lg:text-[2.5rem]">{{ $post->title }}</h1>
                <p class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted">
                    @if (filled($post->author_name))
                        <span class="inline-flex items-center gap-1.5"><x-ui.icon name="o-user-circle" class="size-4" /> {{ $post->author_name }}</span>
                    @endif
                    <span class="inline-flex items-center gap-1.5"><x-ui.icon name="o-calendar-days" class="size-4" /> <time datetime="{{ $date?->toDateString() }}">{{ $date?->format('d/m/Y') }}</time></span>
                    <span class="inline-flex items-center gap-1.5"><x-ui.icon name="o-clock" class="size-4" /> {{ $minutes }} phút đọc</span>
                </p>
            </header>

            @if (filled($post->image_path))
                <figure class="mt-5 overflow-hidden rounded-lg bg-lav">
                    <x-img :src="$post->image_path" :alt="$post->title" :width="1200" :height="675" loading="eager" fetchpriority="high" sizes="(min-width: 1024px) 800px, 100vw" class="aspect-[16/9] w-full object-cover" />
                </figure>
            @endif

            @if (filled($post->excerpt))
                <p class="mt-6 text-lg font-medium leading-relaxed text-ink-2">{{ $post->excerpt }}</p>
            @endif

            @if ($toc !== [])
                <nav aria-labelledby="toc-title" class="mt-6 rounded-md border border-line bg-lav/60 p-4 sm:p-5">
                    <details open class="group/toc">
                        <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 font-display text-lg font-bold text-ink">
                            <span id="toc-title">Nội dung bài viết</span>
                            <x-ui.icon name="o-chevron-down" class="size-5 transition-transform group-open/toc:rotate-180" />
                        </summary>
                        <ol class="mt-2 space-y-1 text-[15px]">
                            @foreach ($toc as $item)
                                <li @class(['pl-5' => $item['level'] === 3])>
                                    <a href="#{{ $item['id'] }}" class="inline-flex min-h-9 items-center text-ink-2 hover:text-brand hover:underline">{{ $item['text'] }}</a>
                                </li>
                            @endforeach
                        </ol>
                    </details>
                </nav>
            @endif

            <x-ui.prose :html="$html" class="mt-6" />

            @if ($faqs !== [])
                <section class="mt-10" aria-labelledby="faq-title">
                    <h2 id="faq-title" class="mb-4 font-display text-2xl font-bold text-ink">Câu hỏi thường gặp</h2>
                    <x-ui.faq :items="$faqs" :open-first="false" />
                </section>
            @endif

            <div class="mt-8 flex flex-wrap items-center gap-3 border-t border-line pt-5">
                <span class="text-sm font-semibold text-ink">Chia sẻ bài viết:</span>
                <a href="{{ $share['facebook'] }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center rounded-full border border-line-2 px-4 text-sm font-semibold text-ink hover:border-brand hover:text-brand">Facebook</a>
                <a href="{{ $share['zalo'] }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center rounded-full border border-line-2 px-4 text-sm font-semibold text-ink hover:border-brand hover:text-brand">Zalo</a>
                <a href="{{ $share['x'] }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center rounded-full border border-line-2 px-4 text-sm font-semibold text-ink hover:border-brand hover:text-brand">X</a>
                <button type="button" x-data="{ copied: false }" x-on:click="navigator.clipboard && navigator.clipboard.writeText(@js($share['url'])).then(() => { copied = true; setTimeout(() => copied = false, 2000) })" class="inline-flex min-h-11 items-center rounded-full border border-line-2 px-4 text-sm font-semibold text-ink hover:border-brand hover:text-brand">
                    <span x-text="copied ? 'Đã sao chép' : 'Sao chép liên kết'">Sao chép liên kết</span>
                </button>
            </div>
        </article>

        <aside class="mt-8 space-y-5 lg:mt-0" aria-label="Tư vấn">
            <div class="on-dark rounded-lg bg-brand bg-[radial-gradient(120%_140%_at_100%_0%,rgb(255_198_41/0.2),transparent_55%)] p-5 text-white lg:sticky lg:top-24">
                <h2 class="font-display text-xl font-bold leading-snug text-white">Cần tư vấn thêm?</h2>
                <p class="mt-1 text-[15px] text-white/85">Để lại số điện thoại, chuyên viên Toshiko sẽ gọi lại ngay, miễn phí.</p>
                <x-lead.callback-form source="post" layout="stacked" class="mt-4" />
            </div>
        </aside>
    </div>

    @if ($products->isNotEmpty())
        <section class="site-container pb-8 lg:pb-12" aria-labelledby="related-products">
            <x-ui.section-heading id="related-products" title="Sản phẩm liên quan" :subtitle="$productCategory->name.' chính hãng đang được quan tâm'" :href="$productCategory->url" link-label="Xem tất cả" />
            <div class="mt-4">
                @include('catalog.partials.listing.rail', ['products' => $products, 'mode' => 'sale'])
            </div>
        </section>
    @endif

    @if ($related->isNotEmpty())
        <section class="border-t border-line bg-white py-8 lg:py-12" aria-labelledby="related-posts">
            <div class="site-container">
                <x-ui.section-heading title="Bài viết liên quan" id="related-posts" :href="$post->category?->url ?? '/tin-tuc'" />
                <ul class="no-scrollbar -mx-(--gutter) mt-4 grid snap-x snap-mandatory auto-cols-[78%] grid-flow-col gap-4 overflow-x-auto px-(--gutter) sm:auto-cols-[44%] lg:mx-0 lg:auto-cols-[calc((100%-3*1.5rem)/4)] lg:gap-6 lg:px-0">
                    @foreach ($related as $item)
                        <li class="snap-start">@include('content.blog.partials.card', ['post' => $item])</li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif
</x-layouts.app>
