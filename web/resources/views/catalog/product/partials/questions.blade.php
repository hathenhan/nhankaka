{{--
    Q&A: ask form (name, phone, question ≥ 10 characters, honeypot) posted by the `questionForm`
    component to POST /san-pham/{slug}/hoi-dap, then the approved questions with their approved
    answers (staff answers marked). Needs $page and $product.
--}}
@php
    $field = 'block min-h-12 w-full rounded-sm border border-line-2 bg-white px-3.5 text-[15px] text-ink transition-colors placeholder:text-muted hover:border-brand/60 focus-visible:border-brand aria-invalid:border-sale';
@endphp

<section id="hoi-dap" class="site-container mt-12 scroll-mt-20 lg:mt-16" aria-labelledby="hoi-dap-title">
    <h2 id="hoi-dap-title" class="text-2xl sm:text-[2rem]">Hỏi và đáp</h2>

    <div class="mt-6 rounded-lg border border-line bg-white p-4 sm:p-5" x-data="questionForm(@js(['action' => route('questions.store', $product, false)]))">
        <div class="flex items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-sm bg-lav font-display text-lg font-bold text-brand" aria-hidden="true">?</span>
            <div>
                <p class="font-semibold text-ink">Bạn có câu hỏi về sản phẩm?</p>
                <p class="text-sm text-muted">Chuyên viên Toshiko trả lời trong giờ làm việc; câu hỏi hiển thị sau khi được duyệt.</p>
            </div>
        </div>

        <form x-show="!done" action="{{ route('questions.store', $product, false) }}" method="post" novalidate x-on:submit.prevent="submit($el)" class="mt-4 space-y-3">
            @csrf
            <div class="hidden" aria-hidden="true">
                <label for="question-website">Website</label>
                <input type="text" name="website" id="question-website" tabindex="-1" autocomplete="off">
            </div>
            <div>
                <label for="question-content" class="sr-only">Câu hỏi của bạn</label>
                <textarea id="question-content" name="content" rows="3" required minlength="10" maxlength="2000" placeholder="Nhập câu hỏi của bạn (tối thiểu 10 ký tự)…" x-on:focus="expanded = true" class="{{ $field }} py-3 leading-relaxed" x-bind:aria-invalid="errors.content ? 'true' : 'false'"></textarea>
                <p x-show="errors.content" x-text="errors.content" x-cloak class="mt-1.5 text-[13px] font-medium text-sale"></p>
            </div>
            <div class="grid gap-3 sm:grid-cols-[1fr_1fr_auto]" x-show="expanded" x-cloak>
                <div>
                    <label for="question-name" class="sr-only">Họ và tên</label>
                    <input id="question-name" type="text" name="author_name" required maxlength="120" autocomplete="name" placeholder="Họ và tên *" class="{{ $field }}" x-bind:aria-invalid="errors.author_name ? 'true' : 'false'">
                    <p x-show="errors.author_name" x-text="errors.author_name" x-cloak class="mt-1.5 text-[13px] font-medium text-sale"></p>
                </div>
                <div>
                    <label for="question-phone" class="sr-only">Số điện thoại</label>
                    <input id="question-phone" type="tel" name="phone" required maxlength="20" inputmode="tel" autocomplete="tel" placeholder="Số điện thoại *" class="{{ $field }}" x-bind:aria-invalid="errors.phone ? 'true' : 'false'">
                    <p x-show="errors.phone" x-text="errors.phone" x-cloak class="mt-1.5 text-[13px] font-medium text-sale"></p>
                </div>
                <x-ui.button type="submit" variant="primary" size="md" x-bind:aria-busy="loading">Gửi câu hỏi</x-ui.button>
            </div>
            <p x-show="message" x-text="message" x-cloak role="alert" class="text-[13px] font-medium text-sale"></p>
        </form>

        <div x-show="done" x-cloak role="status" class="mt-4 flex items-start gap-3 rounded-md border border-ok/25 bg-ok-soft px-4 py-3 text-[15px] text-ok">
            <x-ui.icon name="o-check-circle" class="mt-0.5 size-6 shrink-0" />
            <p class="font-semibold" x-text="successMessage"></p>
        </div>
    </div>

    @if ($page->questions->isNotEmpty())
        <p class="mt-6 text-sm text-muted"><strong class="text-ink">{{ $page->questions->count() }}</strong> câu hỏi</p>
        <ul class="mt-3 space-y-3">
            @foreach ($page->questions as $question)
                <li class="rounded-lg border border-line bg-white p-4 sm:p-5">
                    <div class="flex gap-3">
                        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-lav text-sm font-bold text-brand" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($question->author_name) ?: 'K', 0, 1)) }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="flex flex-wrap items-center gap-x-2 text-sm">
                                <span class="font-semibold text-ink">{{ $question->author_name }}</span>
                                <span class="text-xs text-muted">{{ $question->created_at?->format('d/m/Y') }}</span>
                            </p>
                            <p class="mt-1 whitespace-pre-line text-[15px] text-ink-2">{{ $question->content }}</p>

                            @foreach ($question->approvedReplies as $reply)
                                <div class="mt-3 flex gap-3 rounded-md bg-ground p-3 sm:p-4">
                                    <span @class(['grid size-8 shrink-0 place-items-center rounded-full text-xs font-bold', 'bg-brand text-white' => $reply->is_staff, 'bg-lav text-brand' => ! $reply->is_staff]) aria-hidden="true">{{ $reply->is_staff ? 'T' : mb_strtoupper(mb_substr(trim($reply->author_name) ?: 'K', 0, 1)) }}</span>
                                    <div class="min-w-0 flex-1">
                                        <p class="flex flex-wrap items-center gap-x-2 text-sm">
                                            <span class="font-semibold text-ink">{{ $reply->author_name }}</span>
                                            @if ($reply->is_staff)
                                                <x-ui.badge tone="brand" size="sm"><x-ui.icon name="s-check" class="size-3" />Toshiko</x-ui.badge>
                                            @endif
                                            <span class="text-xs text-muted">{{ $reply->created_at?->format('d/m/Y') }}</span>
                                        </p>
                                        <p class="mt-1 whitespace-pre-line text-[15px] text-ink-2">{{ $reply->content }}</p>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
