import { focusInto, lockScroll, trapTab, unlockScroll } from './overlay.js';

/*
 | Modal stack: one modal is open at a time, addressed by name.
 |   $store.modal.open('callback', { productId: 12 })   $store.modal.close()
 |   <button data-modal-open="callback" data-product-id="12">   <button data-modal-close>
 | <x-ui.modal name="…"> renders the dialog and uses the `modal` component below.
 */
export default function (Alpine) {
    Alpine.store('modal', {
        active: null,
        payload: {},
        opener: null,

        open(name, payload = {}) {
            if (!name) {
                return;
            }

            if (this.active === null) {
                this.opener = document.activeElement;
                lockScroll();
            }

            this.payload = payload || {};
            this.active = name;
        },

        close(name = null) {
            if (this.active === null || (name !== null && this.active !== name)) {
                return;
            }

            const opener = this.opener;

            this.active = null;
            this.payload = {};
            this.opener = null;
            unlockScroll();

            if (opener && typeof opener.focus === 'function' && document.contains(opener)) {
                opener.focus({ preventScroll: true });
            }
        },

        is(name) {
            return this.active === name;
        },
    });

    Alpine.data('modal', (name) => ({
        name,

        get open() {
            return this.$store.modal.active === name;
        },

        init() {
            this.$watch('open', (open) => {
                if (open) {
                    this.$nextTick(() => focusInto(this.$refs.panel));
                }
            });
        },

        close() {
            this.$store.modal.close(name);
        },

        onKeydown(event) {
            if (event.key === 'Escape') {
                event.stopPropagation();
                this.close();
            } else {
                trapTab(event, this.$refs.panel);
            }
        },
    }));

    document.addEventListener('click', (event) => {
        const target = event.target.closest ? event.target : null;
        const opener = target && target.closest('[data-modal-open]');

        if (opener) {
            event.preventDefault();

            const { modalOpen, ...payload } = opener.dataset;

            Alpine.store('modal').open(modalOpen, payload);

            return;
        }

        if (target && target.closest('[data-modal-close]')) {
            event.preventDefault();
            Alpine.store('modal').close();
        }
    });
}
