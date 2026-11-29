/*
 | Callback request ("để lại số điện thoại"): POST /yeu-cau-goi-lai
 | (docs/ARCHITECTURE.md §12). Used by <x-lead.callback-form>.
 |   x-data="leadForm({ source: 'product-page', productId: 12, modal: 'callback' })"
 */

/** Same rule as App\Support\Vn::isValidPhone(): mobile 03/05/07/08/09 + 8 digits, landline 02 + 8–9 digits. */
export function normalizePhone(value) {
    let phone = String(value || '').replace(/[\s.\-()  -​ ]+/g, '');

    if (phone.startsWith('+84')) {
        phone = phone.slice(3);
    } else if (phone.startsWith('0084')) {
        phone = phone.slice(4);
    } else if (phone.startsWith('84') && phone.length >= 11) {
        phone = phone.slice(2);
    } else {
        return phone;
    }

    return phone.startsWith('0') ? phone : `0${phone}`;
}

export function isValidPhone(value) {
    return /^(?:0[35789]\d{8}|02\d{8,9})$/.test(normalizePhone(value));
}

export default function (Alpine) {
    Alpine.data('leadForm', (config = {}) => ({
        phone: '',
        name: '',
        message: '',
        website: '',
        source: config.source || 'web',
        productId: config.productId || null,
        loading: false,
        done: false,
        error: '',
        successMessage: '',

        init() {
            if (!config.modal) {
                return;
            }

            // Inside a modal: every opening starts clean and may carry the product it was opened for.
            this.$watch('$store.modal.active', (active) => {
                if (active !== config.modal) {
                    return;
                }

                const payload = this.$store.modal.payload || {};

                this.done = false;
                this.error = '';
                this.productId = payload.productId || config.productId || null;
                this.source = payload.source || config.source || 'web';
            });
        },

        async submit() {
            if (this.loading) {
                return;
            }

            this.error = '';

            if (!isValidPhone(this.phone)) {
                this.error = 'Vui lòng nhập số điện thoại hợp lệ, ví dụ 0981 580 000.';
                this.$refs.phone && this.$refs.phone.focus();

                return;
            }

            this.loading = true;

            try {
                const result = await window.Shop.fetch(config.endpoint || '/yeu-cau-goi-lai', {
                    method: 'POST',
                    body: {
                        phone: normalizePhone(this.phone),
                        name: this.name.trim() || null,
                        message: this.message.trim() || null,
                        product_id: this.productId,
                        source: String(this.source).slice(0, 50),
                        page_url: window.location.href.slice(0, 2000),
                        website: this.website,
                    },
                });

                this.successMessage = (result && result.message) || 'Toshiko đã nhận được yêu cầu và sẽ gọi lại cho bạn trong ít phút.';
                this.done = true;
                this.phone = '';
                this.message = '';

                window.Shop.track('generate_lead', { lead_source: this.source, product_id: this.productId });
            } catch (error) {
                this.error = window.Shop.errorMessage(error);
            } finally {
                this.loading = false;
            }
        },

        again() {
            this.done = false;
            this.error = '';
            this.$nextTick(() => this.$refs.phone && this.$refs.phone.focus());
        },
    }));
}
