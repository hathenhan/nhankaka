{{--
    Shell of the login / registration / password recovery pages (minimal layout, centred card, never cached, noindex).
    Sections: `title` (h1), `lead` (intro text), `content` (the form), `footer` (links under the card).
    Variables: $seo
--}}
<x-layouts.minimal :seo="$seo" back-url="/" back-label="Về trang chủ">
    <div class="site-container py-8 sm:py-12 lg:py-16">
        <div class="mx-auto max-w-[27rem]">
            <div class="rounded-lg border border-line bg-white p-6 shadow-card sm:p-8">
                <h1 class="font-display text-[1.75rem] font-bold leading-tight text-ink sm:text-[2rem]">@yield('title')</h1>
                @hasSection('lead')
                    <p class="mt-2 text-[15px] leading-relaxed text-ink-2">@yield('lead')</p>
                @endif

                @if (session('status'))
                    <x-ui.alert type="success" class="mt-5">{{ session('status') }}</x-ui.alert>
                @endif
                @if (session('error'))
                    <x-ui.alert type="error" class="mt-5">{{ session('error') }}</x-ui.alert>
                @endif

                <div class="mt-6">
                    @yield('content')
                </div>
            </div>

            <div class="mt-5 text-center text-sm text-muted">
                @yield('footer')
            </div>
        </div>
    </div>
</x-layouts.minimal>
