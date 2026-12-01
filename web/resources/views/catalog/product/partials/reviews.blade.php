{{--
    Reviews: summary with histogram (only with approved reviews), first page of approved reviews with
    staff replies, "Xem thêm đánh giá" (JSON fragment of the product URL with ?reviews_page=N) and the
    "Viết đánh giá" modal trigger. Needs $page and $product.
--}}
@php
    $total = $page->reviewTotal;
@endphp

<section id="danh-gia" class="site-container mt-12 scroll-mt-20 lg:mt-16" aria-labelledby="danh-gia-title">
    <h2 id="danh-gia-title" class="text-2xl sm:text-[2rem]">Đánh giá &amp; nhận xét</h2>

    <div class="mt-6 grid gap-6 lg:grid-cols-[320px_minmax(0,1fr)] lg:gap-10">
        <div class="h-fit rounded-lg bg-lav/70 p-5 text-center lg:sticky lg:top-20">
            @if ($page->hasReviews())
                <p class="font-display leading-none text-ink"><span class="text-5xl font-bold">{{ number_format($product->rating_avg, 1, ',', '.') }}</span><span class="text-xl text-muted">/5</span></p>
                <x-ui.rating :value="$product->rating_avg" stars size="lg" class="mt-2 justify-center [&>strong]:hidden" />
                <p class="mt-1 text-sm text-muted">{{ number_format($total, 0, ',', '.') }} đánh giá</p>

                <ul class="mt-4 space-y-1.5 text-left text-sm" aria-label="Phân bố số sao">
                    @foreach ($page->ratingHistogram as $stars => $count)
                        <li class="flex items-center gap-2">
                            <span class="flex w-8 shrink-0 items-center gap-0.5 font-semibold text-ink">{{ $stars }} <x-ui.icon name="s-star" class="size-3.5 text-star" /></span>
                            <span class="relative h-2 flex-1 overflow-hidden rounded-full bg-white">
                                <span class="absolute inset-y-0 left-0 rounded-full bg-star" style="width: {{ $total > 0 ? round($count / $total * 100, 1) : 0 }}%"></span>
                            </span>
                            <span class="w-8 shrink-0 text-right tabular-nums text-muted">{{ $count }}</span>
                        </li>
                    @endforeach
                </ul>
            @else
                <span class="mx-auto grid size-14 place-items-center rounded-full bg-white text-star">
                    <x-ui.icon name="s-star" class="size-7" />
                </span>
                <p class="mt-3 font-semibold text-ink">Chưa có đánh giá nào</p>
                <p class="mt-1 text-sm text-muted">Hãy là người đầu tiên chia sẻ trải nghiệm về sản phẩm này.</p>
            @endif

            <p class="mt-5 border-t border-line pt-4 text-sm font-semibold text-ink">Bạn đã dùng sản phẩm này?</p>
            <x-ui.button type="button" variant="cta" size="md" block class="mt-3 font-bold" data-modal-open="review">Viết đánh giá</x-ui.button>
        </div>

        <div class="min-w-0" x-data="reviewList(@js(['url' => $product->url, 'next' => $page->hasMoreReviews() ? 2 : null]))">
            @if ($page->hasReviews())
                <ul class="divide-y divide-line" x-ref="list">
                    @include('catalog.product.partials.review-items', ['reviews' => $page->reviews])
                </ul>
                @if ($page->hasMoreReviews())
                    <div class="mt-5 text-center" x-show="next !== null">
                        <x-ui.button type="button" variant="outline" size="md" x-on:click="more()" x-bind:aria-busy="loading">
                            Xem thêm đánh giá ({{ $total - $page->reviews->count() }})
                        </x-ui.button>
                    </div>
                @endif
            @else
                <div class="grid min-h-48 place-items-center rounded-lg border border-dashed border-line-2 p-6 text-center text-[15px] text-muted">
                    <p>Đánh giá của khách hàng đã mua sẽ hiển thị tại đây sau khi được kiểm duyệt.</p>
                </div>
            @endif
        </div>
    </div>
</section>
