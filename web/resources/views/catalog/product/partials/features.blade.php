{{--
    "Tính năng nổi bật": the highlight list of the product as feature tiles. Needs $product.
--}}
@php
    $features = array_values(array_filter((array) $product->highlights, static fn ($item): bool => is_string($item) && trim($item) !== ''));
@endphp

@if ($features !== [])
    <section aria-labelledby="tinh-nang-noi-bat-title">
        <h2 id="tinh-nang-noi-bat-title" class="text-2xl sm:text-[2rem]">Tính năng nổi bật</h2>
        <ul class="mt-5 grid grid-cols-2 gap-3 rounded-lg bg-lav/60 p-3 sm:grid-cols-3 sm:p-4">
            @foreach ($features as $feature)
                <li class="flex min-h-24 flex-col items-center justify-center gap-2 rounded-md bg-white px-3 py-4 text-center text-sm font-semibold leading-snug text-ink shadow-[0_1px_0_var(--color-line)]">
                    <span class="grid size-10 place-items-center rounded-sm bg-brand text-white">
                        <x-ui.icon name="o-sparkles" class="size-5" />
                    </span>
                    {{ $feature }}
                </li>
            @endforeach
        </ul>
    </section>
@endif
