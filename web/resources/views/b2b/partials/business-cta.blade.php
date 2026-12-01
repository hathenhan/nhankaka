{{--
    Business CTA block for listing and product pages of industrial categories.

    Include with: @include('b2b.partials.business-cta', ['title' => '…', 'need' => 'rent', 'category' => 'thue-xe-nang-dien', 'product' => $product])

    Variables (all optional)
      title      string        heading (default "Cần báo giá cho doanh nghiệp?")
      need       string        QuoteNeed value passed to /bao-gia (default buy)
      category   string|null   category slug passed to /bao-gia
      product    Product|null  product slug passed to /bao-gia
      benefits   list<string>  exactly three bullet benefits (default below)
    The hotline comes from the site settings. Static markup: safe on cached pages.
--}}
@php
    $ctaTitle = $title ?? 'Cần báo giá cho doanh nghiệp?';
    $ctaBenefits = array_slice($benefits ?? [
        'Báo giá chi tiết trong ngày, giá tốt cho đơn số lượng',
        'Mua hoặc thuê theo ngày, tuần, tháng, hoàn cọc khi trả máy',
        'Giao lắp, hướng dẫn vận hành và bảo trì tận nơi',
    ], 0, 3);
    $ctaParams = array_filter([
        'need' => $need ?? null,
        'category' => $category ?? null,
        'product' => isset($product) && $product ? $product->slug : null,
    ]);
    $ctaHotline = \App\Support\Settings::get('site.hotline_sales');
    $ctaTel = \App\View\Storefront::tel($ctaHotline);
@endphp
<section class="on-dark rounded-lg bg-brand-dark p-5 text-white sm:p-7" aria-label="{{ $ctaTitle }}">
    <div class="grid gap-5 md:grid-cols-[minmax(0,1fr)_auto] md:items-center">
        <div>
            <h2 class="font-display text-xl font-bold text-white sm:text-2xl">{{ $ctaTitle }}</h2>
            <ul class="mt-3 space-y-2 text-[15px] text-white/85">
                @foreach ($ctaBenefits as $benefit)
                    <li class="flex gap-2.5"><x-ui.icon name="s-check-circle" class="mt-0.5 size-5 shrink-0 text-cta" /><span>{{ $benefit }}</span></li>
                @endforeach
            </ul>
        </div>
        <div class="flex flex-col gap-2.5 md:min-w-64">
            <x-ui.button :href="'/bao-gia'.($ctaParams ? '?'.http_build_query($ctaParams) : '')" variant="cta" size="lg" class="font-bold">Yêu cầu báo giá</x-ui.button>
            @if ($ctaTel)
                <a href="{{ $ctaTel }}" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-md border border-white/30 px-4 font-semibold hover:bg-white/10"><x-ui.icon name="o-phone" class="size-5" />{{ $ctaHotline }}</a>
            @endif
        </div>
    </div>
</section>
