/*
 | Sales module scripts (docs/ARCHITECTURE.md §8): cart page, checkout form, order page.
 | Loaded by resources/js/app.js through the modules glob.
 |
 | No amount is computed here. The cart endpoints return the re-rendered cart
 | (`html`) and its totals; the checkout form only switches between the numbers
 | the server printed for each payment option.
 */
export default function (Alpine, Shop) {
    /*
     | <div x-data="cartPage()"> … <div x-ref="content">server-rendered cart</div></div>
     |
     | update(id)      PATCH /gio-hang/{id} with the line's steppers (debounced, optimistic: the
     |                 stepper already shows the new value, the line is dimmed until the server answers)
     | remove(id)      DELETE /gio-hang/{id}
     | applyCoupon(e)  POST /gio-hang/ma-giam-gia
     | removeCoupon()  DELETE /gio-hang/ma-giam-gia
     */
    Alpine.data('cartPage', (config = {}) => ({
        busy: false,
        pending: null,
        couponError: '',
        timers: {},
        sequence: 0,

        lineElement(id) {
            return this.$refs.content.querySelector(`[data-line="${id}"]`);
        },

        readNumber(line, selector) {
            const input = line ? line.querySelector(`${selector} input`) : null;
            const component = line ? line.querySelector(selector) : null;

            if (component && window.Alpine) {
                const data = window.Alpine.$data(component);

                if (data && Number.isFinite(data.value)) {
                    return data.value;
                }
            }

            return input ? parseInt(input.value, 10) : NaN;
        },

        update(id) {
            clearTimeout(this.timers[id]);
            this.timers[id] = setTimeout(() => this.sendUpdate(id), 350);
        },

        async sendUpdate(id) {
            const line = this.lineElement(id);

            if (!line) {
                return;
            }

            const body = { quantity: this.readNumber(line, '[data-qty]') };
            const duration = this.readNumber(line, '[data-duration]');

            if (Number.isFinite(duration)) {
                body.rental_duration = duration;
            }

            await this.request(`/gio-hang/${id}`, { method: 'PATCH', body }, id);
        },

        async remove(id) {
            clearTimeout(this.timers[id]);

            const line = this.lineElement(id);
            const item = line ? { item_name: (line.querySelector('h3') || line).textContent.trim() } : null;
            const result = await this.request(`/gio-hang/${id}`, { method: 'DELETE' }, id);

            if (result && item) {
                Shop.track('remove_from_cart', { ecommerce: { currency: 'VND', items: [item] } });
            }
        },

        async applyCoupon(event) {
            const input = event.target.querySelector('input[name="code"]');
            const code = input ? input.value.trim() : '';

            this.couponError = '';

            if (code === '') {
                this.couponError = 'Vui lòng nhập mã giảm giá.';

                return;
            }

            const result = await this.request('/gio-hang/ma-giam-gia', { method: 'POST', body: { code } }, null, true);

            if (result && result.message) {
                Shop.toast(result.message);
            }
        },

        async removeCoupon() {
            const result = await this.request('/gio-hang/ma-giam-gia', { method: 'DELETE' });

            if (result && result.message) {
                Shop.toast(result.message, 'info');
            }
        },

        /** Send a cart change and swap in what the server rendered. Only the latest answer is applied. */
        async request(url, options, lineId = null, couponForm = false) {
            const ticket = ++this.sequence;

            this.busy = true;
            this.pending = lineId;

            try {
                const result = await Shop.fetch(url, options);

                if (ticket === this.sequence && result) {
                    this.apply(result);
                }

                return result;
            } catch (error) {
                const message = Shop.errorMessage(error);

                if (couponForm) {
                    this.couponError = message;
                } else {
                    Shop.toast(message, 'error');
                }

                if (error.status === 404) {
                    // The line is gone (another tab, expired session): show the real cart.
                    window.location.reload();
                } else if (error.data && Array.isArray(error.data.lines)) {
                    this.restore(error.data.lines);
                }

                return null;
            } finally {
                if (ticket === this.sequence) {
                    this.busy = false;
                    this.pending = null;
                }
            }
        },

        apply(result) {
            if (typeof result.html === 'string') {
                this.$refs.content.innerHTML = result.html;
            }

            if (result.cart && result.cart.count !== undefined) {
                Shop.setCartCount(result.cart.count);
            }

            this.couponError = '';
        },

        /** Put the steppers back to what the cart really holds after a refused change. */
        restore(lines) {
            lines.forEach((entry) => {
                const line = this.lineElement(entry.id);

                if (!line || !window.Alpine) {
                    return;
                }

                const quantity = line.querySelector('[data-qty]');
                const duration = line.querySelector('[data-duration]');

                if (quantity) {
                    window.Alpine.$data(quantity).value = entry.quantity;
                }

                if (duration && entry.rental) {
                    window.Alpine.$data(duration).value = entry.rental.duration;
                }
            });
        },
    }));

    /*
     | <form x-data="checkoutForm({ invoice, option, method, payNow: { full, deposit }, payable,
     |                              depositGateways, addresses, tracking })" x-on:submit="submit($event)">
     |
     | Reports GA4 begin_checkout once per visit of the form (not when it comes back with errors).
     */
    Alpine.data('checkoutForm', (config = {}) => ({
        invoice: Boolean(config.invoice),
        option: config.option === 'deposit' ? 'deposit' : 'full',
        method: config.method || null,
        submitting: false,
        payNow: config.payNow || { full: 0, deposit: 0 },
        payable: Number(config.payable) || 0,
        depositGateways: Array.isArray(config.depositGateways) ? config.depositGateways : [],
        addresses: Array.isArray(config.addresses) ? config.addresses : [],

        init() {
            this.syncMethods();
            this.$watch('option', () => this.syncMethods());

            // A page restored from the back/forward cache must be usable again.
            const placeUrl = this.$el.getAttribute('action');

            window.addEventListener('pageshow', (event) => {
                if (event.persisted) {
                    this.submitting = false;
                    // Undo what sendCoupon() changed before the page was left.
                    this.$el.setAttribute('action', placeUrl);
                    this.$el.querySelectorAll('[data-coupon-field]').forEach((field) => field.remove());
                }
            });

            // The coupon box (form #checkout-coupon) is sent through this form, so the typed fields survive.
            const couponForm = document.getElementById('checkout-coupon');

            if (couponForm) {
                couponForm.addEventListener('submit', (event) => {
                    event.preventDefault();
                    this.sendCoupon(couponForm);
                });
            }

            if (config.tracking && !this.$el.querySelector('[aria-invalid="true"]')) {
                Shop.track('begin_checkout', { ecommerce: config.tracking });
            }
        },

        /** Post the checkout form to the coupon endpoint; the server sends the visitor back with the input. */
        sendCoupon(couponForm) {
            if (this.submitting) {
                return;
            }

            const form = this.$el;

            new FormData(couponForm).forEach((value, name) => {
                if (name === '_token' || typeof value !== 'string') {
                    return;
                }

                const field = document.createElement('input');

                field.type = 'hidden';
                field.dataset.couponField = '';
                field.name = name;
                field.value = value;
                form.appendChild(field);
            });

            this.submitting = true;
            form.action = couponForm.action;
            HTMLFormElement.prototype.submit.call(form);
        },

        money(amount) {
            return Shop.money(amount);
        },

        payNowAmount() {
            return Number(this.payNow[this.option]) || 0;
        },

        payNowText() {
            return Shop.money(this.payNowAmount());
        },

        payLater() {
            return Math.max(0, this.payable - this.payNowAmount());
        },

        methodInputs() {
            return Array.from(this.$el.querySelectorAll('[data-payment-methods] input[type="radio"]'));
        },

        pickMethod(event) {
            if (event.target && event.target.type === 'radio') {
                this.method = event.target.value;
            }
        },

        /** A deposit cannot be paid on delivery: switch those methods off and move the choice. */
        syncMethods() {
            const inputs = this.methodInputs();
            const allowed = (input) => this.option !== 'deposit' || this.depositGateways.includes(input.value);

            inputs.forEach((input) => {
                const usable = allowed(input);
                const card = input.closest('label');

                input.disabled = !usable;

                if (card) {
                    card.classList.toggle('opacity-50', !usable);
                    card.classList.toggle('cursor-not-allowed', !usable);
                }
            });

            const current = inputs.find((input) => input.checked);

            if (!current || current.disabled) {
                const next = inputs.find((input) => !input.disabled);

                if (current) {
                    current.checked = false;
                }

                if (next) {
                    next.checked = true;
                }

                this.method = next ? next.value : null;
            }
        },

        useAddress(id) {
            const address = this.addresses.find((entry) => String(entry.id) === String(id));
            const set = (name, value) => {
                const field = this.$el.querySelector(`[name="${name}"]`);

                if (field) {
                    field.value = value ?? '';
                }
            };

            if (!address) {
                ['ward', 'address_line'].forEach((name) => set(name, ''));
                set('province_code', '');

                return;
            }

            set('customer_name', address.name);
            set('customer_phone', address.phone);
            set('province_code', address.province);
            set('ward', address.ward);
            set('address_line', address.line);
        },

        submit(event) {
            if (this.submitting) {
                event.preventDefault();

                return;
            }

            this.submitting = true;
        },
    }));

    // Order page: report the purchase. The server prints [data-purchase] once per order.
    const reportPurchase = () => {
        const holder = document.querySelector('[data-purchase]');

        if (!holder) {
            return;
        }

        try {
            Shop.track('purchase', { ecommerce: JSON.parse(holder.dataset.purchase) });
        } catch {
            // A malformed payload must not break the page.
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', reportPurchase, { once: true });
    } else {
        reportPurchase();
    }
}
