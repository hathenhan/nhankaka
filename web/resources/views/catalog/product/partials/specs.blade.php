{{--
    Specification table grouped by group_name; the first rows are shown and "Xem đầy đủ N thông số"
    reveals the rest (all rows are in the HTML). Needs $page.
--}}
@php
    $visible = \App\Services\Catalog\ProductPage::SPECS_VISIBLE;
    $row = 0;
@endphp

<section id="thong-so" class="scroll-mt-20" aria-labelledby="thong-so-title" x-data="{ all: false }">
    <h2 id="thong-so-title" class="text-2xl sm:text-[2rem]">Thông số kỹ thuật</h2>

    <div class="mt-5 overflow-hidden rounded-lg border border-line bg-white">
        @foreach ($page->specGroups as $group => $rows)
            <table class="w-full text-left text-[15px]">
                @if ($group !== '')
                    <caption class="bg-lav px-4 py-2.5 text-left text-sm font-bold uppercase tracking-wide text-brand" @if ($row >= $visible) x-show="all" x-cloak @endif>{{ $group }}</caption>
                @else
                    <caption class="sr-only">Thông số kỹ thuật</caption>
                @endif
                <tbody class="divide-y divide-line">
                    @foreach ($rows as $spec)
                        <tr class="align-top even:bg-ground/60" @if ($row >= $visible) x-show="all" x-cloak @endif>
                            <th scope="row" class="w-[42%] px-4 py-3 font-normal text-muted">{{ $spec['label'] }}</th>
                            <td class="px-4 py-3 font-semibold text-ink">{!! nl2br(e($spec['value'])) !!}</td>
                        </tr>
                        @php($row++)
                    @endforeach
                </tbody>
            </table>
        @endforeach
    </div>

    @if ($page->specCount > $visible)
        <button type="button" x-on:click="all = !all" x-bind:aria-expanded="all ? 'true' : 'false'" class="mt-4 inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-md border border-brand bg-white px-5 text-[15px] font-semibold text-brand transition-colors hover:bg-lav">
            <span x-text="all ? 'Thu gọn thông số' : @js('Xem đầy đủ '.$page->specCount.' thông số')">Xem đầy đủ {{ $page->specCount }} thông số</span>
            <x-ui.icon name="o-chevron-down" class="size-4 transition-transform" x-bind:class="all && 'rotate-180'" />
        </button>
    @endif
</section>
