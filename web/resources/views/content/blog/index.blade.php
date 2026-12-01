{{--
    Blog index and category listing (/tin-tuc, /tin-tuc/{category}).
    Data: App\Http\Controllers\Content\PostController (index / category).
--}}
<x-layouts.app :seo="$seo">
    <div class="border-b border-line bg-white">
        <div class="site-container pb-5 pt-1 lg:pb-7">
            <x-ui.breadcrumb :items="$breadcrumb" />
            <h1 class="mt-2 font-display text-[1.75rem] font-bold leading-tight text-ink sm:text-4xl lg:text-[2.75rem]">
                {{ $category ? $category->name : 'Tin tức và tư vấn' }}
                @if ($posts->currentPage() > 1)
                    <span class="text-lg font-semibold text-muted sm:text-xl">– Trang {{ $posts->currentPage() }}</span>
                @endif
            </h1>
            <p class="mt-3 max-w-3xl text-[15px] leading-relaxed text-ink-2 sm:text-base">
                @if ($category && filled($category->description))
                    {{ $category->description }}
                @else
                    Kinh nghiệm chọn mua, hướng dẫn sử dụng và kiến thức chăm sóc sức khỏe từ đội ngũ Toshiko.
                @endif
            </p>

            @if ($categories->isNotEmpty())
                <nav aria-label="Chuyên mục" class="no-scrollbar -mx-(--gutter) mt-4 overflow-x-auto px-(--gutter)">
                    <ul class="flex gap-2 whitespace-nowrap">
                        <li>
                            <a href="/tin-tuc" @class([
                                'inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold transition-colors',
                                'border-brand bg-brand text-white' => ! $category,
                                'border-line-2 bg-white text-ink hover:border-brand hover:text-brand' => $category,
                            ]) @if (! $category) aria-current="page" @endif>Tất cả</a>
                        </li>
                        @foreach ($categories as $item)
                            @php $current = $category?->is($item); @endphp
                            <li>
                                <a href="{{ $item->url }}" @class([
                                    'inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold transition-colors',
                                    'border-brand bg-brand text-white' => $current,
                                    'border-line-2 bg-white text-ink hover:border-brand hover:text-brand' => ! $current,
                                ]) @if ($current) aria-current="page" @endif>{{ $item->name }}</a>
                            </li>
                        @endforeach
                    </ul>
                </nav>
            @endif
        </div>
    </div>

    <div class="site-container space-y-6 py-6 lg:space-y-8 lg:py-8">
        @if ($featured)
            @php $date = $featured->published_at ?? $featured->created_at; @endphp
            <article class="group/post relative grid overflow-hidden rounded-lg border border-line bg-white shadow-card lg:grid-cols-2">
                <div class="aspect-[16/10] overflow-hidden bg-lav lg:aspect-auto lg:min-h-[22rem]">
                    <x-img :src="$featured->image_path" :alt="$featured->title" :width="800" :height="500" loading="eager" fetchpriority="high" sizes="(min-width: 1024px) 640px, 100vw" class="size-full object-cover" />
                </div>
                <div class="flex flex-col justify-center p-5 sm:p-8">
                    <p class="flex flex-wrap items-center gap-x-2 text-sm text-muted">
                        <x-ui.badge tone="cta">Mới nhất</x-ui.badge>
                        @if ($featured->category)<span class="font-semibold text-brand">{{ $featured->category->name }}</span><span aria-hidden="true">·</span>@endif
                        <time datetime="{{ $date?->toDateString() }}">{{ $date?->format('d/m/Y') }}</time>
                    </p>
                    <h2 class="mt-3 font-display text-2xl font-bold leading-snug text-ink sm:text-[1.75rem]">
                        <a href="{{ $featured->url }}" class="after:absolute after:inset-0 hover:text-brand">{{ $featured->title }}</a>
                    </h2>
                    @if (filled($featured->excerpt))
                        <p class="mt-3 line-clamp-4 text-[15px] leading-relaxed text-ink-2 sm:text-base">{{ $featured->excerpt }}</p>
                    @endif
                    <span class="mt-4 inline-flex items-center gap-1 text-sm font-bold text-brand">Đọc bài viết <x-ui.icon name="o-arrow-right" class="size-4" /></span>
                </div>
            </article>
        @endif

        @if ($posts->isEmpty())
            <x-ui.empty-state title="Chưa có bài viết" icon="heroicon-o-newspaper">
                Chuyên mục này đang được cập nhật. Mời bạn xem các bài viết khác.
                <x-slot:action><x-ui.button href="/tin-tuc" variant="outline">Xem tất cả bài viết</x-ui.button></x-slot:action>
            </x-ui.empty-state>
        @else
            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 lg:gap-6">
                @foreach ($posts as $post)
                    <li>@include('content.blog.partials.card', ['post' => $post, 'loading' => $loop->index < 3 && ! $featured ? 'eager' : 'lazy', 'heading' => $featured ? 'h3' : 'h2'])</li>
                @endforeach
            </ul>
            <x-ui.pagination :paginator="$posts" />
        @endif
    </div>
</x-layouts.app>
