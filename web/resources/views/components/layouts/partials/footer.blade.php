{{--
    Storefront footer: hotlines, legal entity, policy / guide / about link columns, payment methods,
    popular categories and the copyright line.

    @props
      site     array   App\View\Storefront::site()
      nav      array   App\View\Storefront::navigation()
      minimal  bool    slim variant of the minimal layout: hotline, legal line and copyright only
--}}
@props(['site', 'nav', 'minimal' => false])

@php
    use App\Support\Navigation;
    use App\View\Storefront;

    $groups = $nav['groups'] ?? [];
    $footer = $nav['footer'] ?? [];
    $salesTel = Storefront::tel($site['hotline_sales'] ?? null);
    $warrantyTel = Storefront::tel($site['hotline_warranty'] ?? null);
    $year = (int) date('Y');
    $founded = (int) ($site['founding_year'] ?? 0);
    $years = $founded > 0 && $founded < $year ? $founded.' – '.$year : (string) $year;

    $columns = [];

    foreach (['policy', 'guide', 'about'] as $key) {
        $links = $footer[$key]['links'] ?? [];

        if ($key === 'about') {
            $links = array_merge($links, [
                ['name' => 'Hệ thống showroom', 'url' => '/cua-hang'],
                ['name' => 'Tin tức', 'url' => '/tin-tuc'],
                ['name' => 'Liên hệ', 'url' => '/lien-he'],
            ]);
        }

        if ($links !== []) {
            $columns[] = ['label' => $footer[$key]['label'] ?? \App\Enums\FooterGroup::from($key)->label(), 'links' => $links];
        }
    }

    // Popular links: root categories and rental landings first, then child categories.
    $popular = [];
    $children = [];

    foreach ($groups as $group) {
        foreach ($group['items'] as $item) {
            $popular[] = ['name' => $item['name'], 'url' => $item['url']];

            foreach ($item['children'] ?? [] as $child) {
                $children[] = $child;
            }
        }
    }

    $popular = array_slice(array_merge($popular, $children), 0, 24);

    $payments = [
        ['Tiền mặt', 'heroicon-o-banknotes'],
        ['Chuyển khoản', 'heroicon-o-building-library'],
        ['VNPay', 'heroicon-o-qr-code'],
        ['MoMo', 'heroicon-o-device-phone-mobile'],
        ['ZaloPay', 'heroicon-o-wallet'],
        ['Thẻ quốc tế', 'heroicon-o-credit-card'],
        ['Trả góp 0%', 'heroicon-o-calendar-days'],
    ];

    $socials = array_filter([
        'Facebook' => $site['facebook_url'] ?? null,
        'YouTube' => $site['youtube_url'] ?? null,
        'TikTok' => $site['tiktok_url'] ?? null,
        'Zalo' => $site['zalo_url'] ?? null,
    ]);

    $link = 'inline-flex min-h-11 items-center text-[15px] text-white/80 transition-colors hover:text-cta hover:underline lg:min-h-9';
@endphp

<footer class="on-dark bg-brand-dark text-white">
    @if ($minimal)
        <div class="site-container flex flex-col gap-3 py-6 text-sm text-white/75 sm:flex-row sm:items-center sm:justify-between">
            <p>© {{ $years }} {{ $site['name'] }} Việt Nam. Bảo lưu mọi quyền.</p>
            <p class="flex flex-wrap items-center gap-x-5 gap-y-1">
                @if ($salesTel)
                    <a href="{{ $salesTel }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-white hover:text-cta">
                        <x-ui.icon name="o-phone" class="size-4" />
                        Hỗ trợ đặt hàng: {{ $site['hotline_sales'] }}
                    </a>
                @endif
                <a href="/tra-cuu-don-hang" class="inline-flex min-h-11 items-center hover:text-cta hover:underline">Tra cứu đơn hàng</a>
            </p>
        </div>
    @else
        <div class="border-b border-white/10">
            <div class="site-container grid gap-x-8 gap-y-5 py-8 sm:grid-cols-2 lg:grid-cols-[1.3fr_1fr_1fr_auto] lg:items-center">
                @if ($salesTel)
                    <a href="{{ $salesTel }}" class="group/tel flex items-center gap-4">
                        <span class="grid size-12 shrink-0 place-items-center rounded-full bg-cta text-ink">
                            <x-ui.icon name="o-phone" class="size-6" />
                        </span>
                        <span class="leading-tight">
                            <span class="block text-sm text-white/75">Tổng đài mua hàng @if (filled($site['opening_hours'])) · {{ $site['opening_hours'] }} @endif</span>
                            <span class="mt-0.5 block font-display text-2xl font-bold tracking-tight text-cta group-hover/tel:underline">{{ $site['hotline_sales'] }}</span>
                        </span>
                    </a>
                @endif
                @if ($warrantyTel)
                    <a href="{{ $warrantyTel }}" class="group/tel block leading-tight">
                        <span class="block text-sm text-white/75">Bảo hành</span>
                        <span class="mt-0.5 block font-display text-xl font-bold tracking-tight group-hover/tel:text-cta">{{ $site['hotline_warranty'] }}</span>
                    </a>
                    <a href="{{ $warrantyTel }}" class="group/tel block leading-tight">
                        <span class="block text-sm text-white/75">Khiếu nại, góp ý</span>
                        <span class="mt-0.5 block font-display text-xl font-bold tracking-tight group-hover/tel:text-cta">{{ $site['hotline_warranty'] }}</span>
                    </a>
                @endif
                @if (filled($site['zalo_url']))
                    <a href="{{ $site['zalo_url'] }}" target="_blank" rel="noopener nofollow" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-md border border-white/25 px-5 text-[15px] font-semibold transition-colors hover:border-cta hover:text-cta">
                        <x-ui.icon name="o-chat-bubble-left-right" class="size-5" />
                        Chat Zalo với tư vấn viên
                    </a>
                @endif
            </div>
        </div>

        <div class="site-container grid gap-x-8 gap-y-10 py-10 sm:grid-cols-2 lg:grid-cols-[1.5fr_1fr_1fr_1fr]">
            <div>
                <a href="/" class="inline-flex min-h-11 items-center" aria-label="{{ $site['name'] }} – Trang chủ">
                    <x-brand.logo :site="$site" variant="white" class="h-8 w-auto" />
                </a>
                @if (filled($site['tagline']))
                    <p class="mt-3 max-w-sm text-[15px] text-white/75">{{ $site['tagline'] }}</p>
                @endif
                <address class="mt-4 space-y-1 text-sm not-italic leading-relaxed text-white/75">
                    @if (filled($site['legal_name']))
                        <p class="font-semibold text-white">{{ $site['legal_name'] }}</p>
                    @endif
                    @if (filled($site['tax_code']))
                        <p>Mã số thuế: {{ $site['tax_code'] }}</p>
                    @endif
                    @if (filled($site['address']))
                        <p>{{ $site['address'] }}</p>
                    @endif
                    @if (filled($site['email']))
                        <p><a href="mailto:{{ $site['email'] }}" class="hover:text-cta hover:underline">{{ $site['email'] }}</a></p>
                    @endif
                </address>
                @if ($socials !== [])
                    <ul class="mt-4 flex flex-wrap gap-2" aria-label="Mạng xã hội">
                        @foreach ($socials as $name => $url)
                            <li>
                                <a href="{{ $url }}" target="_blank" rel="noopener nofollow" class="inline-flex min-h-11 items-center rounded-full border border-white/20 px-4 text-sm font-semibold text-white/90 transition-colors hover:border-cta hover:text-cta">{{ $name }}</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            @foreach ($columns as $column)
                <nav aria-label="{{ $column['label'] }}">
                    <p class="font-display text-lg font-bold text-white">{{ $column['label'] }}</p>
                    <ul class="mt-3">
                        @foreach ($column['links'] as $item)
                            <li><a href="{{ $item['url'] }}" class="{{ $link }}">{{ $item['name'] }}</a></li>
                        @endforeach
                    </ul>
                </nav>
            @endforeach
        </div>

        <div class="border-t border-white/10">
            <div class="site-container grid gap-8 py-8 lg:grid-cols-[1fr_1.4fr]">
                <div>
                    <p class="font-display text-lg font-bold text-white">Thanh toán</p>
                    <ul class="mt-3 flex flex-wrap gap-2">
                        @foreach ($payments as [$name, $icon])
                            <li class="inline-flex min-h-9 items-center gap-1.5 rounded-sm bg-white/10 px-3 text-sm font-medium text-white/90">
                                {{ Storefront::icon($icon, 'size-4 text-cta') }}
                                {{ $name }}
                            </li>
                        @endforeach
                    </ul>
                </div>
                @if ($popular !== [])
                    <nav aria-label="Được tìm kiếm nhiều nhất">
                        <p class="font-display text-lg font-bold text-white">Được tìm kiếm nhiều nhất</p>
                        <ul class="mt-3 flex flex-wrap gap-2">
                            @foreach ($popular as $item)
                                <li>
                                    <a href="{{ $item['url'] }}" class="inline-flex min-h-11 items-center rounded-full border border-white/20 px-3.5 text-sm text-white/85 transition-colors hover:border-cta hover:text-cta lg:min-h-9">{{ $item['name'] }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </nav>
                @endif
            </div>
        </div>

        <div class="border-t border-white/10">
            <div class="site-container flex flex-col gap-2 py-5 text-sm text-white/70 sm:flex-row sm:items-center sm:justify-between">
                <p>© {{ $years }} {{ $site['name'] }} Việt Nam. Bảo lưu mọi quyền.</p>
                <p class="flex flex-wrap gap-x-5">
                    <a href="/tra-cuu-don-hang" class="inline-flex min-h-11 items-center hover:text-cta hover:underline lg:min-h-9">Tra cứu đơn hàng</a>
                    <a href="/bao-gia" class="inline-flex min-h-11 items-center hover:text-cta hover:underline lg:min-h-9">Báo giá doanh nghiệp</a>
                </p>
            </div>
        </div>
    @endif
</footer>
