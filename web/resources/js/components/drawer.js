import { focusInto, lockScroll, trapTab, unlockScroll } from './overlay.js';

/*
 | Off-canvas panel addressed by name:
 |   <div x-data="drawer('menu')" x-show="open" @keydown="onKeydown($event)"> <div x-ref="panel">…
 |   <button data-drawer-open="menu">     <button data-drawer-close>
 | megaMenu is the desktop hover / focus panel of the header.
 */
export function drawer(name) {
    return {
        name,
        open: false,
        opener: null,

        init() {
            this.onOpen = (event) => {
                if (!event.detail || event.detail.name === name) {
                    this.show();
                }
            };
            this.onClose = (event) => {
                if (!event.detail || !event.detail.name || event.detail.name === name) {
                    this.hide();
                }
            };

            window.addEventListener('drawer:open', this.onOpen);
            window.addEventListener('drawer:close', this.onClose);
        },

        destroy() {
            window.removeEventListener('drawer:open', this.onOpen);
            window.removeEventListener('drawer:close', this.onClose);

            if (this.open) {
                unlockScroll();
            }
        },

        show() {
            if (this.open) {
                return;
            }

            this.opener = document.activeElement;
            this.open = true;
            lockScroll();
            this.$nextTick(() => focusInto(this.$refs.panel));
        },

        hide() {
            if (!this.open) {
                return;
            }

            this.open = false;
            unlockScroll();

            if (this.opener && document.contains(this.opener)) {
                this.opener.focus({ preventScroll: true });
            }

            this.opener = null;
        },

        toggle() {
            return this.open ? this.hide() : this.show();
        },

        onKeydown(event) {
            if (event.key === 'Escape') {
                event.stopPropagation();
                this.hide();
            } else {
                trapTab(event, this.$refs.panel);
            }
        },
    };
}

export default function (Alpine) {
    Alpine.data('drawer', drawer);

    Alpine.data('megaMenu', () => ({
        open: false,
        mouse: false,
        timer: null,

        enter(event) {
            if (event.pointerType !== 'mouse') {
                return;
            }

            this.mouse = true;
            clearTimeout(this.timer);
            this.timer = setTimeout(() => (this.open = true), 90);
        },

        leave(event) {
            if (event.pointerType !== 'mouse') {
                return;
            }

            this.mouse = false;
            clearTimeout(this.timer);
            this.timer = setTimeout(() => (this.open = false), 180);
        },

        // A mouse click on the trigger keeps the hovered panel open; touch and keyboard toggle it.
        toggle() {
            clearTimeout(this.timer);
            this.open = this.mouse ? true : !this.open;
        },

        close() {
            clearTimeout(this.timer);
            this.open = false;
        },

        onKeydown(event) {
            if (event.key === 'Escape' && this.open) {
                this.close();
                this.$refs.trigger.focus();
            }
        },

        onFocusout(event) {
            if (event.relatedTarget && !this.$el.contains(event.relatedTarget)) {
                this.close();
            }
        },
    }));

    document.addEventListener('click', (event) => {
        const target = event.target.closest ? event.target : null;
        const opener = target && target.closest('[data-drawer-open]');

        if (opener) {
            event.preventDefault();
            window.dispatchEvent(new CustomEvent('drawer:open', { detail: { name: opener.dataset.drawerOpen } }));

            return;
        }

        const closer = target && target.closest('[data-drawer-close]');

        if (closer) {
            window.dispatchEvent(new CustomEvent('drawer:close', { detail: { name: closer.dataset.drawerClose || null } }));
        }
    });
}
