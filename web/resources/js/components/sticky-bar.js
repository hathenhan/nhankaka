/*
 | Sticky buy bar: visible while its target (the main buy box / button) is out of
 | view. Publishes its rendered height as --sticky-bar-h so floating buttons and
 | toasts move out of the way.
 |   <div x-data="stickyBar('#buy-box')" x-show="visible" x-cloak class="fixed inset-x-0 bottom-[calc(var(--bottom-bar-h)+env(safe-area-inset-bottom,0px))]">
 */
export default function (Alpine) {
    Alpine.data('stickyBar', (target = null) => ({
        visible: false,
        observer: null,
        resizer: null,

        init() {
            const element = typeof target === 'string' ? document.querySelector(target) : target;

            // The height is measured whenever the bar appears, disappears or re-wraps
            // (x-show applies a little later than the state change).
            if ('ResizeObserver' in window) {
                this.resizer = new ResizeObserver(() => this.sync());
                this.resizer.observe(this.$el);
            } else {
                this.$watch('visible', () => setTimeout(() => this.sync(), 80));
            }

            if (!element || !('IntersectionObserver' in window)) {
                this.visible = true;

                return;
            }

            this.observer = new IntersectionObserver(([entry]) => {
                this.visible = !entry.isIntersecting;
            });
            this.observer.observe(element);
        },

        destroy() {
            this.observer && this.observer.disconnect();
            this.resizer && this.resizer.disconnect();
            document.documentElement.style.removeProperty('--sticky-bar-h');
        },

        sync() {
            document.documentElement.style.setProperty('--sticky-bar-h', `${this.$el.offsetHeight}px`);
        },
    }));
}
