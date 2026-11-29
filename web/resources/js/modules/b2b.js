/*
 | b2b module: quote form (prefill from the query string, product combobox, rental fields),
 | battery finder enhancement and the thank-you page tracking event.
 */

const fold = (value) => String(value || '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/đ/g, 'd')
    .replace(/Đ/g, 'D')
    .toLowerCase();

/** need => which category group the form defaults to when only ?category= is given */
const CATEGORY_NEED = {
    'pin-xe-nang': 'battery_buy',
    'thue-pin-xe-nang': 'battery_rent',
    'xe-nang-dien': 'buy',
    'thue-xe-nang-dien': 'rent',
    'may-lam-da': 'buy',
    'thue-may-lam-da': 'rent',
};

const CATEGORY_ROOT = {
    'thue-pin-xe-nang': 'pin-xe-nang',
    'thue-xe-nang-dien': 'xe-nang-dien',
    'thue-may-lam-da': 'may-lam-da',
};

export default function (Alpine, Shop) {
    Alpine.data('quoteForm', (config = {}) => ({
        need: config.need || 'buy',
        productId: config.productId || '',
        query: '',
        open: false,
        submitting: false,
        root: '',
        products: config.products || [],

        init() {
            const selected = this.products.find((item) => String(item.id) === String(this.productId));

            if (selected) {
                this.query = selected.name;
            }

            // The page is served from a shared cache: prefill here, the server validates on POST.
            if (!config.hasOld) {
                this.prefillFromUrl();
            }

            this.$watch('need', () => { this.submitting = false; });
        },

        prefillFromUrl() {
            let params;

            try {
                params = new URLSearchParams(window.location.search);
            } catch (e) {
                return;
            }

            const category = params.get('category') || '';
            const slug = params.get('product') || '';
            const need = params.get('need') || '';

            if (category) {
                this.root = CATEGORY_ROOT[category] || category;

                if (CATEGORY_NEED[category]) {
                    this.setNeed(CATEGORY_NEED[category]);
                }
            }

            if (need) {
                this.setNeed(need);
            }

            const product = slug ? this.products.find((item) => item.slug === slug) : null;

            if (product) {
                this.pick(product);
            }
        },

        setNeed(value) {
            const radio = this.$root.querySelector(`input[name="need"][value="${CSS.escape(value)}"]`);

            if (radio) {
                this.need = value;
                radio.checked = true;
            }
        },

        get isRent() {
            return (config.rentNeeds || []).includes(this.need);
        },

        get filtered() {
            const term = fold(this.query).trim();
            const selected = this.products.find((item) => String(item.id) === String(this.productId));

            // After a pick the field shows the product name: list everything again.
            if (selected && term === fold(selected.name).trim()) {
                return this.products.slice(0, 40);
            }

            const words = term.split(/\s+/).filter(Boolean);

            return this.products
                .filter((item) => {
                    const haystack = fold(`${item.name} ${item.group}`);

                    return words.every((word) => haystack.includes(word));
                })
                .sort((a, b) => Number(b.root === this.root) - Number(a.root === this.root))
                .slice(0, 40);
        },

        pick(item) {
            this.productId = item.id;
            this.query = item.name;
            this.open = false;
        },

        pickFirst() {
            if (this.filtered.length > 0) {
                this.pick(this.filtered[0]);
            }
        },

        clearProduct() {
            this.productId = '';
            this.query = '';
        },
    }));

    Alpine.data('quoteThanks', (config = {}) => ({
        init() {
            Shop.track('generate_lead', { lead_source: 'quote', quote_code: config.code, need: config.need });
        },
    }));

    Alpine.data('batteryFinder', () => ({
        loading: false,

        submit() {
            this.loading = true;
        },

        /** Picking a forklift model resets the battery filters: the model decides voltage already. */
        modelChanged(event) {
            const form = event.target.form;

            if (event.target.value) {
                form.querySelectorAll('[data-battery-filter]').forEach((control) => { control.value = ''; });
            }

            this.submit();
            form.requestSubmit();
        },
    }));
}
