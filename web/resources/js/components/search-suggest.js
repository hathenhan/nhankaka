/*
 | Header search with suggestions: GET /search/goi-y?q= →
 | { products: [{name, url, image, price_text}], categories: [{name, url}] } (§12).
 | An endpoint that is missing or failing simply shows no suggestions; Enter still
 | submits the form to /search.
 */
export default function (Alpine) {
    Alpine.data('searchSuggest', (config = {}) => ({
        query: config.query || '',
        open: false,
        loading: false,
        searched: false,
        products: [],
        categories: [],
        active: -1,
        timer: null,
        controller: null,

        init() {
            // On the results page the field shows the current query. It is read from the
            // address bar, not rendered by the server, so the layout stays cacheable.
            if (!this.query && window.location.pathname === (config.action || '/search')) {
                this.query = new URLSearchParams(window.location.search).get('q') || '';
            }
        },

        get items() {
            return [...this.categories, ...this.products];
        },

        get searchUrl() {
            return `${config.action || '/search'}?q=${encodeURIComponent(this.query.trim())}`;
        },

        onInput() {
            clearTimeout(this.timer);

            const query = this.query.trim();

            if (query.length < 2) {
                this.reset();

                return;
            }

            this.timer = setTimeout(() => this.load(query), 220);
        },

        async load(query) {
            if (this.controller) {
                this.controller.abort();
            }

            this.controller = new AbortController();
            this.loading = true;

            try {
                const data = await window.Shop.fetch(`${config.endpoint || '/search/goi-y'}?q=${encodeURIComponent(query)}`, {
                    signal: this.controller.signal,
                });

                if (query !== this.query.trim()) {
                    return;
                }

                this.products = Array.isArray(data && data.products) ? data.products.slice(0, 6) : [];
                this.categories = Array.isArray(data && data.categories) ? data.categories.slice(0, 4) : [];
                this.active = -1;
                this.searched = true;
                this.open = true;
            } catch (error) {
                if (error && error.name === 'AbortError') {
                    return;
                }

                this.reset();
            } finally {
                this.loading = false;
            }
        },

        reset() {
            this.products = [];
            this.categories = [];
            this.active = -1;
            this.searched = false;
            this.open = false;
        },

        close() {
            this.open = false;
            this.active = -1;
        },

        onFocus() {
            if (this.searched && this.query.trim().length >= 2) {
                this.open = true;
            }
        },

        onKeydown(event) {
            const count = this.items.length;

            if (event.key === 'Escape') {
                if (this.open) {
                    event.preventDefault();
                    this.close();
                }

                return;
            }

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                if (count === 0) {
                    return;
                }

                event.preventDefault();
                this.open = true;

                const step = event.key === 'ArrowDown' ? 1 : -1;

                // -1 is "nothing chosen": Enter then submits the typed query.
                this.active = ((this.active + 1 + step + (count + 1)) % (count + 1)) - 1;

                return;
            }

            if (event.key === 'Enter' && this.open && this.active >= 0 && this.items[this.active]) {
                event.preventDefault();
                window.location.href = this.items[this.active].url;
            }
        },

        optionId(index) {
            return `${config.id || 'search'}-option-${index}`;
        },
    }));
}
