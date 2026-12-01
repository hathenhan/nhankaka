{{--
    Shell of the logged-in account pages: storefront layout, a side menu (tabs on phones) and the content.
    Sections: `title` (h1), `actions` (optional, right of the title), `content`.
    Variables: $seo
--}}
@php
    $items = [
        ['account.dashboard', 'Tổng quan', 'heroicon-o-squares-2x2', ['account.dashboard']],
        ['account.orders', 'Đơn hàng của tôi', 'heroicon-o-shopping-bag', ['account.orders', 'account.orders.show']],
        ['account.addresses', 'Sổ địa chỉ', 'heroicon-o-map-pin', ['account.addresses', 'account.addresses.*']],
        ['account.profile', 'Thông tin tài khoản', 'heroicon-o-user', ['account.profile', 'account.profile.*']],
        ['account.password', 'Đổi mật khẩu', 'heroicon-o-lock-closed', ['account.password', 'account.password.change']],
    ];
@endphp
<x-layouts.app :seo="$seo" :bottom-bar="false" :floating="false">
    <div class="site-container pb-12 pt-1 lg:pb-16">
        <x-ui.breadcrumb :items="[['Trang chủ', '/'], ['Tài khoản', route('account.dashboard')]]" />

        <div class="mt-3 grid gap-5 lg:mt-5 lg:grid-cols-[17rem_minmax(0,1fr)] lg:gap-8">
            <aside class="min-w-0">
                <nav aria-label="Menu tài khoản" class="-mx-4 overflow-x-auto px-4 [scrollbar-width:none] lg:mx-0 lg:overflow-visible lg:px-0 [&::-webkit-scrollbar]:hidden">
                    <ul class="flex gap-2 lg:flex-col lg:gap-0.5 lg:rounded-lg lg:border lg:border-line lg:bg-white lg:p-2">
                        @foreach ($items as [$route, $label, $icon, $patterns])
                            @php $active = request()->routeIs(...$patterns); @endphp
                            <li class="shrink-0">
                                <a href="{{ route($route) }}" @if ($active) aria-current="page" @endif
                                   class="inline-flex min-h-11 items-center gap-2 whitespace-nowrap rounded-full border px-4 text-sm font-semibold transition-colors lg:flex lg:rounded-sm lg:border-0 lg:px-3 {{ $active ? 'border-brand bg-brand text-white' : 'border-line bg-white text-ink-2 hover:border-brand/50 hover:text-brand lg:hover:bg-lav' }}">
                                    {{ App\View\Storefront::icon($icon, 'size-5 shrink-0') }}
                                    {{ $label }}
                                </a>
                            </li>
                        @endforeach
                        <li class="hidden lg:block lg:mt-1 lg:border-t lg:border-line lg:pt-1">
                            <form method="post" action="{{ route('account.logout') }}">
                                @csrf
                                <button type="submit" class="flex min-h-11 w-full items-center gap-2 rounded-sm px-3 text-left text-sm font-semibold text-ink-2 hover:bg-lav hover:text-sale">
                                    <x-ui.icon name="o-arrow-right-start-on-rectangle" class="size-5 shrink-0" />
                                    Đăng xuất
                                </button>
                            </form>
                        </li>
                    </ul>
                </nav>
            </aside>

            <div class="min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h1 class="font-display text-[1.75rem] font-bold leading-tight text-ink sm:text-4xl">@yield('title')</h1>
                    @yield('actions')
                </div>

                @if (session('status'))
                    <x-ui.alert type="success" class="mt-4">{{ session('status') }}</x-ui.alert>
                @endif
                @if (session('error'))
                    <x-ui.alert type="error" class="mt-4">{{ session('error') }}</x-ui.alert>
                @endif

                <div class="mt-5">
                    @yield('content')
                </div>

                <form method="post" action="{{ route('account.logout') }}" class="mt-8 lg:hidden">
                    @csrf
                    <x-ui.button type="submit" variant="outline" block icon="heroicon-o-arrow-right-start-on-rectangle">Đăng xuất</x-ui.button>
                </form>
            </div>
        </div>
    </div>
</x-layouts.app>
