{{--
    "Viết đánh giá" modal: stars, name, phone, optional email, content (≥ 15 characters), up to 3
    photos of at most 3 MB, honeypot. Posted as multipart by the `reviewForm` component to
    POST /san-pham/{slug}/danh-gia; the review waits for approval. Nothing visitor-specific is
    rendered (no old input), so the page stays cacheable. Needs $product.
--}}
@php
    $field = 'block min-h-12 w-full rounded-sm border border-line-2 bg-white px-3.5 text-[15px] text-ink transition-colors placeholder:text-muted hover:border-brand/60 focus-visible:border-brand aria-invalid:border-sale';
@endphp

<x-ui.modal name="review" title="Đánh giá sản phẩm">
    <div x-data="reviewForm(@js(['action' => route('reviews.store', $product, false), 'maxFiles' => \App\Http\Requests\Catalog\StoreReviewRequest::MAX_IMAGES, 'maxSize' => \App\Http\Requests\Catalog\StoreReviewRequest::MAX_IMAGE_SIZE * 1024]))">
        <div x-show="!done">
            <div class="mb-4 flex items-center gap-3 rounded-md bg-ground p-3">
                <x-img :src="$product->primaryImagePath()" alt="" width="120" height="120" sizes="56px" class="size-14 shrink-0 rounded-sm bg-white object-contain" />
                <p class="line-clamp-2 text-sm font-semibold text-ink">{{ $product->name }}</p>
            </div>

            <form action="{{ route('reviews.store', $product, false) }}" method="post" enctype="multipart/form-data" novalidate x-on:submit.prevent="submit($el)" class="space-y-4">
                @csrf
                <div class="hidden" aria-hidden="true">
                    <label for="review-website">Website</label>
                    <input type="text" name="website" id="review-website" tabindex="-1" autocomplete="off">
                </div>

                <fieldset>
                    <legend class="mb-1.5 block text-sm font-semibold text-ink">Bạn chấm sản phẩm bao nhiêu sao?<span class="ml-0.5 text-sale" aria-hidden="true">*</span></legend>
                    <div class="flex items-center gap-1" x-on:mouseleave="hover = 0">
                        @for ($i = 1; $i <= 5; $i++)
                            <label class="cursor-pointer rounded-xs p-0.5 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-brand" x-on:mouseenter="hover = {{ $i }}">
                                <input type="radio" name="rating" value="{{ $i }}" x-model.number="rating" class="sr-only">
                                <span class="sr-only">{{ $i }} sao</span>
                                <svg class="size-9 transition-colors" x-bind:class="(hover || rating) >= {{ $i }} ? 'text-star' : 'text-line-2'" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10.868 2.884c-.321-.772-1.415-.772-1.736 0l-1.83 4.401-4.753.381c-.833.067-1.171 1.107-.536 1.651l3.62 3.102-1.106 4.637c-.194.813.691 1.456 1.405 1.02L10 15.591l4.069 2.485c.713.436 1.598-.207 1.404-1.02l-1.106-4.637 3.62-3.102c.635-.544.297-1.584-.536-1.65l-4.752-.382-1.831-4.401z"/></svg>
                            </label>
                        @endfor
                        <span class="ml-2 text-sm font-semibold text-ink-2" x-text="['', 'Rất tệ', 'Chưa hài lòng', 'Bình thường', 'Hài lòng', 'Tuyệt vời'][hover || rating]"></span>
                    </div>
                    <p x-show="errors.rating" x-text="errors.rating" x-cloak class="mt-1.5 text-[13px] font-medium text-sale"></p>
                </fieldset>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="review-name" class="mb-1.5 block text-sm font-semibold text-ink">Họ và tên<span class="ml-0.5 text-sale" aria-hidden="true">*</span></label>
                        <input id="review-name" type="text" name="author_name" required maxlength="120" autocomplete="name" class="{{ $field }}" x-bind:aria-invalid="errors.author_name ? 'true' : 'false'">
                        <p x-show="errors.author_name" x-text="errors.author_name" x-cloak class="mt-1.5 text-[13px] font-medium text-sale"></p>
                    </div>
                    <div>
                        <label for="review-phone" class="mb-1.5 block text-sm font-semibold text-ink">Số điện thoại<span class="ml-0.5 text-sale" aria-hidden="true">*</span></label>
                        <input id="review-phone" type="tel" name="phone" required maxlength="20" inputmode="tel" autocomplete="tel" class="{{ $field }}" x-bind:aria-invalid="errors.phone ? 'true' : 'false'">
                        <p x-show="errors.phone" x-text="errors.phone" x-cloak class="mt-1.5 text-[13px] font-medium text-sale"></p>
                    </div>
                </div>

                <div>
                    <label for="review-email" class="mb-1.5 block text-sm font-semibold text-ink">Email <span class="font-normal text-muted">(không bắt buộc)</span></label>
                    <input id="review-email" type="email" name="email" maxlength="190" autocomplete="email" class="{{ $field }}" x-bind:aria-invalid="errors.email ? 'true' : 'false'">
                    <p x-show="errors.email" x-text="errors.email" x-cloak class="mt-1.5 text-[13px] font-medium text-sale"></p>
                </div>

                <div>
                    <label for="review-content" class="mb-1.5 block text-sm font-semibold text-ink">Nhận xét của bạn<span class="ml-0.5 text-sale" aria-hidden="true">*</span></label>
                    <textarea id="review-content" name="content" rows="4" required minlength="15" maxlength="3000" x-model="content" placeholder="Chia sẻ cảm nhận về chất lượng, tính năng, dịch vụ giao lắp… (tối thiểu 15 ký tự)" class="{{ $field }} py-3 leading-relaxed" x-bind:aria-invalid="errors.content ? 'true' : 'false'"></textarea>
                    <p class="mt-1 text-right text-xs text-muted"><span x-text="content.trim().length">0</span>/15 ký tự tối thiểu</p>
                    <p x-show="errors.content" x-text="errors.content" x-cloak class="text-[13px] font-medium text-sale"></p>
                </div>

                <div>
                    <span class="mb-1.5 block text-sm font-semibold text-ink">Hình ảnh thực tế <span class="font-normal text-muted">(tối đa 3 ảnh, mỗi ảnh ≤ 3 MB)</span></span>
                    <div class="flex flex-wrap gap-2">
                        <template x-for="(preview, i) in previews" :key="preview.url">
                            <div class="relative size-20 overflow-hidden rounded-sm border border-line bg-ground">
                                <img :src="preview.url" alt="" width="80" height="80" class="size-full object-cover">
                                <button type="button" x-on:click="removeFile(i)" class="absolute right-0.5 top-0.5 grid size-7 place-items-center rounded-full bg-brand-dark/80 text-white" aria-label="Xoá ảnh">
                                    <x-heroicon-o-x-mark class="size-4" />
                                </button>
                            </div>
                        </template>
                        <label x-show="previews.length < maxFiles" class="grid size-20 cursor-pointer place-items-center rounded-sm border border-dashed border-line-2 bg-white text-brand transition-colors hover:border-brand hover:bg-lav has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-brand">
                            <input type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" x-on:change="addFiles($event)">
                            <span class="flex flex-col items-center gap-0.5 text-xs font-semibold"><x-heroicon-o-camera class="size-6" />Thêm ảnh</span>
                        </label>
                    </div>
                    <p x-show="errors.images" x-text="errors.images" x-cloak class="mt-1.5 text-[13px] font-medium text-sale"></p>
                </div>

                <p x-show="message" x-text="message" x-cloak role="alert" class="rounded-sm bg-sale-soft px-3 py-2 text-[13px] font-medium text-sale"></p>

                <x-ui.button type="submit" variant="cta" size="lg" block class="font-bold" x-bind:aria-busy="loading">Gửi đánh giá</x-ui.button>
                <p class="text-center text-xs text-muted">Số điện thoại chỉ dùng để xác minh, không hiển thị công khai.</p>
            </form>
        </div>

        <div x-show="done" x-cloak role="status" class="py-6 text-center">
            <span class="mx-auto grid size-16 place-items-center rounded-full bg-ok-soft text-ok"><x-heroicon-o-check-circle class="size-9" /></span>
            <p class="mt-4 text-lg font-semibold text-ink">Đánh giá của bạn đang chờ duyệt</p>
            <p class="mt-1 text-[15px] text-ink-2" x-text="successMessage"></p>
            <x-ui.button type="button" variant="outline" size="md" class="mt-5" data-modal-close x-ref="doneClose">Đóng</x-ui.button>
        </div>
    </div>
</x-ui.modal>
