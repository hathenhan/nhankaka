import { drawer } from './drawer.js';

/*
 | Listing filters: an inline sidebar on desktop, a drawer below `lg`.
 |   <div x-data="filterDrawer({ name: 'filters', autoSubmit: true })" @change="onChange($event)">
 |     <button @click="show()">Bộ lọc <span x-show="count" x-text="count"></span></button>
 |     <div x-ref="panel"><form x-ref="form" method="get">…</form></div>
 | Fields marked [data-filter-ignore] (sort order, hidden inputs) are not counted.
 */
export default function (Alpine) {
    Alpine.data('filterDrawer', (config = {}) => ({
        ...drawer(config.name || 'filters'),
        count: 0,

        init() {
            drawer(config.name || 'filters').init.call(this);
            this.count = this.countActive();
        },

        form() {
            return this.$refs.form || this.$el.querySelector('form');
        },

        fields() {
            const form = this.form();

            return form ? [...form.querySelectorAll('input, select')].filter((field) => field.type !== 'hidden' && !field.closest('[data-filter-ignore]')) : [];
        },

        countActive() {
            return this.fields().filter((field) => (field.type === 'checkbox' || field.type === 'radio' ? field.checked && field.value !== '' : field.value !== '')).length;
        },

        isDesktop() {
            return window.matchMedia('(min-width: 64rem)').matches;
        },

        onChange() {
            this.count = this.countActive();

            // On desktop a change applies at once; in the drawer the visitor confirms with the button.
            if (config.autoSubmit && this.isDesktop()) {
                this.submit();
            }
        },

        submit() {
            const form = this.form();

            if (!form) {
                return;
            }

            // Empty fields would only clutter the canonical query string.
            [...form.elements].forEach((field) => {
                if (field.name && field.value === '' && field.type !== 'checkbox' && field.type !== 'radio') {
                    field.disabled = true;
                }
            });

            form.requestSubmit ? form.requestSubmit() : form.submit();
        },

        clear() {
            this.fields().forEach((field) => {
                if (field.type === 'checkbox' || field.type === 'radio') {
                    field.checked = false;
                } else {
                    field.value = '';
                }
            });

            this.count = 0;
            this.submit();
        },
    }));
}
