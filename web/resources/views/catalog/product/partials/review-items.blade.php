{{--
    <li> items of approved reviews (also the HTML fragment of "Xem thêm đánh giá").
    Needs $reviews (Collection<Review>).
--}}
@foreach ($reviews as $review)
    @php
        $name = trim((string) $review->author_name);
        $initial = mb_strtoupper(mb_substr($name !== '' ? $name : 'K', 0, 1));
        $images = array_slice(array_values(array_filter((array) $review->images, 'is_string')), 0, 3);
    @endphp
    <li class="flex gap-3 py-5 first:pt-0 sm:gap-4">
        <span class="grid size-10 shrink-0 place-items-center rounded-full bg-lav font-bold text-brand" aria-hidden="true">{{ $initial }}</span>
        <div class="min-w-0 flex-1">
            <p class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                <span class="font-semibold text-ink">{{ $name }}</span>
                @if ($review->is_verified_purchase)
                    <span class="inline-flex items-center gap-1 text-xs font-semibold text-ok"><x-ui.icon name="s-check-badge" class="size-4" />Đã mua hàng</span>
                @endif
                <span class="text-xs text-muted">{{ $review->created_at?->format('d/m/Y') }}</span>
            </p>
            <x-ui.rating :value="$review->rating" stars size="sm" class="mt-1 [&>strong]:hidden" />
            <p class="mt-2 whitespace-pre-line text-[15px] leading-relaxed text-ink-2">{{ $review->content }}</p>
            @if ($images !== [])
                <ul class="mt-3 flex gap-2">
                    @foreach ($images as $image)
                        <li>
                            <a href="{{ \App\Support\Media\ImageUrl::for($image, 1080) }}" target="_blank" rel="noopener" class="block size-20 overflow-hidden rounded-sm border border-line bg-ground sm:size-24">
                                <x-img :src="$image" alt="Ảnh khách hàng {{ $name }} chia sẻ" width="120" height="120" sizes="96px" class="size-full object-cover" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if (filled($review->admin_reply))
                <div class="mt-3 rounded-md bg-ground px-4 py-3 text-[15px]">
                    <p class="flex items-center gap-1.5 text-sm font-semibold text-brand">
                        <x-ui.icon name="s-check-badge" class="size-4" />
                        Toshiko phản hồi
                        @if ($review->replied_at)
                            <span class="font-normal text-muted">· {{ $review->replied_at->format('d/m/Y') }}</span>
                        @endif
                    </p>
                    <p class="mt-1 whitespace-pre-line text-ink-2">{{ $review->admin_reply }}</p>
                </div>
            @endif
        </div>
    </li>
@endforeach
