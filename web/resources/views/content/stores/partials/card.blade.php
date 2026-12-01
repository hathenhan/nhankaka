{{--
    Store card of the locator. Variables: $store, $directions (url)
    The data-* attributes feed the client-side filter and the distance sort (resources/js/modules/content.js).
--}}
<li
    data-store
    data-region="{{ $store->region?->value }}"
    data-province="{{ $store->province_code }}"
    data-type="{{ $store->type->value }}"
    @if ($store->hasCoordinates()) data-lat="{{ $store->latitude }}" data-lng="{{ $store->longitude }}" @endif
    class="[&[hidden]]:hidden"
>
    <article class="flex h-full flex-col rounded-md border border-line bg-white p-4 shadow-card transition-shadow hover:shadow-pop sm:p-5">
        <div class="flex items-start justify-between gap-3">
            <x-ui.badge :tone="$store->type->value === 'showroom' ? 'brand' : 'lav'">{{ $store->type->label() }}</x-ui.badge>
            <span data-distance hidden class="text-sm font-bold text-ok"></span>
        </div>
        <h3 class="mt-2 font-display text-lg font-bold leading-snug text-ink">
            <a href="{{ $store->url }}" class="hover:text-brand">{{ $store->name }}</a>
        </h3>
        <p class="mt-2 flex gap-2 text-[15px] leading-relaxed text-ink-2">
            <x-ui.icon name="o-map-pin" class="mt-0.5 size-5 shrink-0 text-brand" /> <span>{{ $store->address }}</span>
        </p>
        @if (filled($store->opening_hours))
            <p class="mt-1.5 flex gap-2 text-sm text-muted"><x-ui.icon name="o-clock" class="mt-0.5 size-4 shrink-0" /> <span>{{ $store->opening_hours }}</span></p>
        @endif
        <div class="mt-auto flex flex-wrap gap-2 pt-4">
            @if (filled($store->phone))
                <a href="tel:{{ preg_replace('/[^\d+]/', '', $store->phone) }}" class="inline-flex min-h-11 items-center gap-1.5 rounded-sm bg-brand px-3.5 text-sm font-bold text-white hover:bg-brand-hover">
                    <x-ui.icon name="o-phone" class="size-4" /> {{ \App\Support\Vn::formatPhone($store->phone) }}
                </a>
            @endif
            <a href="{{ $directions }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center gap-1.5 rounded-sm border border-line-2 px-3.5 text-sm font-semibold text-ink hover:border-brand hover:text-brand">
                <x-ui.icon name="o-arrow-top-right-on-square" class="size-4" /> Chỉ đường
            </a>
        </div>
    </article>
</li>
