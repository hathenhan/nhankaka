/*
 | Product gallery: one main slide at a time, thumbnails, arrow keys and swipe.
 |   <div x-data="gallery({ count: 5 })" @keydown="onKeydown($event)" tabindex="0">
 |     <div @touchstart.passive="onTouchStart($event)" @touchend.passive="onTouchEnd($event)">
 |       <div data-gallery-slide x-show="is(0)">…
 |     <button data-gallery-thumb="0" @click="go(0)" :aria-current="is(0)">…
 */
export default function (Alpine) {
    Alpine.data('gallery', (config = {}) => ({
        index: config.start || 0,
        count: config.count || 0,
        startX: null,
        startY: null,

        init() {
            if (!this.count) {
                this.count = this.$el.querySelectorAll('[data-gallery-slide]').length;
            }
        },

        is(index) {
            return this.index === index;
        },

        go(index) {
            if (this.count < 1) {
                return;
            }

            this.index = ((index % this.count) + this.count) % this.count;
            this.$dispatch('gallery-change', { index: this.index });

            this.$nextTick(() => {
                const thumb = this.$el.querySelector(`[data-gallery-thumb="${this.index}"]`);
                const strip = thumb && thumb.parentElement;

                // Scroll the strip only (scrollIntoView would also move the page).
                if (strip && strip.scrollWidth > strip.clientWidth) {
                    strip.scrollTo({ left: thumb.offsetLeft - (strip.clientWidth - thumb.clientWidth) / 2, behavior: 'smooth' });
                }
            });
        },

        next() {
            this.go(this.index + 1);
        },

        prev() {
            this.go(this.index - 1);
        },

        onKeydown(event) {
            if (event.target.matches('input, textarea, select')) {
                return;
            }

            const moves = { ArrowRight: () => this.next(), ArrowLeft: () => this.prev(), Home: () => this.go(0), End: () => this.go(this.count - 1) };

            if (moves[event.key]) {
                event.preventDefault();
                moves[event.key]();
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
}
