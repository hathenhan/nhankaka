{{--
    Rental page: price table of the active plans and the rental terms (product rental_terms, else a
    default block linking the rental policy). Needs $page and $product.
--}}
@php
    use App\Support\Money;
@endphp

<section id="dieu-kien-thue" class="mt-12 scroll-mt-20" aria-labelledby="bang-gia-thue-title">
    <h2 id="bang-gia-thue-title" class="text-2xl sm:text-[2rem]">Bảng giá thuê {{ \App\Support\Vn::inSentence($product->name) }}</h2>

    <div class="mt-5 overflow-x-auto rounded-lg border border-line bg-white">
        <table class="w-full min-w-[640px] text-left text-[15px]">
            <thead class="bg-lav text-sm text-ink">
                <tr>
                    <th scope="col" class="px-4 py-3 font-semibold">Gói thuê</th>
                    <th scope="col" class="px-4 py-3 font-semibold">Đơn giá</th>
                    <th scope="col" class="px-4 py-3 font-semibold">Thời gian tối thiểu</th>
                    <th scope="col" class="px-4 py-3 font-semibold">Đặt cọc</th>
                    <th scope="col" class="px-4 py-3 font-semibold">Phí vận chuyển</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ($product->activeRentalPlans as $plan)
                    <tr class="align-top">
                        <th scope="row" class="px-4 py-3 font-semibold text-ink">
                            {{ $plan->name }}
                            <span class="block text-[13px] font-normal text-muted">Tính theo {{ $plan->unit->unitLabel() }}{{ $plan->max_duration ? ', tối đa '.$plan->max_duration.' '.$plan->unit->unitLabel() : '' }}</span>
                            @if (filled($plan->includes))
                                <span class="mt-1 block text-[13px] font-normal text-ink-2">Bao gồm: {{ $plan->includes }}</span>
                            @endif
                        </th>
                        <td class="whitespace-nowrap px-4 py-3 font-bold text-sale">{{ Money::format($plan->price_per_unit) }}<span class="font-medium text-ink-2">/{{ $plan->unit->unitLabel() }}</span></td>
                        <td class="whitespace-nowrap px-4 py-3 text-ink">{{ max(1, (int) $plan->min_duration) }} {{ $plan->unit->unitLabel() }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-ink">{{ $plan->deposit_amount > 0 ? Money::format($plan->deposit_amount).'/thiết bị' : 'Không cần' }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-ink">{{ $plan->delivery_fee === null ? 'Báo sau' : ($plan->delivery_fee > 0 ? Money::format($plan->delivery_fee) : 'Miễn phí') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <h3 class="mt-10 text-xl sm:text-2xl">Điều kiện thuê</h3>
    <div class="mt-4 rounded-lg border border-line bg-ground p-5">
        @if (filled($product->rental_terms))
            <x-ui.prose :html="$product->rental_terms" />
        @else
            <x-ui.prose>
                <ul>
                    <li>Ký hợp đồng thuê và đặt cọc khi nhận thiết bị; tiền cọc được hoàn lại sau khi trả thiết bị nguyên vẹn.</li>
                    <li>Thanh toán phí thuê theo kỳ: thuê theo tháng trả trước từng tháng, thuê theo ngày hoặc tuần trả trước toàn bộ.</li>
                    <li>Toshiko giao, lắp đặt, hướng dẫn vận hành và bảo trì định kỳ trong suốt thời gian thuê.</li>
                    <li>Có thể gia hạn hoặc chuyển sang mua với giá ưu đãi khi hết hợp đồng.</li>
                </ul>
            </x-ui.prose>
        @endif
        <p class="mt-4 text-[15px]">Xem đầy đủ <a href="/chinh-sach-cho-thue" class="font-semibold text-brand underline underline-offset-2 hover:text-ink">chính sách cho thuê thiết bị</a>.</p>
    </div>
</section>
