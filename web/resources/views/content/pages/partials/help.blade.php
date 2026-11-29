{{-- Hotline list of the help box. Variables: $hotline (sales, warranty, hours) --}}
<ul class="mt-3 space-y-1 text-[15px]">
    @foreach ([['sales', 'Tư vấn bán hàng', 'phone'], ['warranty', 'Bảo hành', 'wrench-screwdriver']] as [$key, $label, $icon])
        @if (filled($hotline[$key]))
            <li>
                <a href="tel:{{ preg_replace('/\D+/', '', $hotline[$key]) }}" class="flex min-h-11 items-center gap-3 hover:underline">
                    <x-dynamic-component :component="'heroicon-o-'.$icon" class="size-5 shrink-0 text-cta" />
                    <span><span class="block text-xs text-white/75">{{ $label }}</span><span class="block whitespace-nowrap font-bold text-cta">{{ $hotline[$key] }}</span></span>
                </a>
            </li>
        @endif
    @endforeach
    @if (filled($hotline['hours']))
        <li class="flex items-center gap-3 pt-1 text-sm text-white/85"><x-heroicon-o-clock class="size-5 shrink-0" /> Mở cửa {{ $hotline['hours'] }}</li>
    @endif
</ul>
