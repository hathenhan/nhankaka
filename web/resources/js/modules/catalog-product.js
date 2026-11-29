/*
 | Product page (resources/views/catalog/product): view beacon + view_item tracking,
 | recently viewed, buy box (variants, add to cart), rental calculator, section tabs,
 | lightbox, reviews ("Xem thêm", "Viết đánh giá") and questions.
 |
 | The page is cached and identical for every visitor: everything visitor-specific
 | happens here. The rental maths mirror App\Services\Rental\RentalCalculator; the
 | server recomputes every amount when the line is added to the cart.
 */

function validationErrors(error) {
    const errors = {};

    Object.entries((error && error.errors) || {}).forEach(([key, messages]) => {
        const field = key.split('.')[0];

        if (!errors[field]) {
            errors[field] = Array.isArray(messages) ? messages[0] : String(messages);
        }
    });

    return errors;
}

function pad(value) {
    return String(value).padStart(2, '0');
}

function parseDate(iso) {
    const [year, month, day] = String(iso || '').split('-').map((part) => parseInt(part, 10));

    return year && month && day ? new Date(year, month - 1, day) : null;
}

function isoDate(date) {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** Same rule as RentalCalculator::endDate(): months never overflow (31/01 + 1 → 28/02). */
export function rentalEndDate(start, unit, duration) {
    const date = new Date(start.getFullYear(), start.getMonth(), start.getDate());

    if (unit === 'day') {
        date.setDate(date.getDate() + duration);
    } else if (unit === 'week') {
        date.setDate(date.getDate() + duration * 7);
    } else {
        const day = date.getDate();

        date.setDate(1);
        date.setMonth(date.getMonth() + duration);

        const last = new Date(date.getFullYear(), date.getMonth() + 1, 0).getDate();

        date.setDate(Math.min(day, last));
    }

    return date;
}

/** Same amounts as RentalCalculator::quote() (§6), plus the known delivery fee in the total. */
export function rentalQuote(plan, duration, quantity) {
    const fee = plan.price * duration * quantity;
    const first = plan.unit === 'month' ? plan.price * quantity : fee;
    const deposit = plan.deposit * quantity;
    const delivery = plan.delivery === null || plan.delivery === undefined ? null : plan.delivery;

    return { fee, first, deposit, delivery, total: first + deposit + (delivery || 0) };
}

export default function (Alpine, Shop) {
    Alpine.data('productPage', (config = {}) => ({
        init() {
            const item = config.item || {};

            // One view per page view; the HTML is cached, so the count comes from here.
            if (config.viewUrl) {
                const idle = window.requestIdleCallback || ((callback) => setTimeout(callback, 400));

                idle(() => Shop.fetch(config.viewUrl, { method: 'POST' }).catch(() => {}));
            }

            Shop.track('view_item', {
                ecommerce: {
                    currency: 'VND',
                    value: config.value === null || config.value === undefined ? undefined : config.value,
                    items: [{ ...item, quantity: 1 }],
                },
            });

            Shop.recentlyViewed.add({
                id: config.id,
                name: config.name,
                url: config.url,
                image: config.image,
                price_text: config.priceText,
            });
        },
    }));

    Alpine.data('recentlyViewed', (currentId) => ({
        items: [],

        init() {
            this.items = Shop.recentlyViewed.list().filter((item) => String(item.id) !== String(currentId)).slice(0, 10);
        },

        clear() {
            Shop.recentlyViewed.clear();
            this.items = [];
        },
    }));

    Alpine.data('buyBox', (config = {}) => ({
        variantId: config.variantId || null,
        variants: config.variants || [],
        quantity: 1,
        adding: false,
        buying: false,

        get variant() {
            return this.variants.find((variant) => variant.id === this.variantId) || null;
        },

        get variantName() {
            return this.variant ? this.variant.name : '';
        },

        get priceText() {
            return this.variant ? this.variant.priceText : Shop.money(config.price || 0);
        },

        get listText() {
            return this.variant ? this.variant.listText : config.listText || '';
        },

        get discount() {
            return this.variant ? this.variant.discount : config.discount || 0;
        },

        get price() {
            return this.variant ? this.variant.price : config.price || 0;
        },

        init() {
            this.$watch('variantId', () => {
                const sticky = document.querySelector('[data-sticky-price]');

                if (sticky && this.variant) {
                    sticky.textContent = this.variant.priceText;
                }
            });
        },

        cartItem() {
            return { ...(config.item || {}), item_variant: this.variant ? this.variant.name : undefined, price: this.price, quantity: this.quantity };
        },

        body(buyNow) {
            const body = { product_id: config.productId, quantity: this.quantity, mode: 'sale', buy_now: buyNow ? 1 : 0 };

            if (this.variantId) {
                body.variant_id = this.variantId;
            }

            return body;
        },

        onBuyNow() {
            // The form posts itself (works without JavaScript); only the tracking is added.
            this.buying = true;
            Shop.track('add_to_cart', { ecommerce: { currency: 'VND', value: this.price * this.quantity, items: [this.cartItem()] } });
            setTimeout(() => (this.buying = false), 8000);
        },

        async addToCart() {
            if (this.adding) {
                return;
            }

            this.adding = true;

            try {
                const result = await Shop.fetch('/gio-hang/them', { method: 'POST', body: this.body(false) });

                if (result && result.cart && result.cart.count !== undefined) {
                    Shop.setCartCount(result.cart.count);
                } else {
                    Shop.refreshCart();
                }

                Shop.toast((result && result.message) || 'Đã thêm sản phẩm vào giỏ hàng.', 'success');
                Shop.track('add_to_cart', { ecommerce: { currency: 'VND', value: this.price * this.quantity, items: [this.cartItem()] } });
            } catch (error) {
                Shop.toast(Shop.errorMessage(error), 'error');
            } finally {
                this.adding = false;
            }
        },
    }));

    Alpine.data('rentalCalc', (config = {}) => ({
        plans: config.plans || [],
        planId: config.planId,
        duration: 1,
        quantity: 1,
        startDate: config.start,
        today: isoDate(new Date()),
        error: '',
        busy: false,

        get plan() {
            return this.plans.find((plan) => plan.id === this.planId) || this.plans[0] || { min: 1, max: null, price: 0, deposit: 0, delivery: null, unit: 'month', unitLabel: 'tháng' };
        },

        get quote() {
            return rentalQuote(this.plan, this.duration, this.quantity);
        },

        get endText() {
            const start = parseDate(this.startDate);

            if (!start) {
                return '';
            }

            const end = rentalEndDate(start, this.plan.unit, this.duration);

            return `${pad(end.getDate())}/${pad(end.getMonth() + 1)}/${end.getFullYear()}`;
        },

        init() {
            this.duration = this.plan.min;

            // A cached page may carry yesterday's default date.
            const tomorrow = new Date();

            tomorrow.setDate(tomorrow.getDate() + 1);

            if (!this.startDate || this.startDate < this.today) {
                this.startDate = isoDate(tomorrow);
            }

            this.$watch('planId', () => this.setDuration(this.duration));
        },

        money(value) {
            return Shop.money(value);
        },

        setDuration(value) {
            const number = parseInt(value, 10);
            const max = this.plan.max === null || this.plan.max === undefined ? 120 : this.plan.max;

            this.duration = Math.min(max, Math.max(this.plan.min, Number.isNaN(number) ? this.plan.min : number));
        },

        checkStart() {
            this.error = this.startDate && this.startDate < this.today ? 'Ngày bắt đầu thuê không được ở trong quá khứ.' : '';
        },

        onSubmit(event) {
            this.checkStart();

            if (this.error) {
                event.preventDefault();

                return;
            }

            this.busy = true;
            Shop.track('add_to_cart', {
                ecommerce: {
                    currency: 'VND',
                    value: this.quote.fee,
                    items: [{ ...(config.item || {}), item_variant: this.plan.name, price: this.plan.price, quantity: this.quantity }],
                },
            });
            setTimeout(() => (this.busy = false), 8000);
        },
    }));

    // Section tabs: smooth scroll + highlight of the section in view.
    Alpine.data('productTabs', () => ({
        active: null,
        observer: null,

        init() {
            const links = Array.from(this.$el.querySelectorAll('[data-tab]'));
            const sections = links.map((link) => document.getElementById(link.dataset.tab)).filter(Boolean);

            this.active = links.length ? links[0].dataset.tab : null;

            if (!('IntersectionObserver' in window) || sections.length === 0) {
                return;
            }

            const visible = new Map();

            this.observer = new IntersectionObserver(
                (entries) => {
                    entries.forEach((entry) => visible.set(entry.target.id, entry.isIntersecting));

                    const first = sections.find((section) => visible.get(section.id));

                    if (first) {
                        this.active = first.id;
                    }
                },
                { rootMargin: '-80px 0px -55% 0px' },
            );

            sections.forEach((section) => this.observer.observe(section));
        },

        destroy() {
            this.observer && this.observer.disconnect();
        },

        go(event, id) {
            const target = document.getElementById(id);

            if (!target) {
                return;
            }

            event.preventDefault();
            this.active = id;

            const offset = this.$el.offsetHeight + 12;
            const top = target.getBoundingClientRect().top + window.scrollY - offset;
            const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            window.scrollTo({ top, behavior: reduce ? 'auto' : 'smooth' });
            history.replaceState(null, '', `#${id}`);
        },
    }));

    Alpine.data('productLightbox', (config = {}) => ({
        open: false,
        index: 0,
        count: config.count || 0,
        opener: null,
        startX: null,
        startY: null,

        show(index) {
            this.opener = document.activeElement;
            this.index = Math.max(0, Math.min(this.count - 1, Number(index) || 0));
            this.open = true;
            document.documentElement.style.overflow = 'hidden';
            this.$nextTick(() => this.$refs.close && this.$refs.close.focus());
        },

        close() {
            this.open = false;
            document.documentElement.style.overflow = '';
            window.dispatchEvent(new CustomEvent('gallery-go', { detail: { index: this.index } }));
            this.opener && this.opener.focus && this.opener.focus();
        },

        next() {
            this.index = (this.index + 1) % this.count;
        },

        prev() {
            this.index = (this.index - 1 + this.count) % this.count;
        },

        onKeydown(event) {
            if (!this.open) {
                return;
            }

            if (event.key === 'Escape') {
                this.close();
            } else if (event.key === 'ArrowRight') {
                this.next();
            } else if (event.key === 'ArrowLeft') {
                this.prev();
            } else if (event.key === 'Tab') {
                const focusable = Array.from(this.$el.querySelectorAll('button'));

                if (focusable.length) {
                    const first = focusable[0];
                    const last = focusable[focusable.length - 1];

                    if (event.shiftKey && document.activeElement === first) {
                        event.preventDefault();
                        last.focus();
                    } else if (!event.shiftKey && document.activeElement === last) {
                        event.preventDefault();
                        first.focus();
                    }
                }
            }
        },

        onTouchStart(event) {
            const touch = event.changedTouches[0];

            this.startX = touch.clientX;
            this.startY = touch.clientY;
        },

        onTouchEnd(event) {
            if (this.startX === null) {
                return;
            }

            const touch = event.changedTouches[0];
            const dx = touch.clientX - this.startX;
            const dy = touch.clientY - this.startY;

            this.startX = null;

            if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy) * 1.5) {
                dx < 0 ? this.next() : this.prev();
            }
        },
    }));

    Alpine.data('reviewList', (config = {}) => ({
        next: config.next || null,
        loading: false,

        async more() {
            if (this.loading || this.next === null) {
                return;
            }

            this.loading = true;

            try {
                const separator = config.url.includes('?') ? '&' : '?';
                const result = await Shop.fetch(`${config.url}${separator}reviews_page=${this.next}`);

                if (result && result.html) {
                    this.$refs.list.insertAdjacentHTML('beforeend', result.html);
                }

                this.next = result && result.next_page ? result.next_page : null;
            } catch (error) {
                Shop.toast(Shop.errorMessage(error), 'error');
            } finally {
                this.loading = false;
            }
        },
    }));

    Alpine.data('reviewForm', (config = {}) => ({
        rating: 0,
        hover: 0,
        content: '',
        files: [],
        previews: [],
        errors: {},
        message: '',
        successMessage: '',
        loading: false,
        done: false,
        maxFiles: config.maxFiles || 3,

        addFiles(event) {
            const chosen = Array.from(event.target.files || []);

            this.errors = { ...this.errors, images: '' };

            chosen.forEach((file) => {
                if (this.files.length >= this.maxFiles) {
                    this.errors.images = `Chỉ được gửi tối đa ${this.maxFiles} hình ảnh.`;

                    return;
                }

                if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
                    this.errors.images = 'Chỉ nhận ảnh JPG, PNG hoặc WebP.';

                    return;
                }

                if (file.size > config.maxSize) {
                    this.errors.images = 'Mỗi hình ảnh tối đa 3 MB.';

                    return;
                }

                this.files.push(file);
                this.previews.push({ url: URL.createObjectURL(file) });
            });

            event.target.value = '';
        },

        removeFile(index) {
            const [preview] = this.previews.splice(index, 1);

            this.files.splice(index, 1);
            preview && URL.revokeObjectURL(preview.url);
        },

        validate(form) {
            const errors = {};

            if (!this.rating) {
                errors.rating = 'Vui lòng chọn số sao đánh giá.';
            }

            if (!form.author_name.value.trim()) {
                errors.author_name = 'Vui lòng nhập họ và tên.';
            }

            if (!form.phone.value.trim()) {
                errors.phone = 'Vui lòng nhập số điện thoại.';
            }

            if (this.content.trim().length < 15) {
                errors.content = 'Nội dung đánh giá cần ít nhất 15 ký tự.';
            }

            this.errors = errors;

            return Object.keys(errors).length === 0;
        },

        async submit(form) {
            this.message = '';

            if (this.loading || !this.validate(form)) {
                return;
            }

            const body = new FormData(form);

            body.delete('images[]');
            this.files.forEach((file) => body.append('images[]', file));
            this.loading = true;

            try {
                const result = await Shop.fetch(config.action, { method: 'POST', body });

                this.successMessage = (result && result.message) || 'Cảm ơn bạn đã đánh giá sản phẩm.';
                this.done = true;
                // The submit button disappears: keep the focus inside the dialog.
                setTimeout(() => this.$refs.doneClose && this.$refs.doneClose.focus(), 60);
                form.reset();
                this.rating = 0;
                this.content = '';
                this.previews.forEach((preview) => URL.revokeObjectURL(preview.url));
                this.previews = [];
                this.files = [];
            } catch (error) {
                this.errors = validationErrors(error);
                this.message = Object.keys(this.errors).length ? '' : Shop.errorMessage(error);
            } finally {
                this.loading = false;
            }
        },
    }));

    Alpine.data('questionForm', (config = {}) => ({
        expanded: false,
        errors: {},
        message: '',
        successMessage: '',
        loading: false,
        done: false,

        async submit(form) {
            this.message = '';
            this.expanded = true;

            const errors = {};

            if (form.content.value.trim().length < 10) {
                errors.content = 'Câu hỏi cần ít nhất 10 ký tự.';
            }

            if (!form.author_name.value.trim()) {
                errors.author_name = 'Vui lòng nhập họ và tên.';
            }

            if (!form.phone.value.trim()) {
                errors.phone = 'Vui lòng nhập số điện thoại.';
            }

            this.errors = errors;

            if (Object.keys(errors).length || this.loading) {
                return;
            }

            this.loading = true;

            try {
                const result = await Shop.fetch(config.action, { method: 'POST', body: new FormData(form) });

                this.successMessage = (result && result.message) || 'Cảm ơn bạn đã đặt câu hỏi.';
                this.done = true;
                form.reset();
            } catch (error) {
                this.errors = validationErrors(error);
                this.message = Object.keys(this.errors).length ? '' : Shop.errorMessage(error);
            } finally {
                this.loading = false;
            }
        },
    }));
}
