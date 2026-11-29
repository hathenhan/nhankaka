{{--
    Post card. Variables: $post (Post with category), $loading ('lazy'|'eager', optional), $heading ('h2'|'h3', optional)
--}}
@php
    $loading ??= 'lazy';
    $heading ??= 'h3';
    $date = ($post->published_at ?? $post->created_at);
@endphp

<article class="group/post relative flex h-full flex-col overflow-hidden rounded-md border border-line bg-white shadow-card transition-shadow hover:shadow-pop">
    <div class="aspect-[16/10] overflow-hidden bg-lav">
        <x-img :src="$post->image_path" :alt="$post->title" :width="480" :height="300" :loading="$loading" sizes="(min-width: 1024px) 304px, (min-width: 640px) 45vw, 92vw" class="size-full object-cover transition-transform duration-300 group-hover/post:scale-[1.03]" />
    </div>
    <div class="flex flex-1 flex-col p-4">
        <p class="flex flex-wrap items-center gap-x-2 text-[13px] text-muted">
            @if ($post->category)
                <span class="font-semibold text-brand">{{ $post->category->name }}</span>
                <span aria-hidden="true">·</span>
            @endif
            <time datetime="{{ $date?->toDateString() }}">{{ $date?->format('d/m/Y') }}</time>
        </p>
        <{{ $heading }} class="mt-2 line-clamp-3 font-display text-lg font-bold leading-snug text-ink">
            <a href="{{ $post->url }}" class="after:absolute after:inset-0 hover:text-brand">{{ $post->title }}</a>
        </{{ $heading }}>
        @if (filled($post->excerpt))
            <p class="mt-2 line-clamp-3 text-[15px] leading-relaxed text-ink-2">{{ $post->excerpt }}</p>
        @endif
    </div>
</article>
