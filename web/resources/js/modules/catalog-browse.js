/*
 | Catalog browsing (module catalog): listing filters, sort select, home hero slider.
 |
 | - form[data-listing-filters]: submitted as the canonical query string
 |   (?con-lan=4d,5d&gia=10-20&thuong-hieu=toshiko&sort=gia-tang) instead of the
 |   array form a plain GET would produce (?con-lan[]=4d&con-lan[]=5d).
 | - select[data-autosubmit]: submits its form on change (sort order).
 | - heroSlider: CSS scroll-snap slider with dots and arrows (Alpine).
 */

/** Serialise a filter form: one key per group, values joined by commas, empty fields dropped. */
export function canonicalQuery(form) {
    const values = new Map();

    new FormData(form).forEach((value, rawKey) => {
        const key = rawKey.endsWith('[]') ? rawKey.slice(0, -2) : rawKey;
        const text = String(value).trim();

        if (text === '') {
            return;
        }

        if (!values.has(key)) {
            values.set(key, []);
        }

        text.split(',').forEach((item) => {
            const part = item.trim();

            if (part !== '' && !values.get(key).includes(part)) {
                values.get(key).push(part);
            }
        });
    });

    const parts = [];

    values.forEach((list, key) => {
        parts.push(`${encodeURIComponent(key)}=${list.map((item) => encodeURIComponent(item)).join(',')}`);
    });

    return parts.join('&');
}

function onSubmit(event) {
    const form = event.target;

    if (!(form instanceof HTMLFormElement) || !form.matches('[data-listing-filters], [data-listing-sort]')) {
        return;
    }

    event.preventDefault();

    const action = new URL(form.getAttribute('action') || window.location.href, window.location.href);
    const query = canonicalQuery(form);

    window.location.assign(`${action.pathname}${query ? `?${query}` : ''}${action.hash}`);
}

function onChange(event) {
    const select = event.target;

    if (select instanceof HTMLSelectElement && select.matches('[data-autosubmit]') && select.form) {
        select.form.requestSubmit ? select.form.requestSubmit() : select.form.submit();
    }
}

export default function (Alpine) {
    document.addEventListener('submit', onSubmit);
    document.addEventListener('change', onChange);

    /*
     | Product rail with previous / next buttons (desktop):
     |   <div x-data="railScroller"> <div x-ref="track" class="overflow-x-auto">…</div> <button @click="scrollBy(1)">
     */
    Alpine.data('railScroller', () => ({
        canPrev: false,
        canNext: false,

        init() {
            this.update = () => {
                const track = this.$refs.track;

                this.canPrev = track.scrollLeft > 4;
                this.canNext = track.scrollLeft + track.clientWidth < track.scrollWidth - 4;
            };

            this.$refs.track.addEventListener('scroll', this.update, { passive: true });
            window.addEventListener('resize', this.update, { passive: true });
            this.update();
        },

        destroy() {
            window.removeEventListener('resize', this.update);
        },

        scrollBy(direction) {
            const track = this.$refs.track;

            track.scrollBy({ left: direction * track.clientWidth, behavior: 'smooth' });
        },
    }));

    /*
     | <div x-data="heroSlider({ count: 3, interval: 6000 })">
     |   <div x-ref="track" class="snap-x snap-mandatory overflow-x-auto"> <div data-slide>…</div> … </div>
     |   <button @click="go(i)" :aria-current="active === i">
     */
    Alpine.data('heroSlider', (config = {}) => ({
        active: 0,
        count: Number(config.count) || 0,
        timer: null,
        paused: false,

        init() {
            const track = this.$refs.track;

            if (!track || this.count < 2) {
                return;
            }

            this.observer = new IntersectionObserver(
                (entries) => {
                    entries.forEach((entry) => {
                        if (entry.isIntersecting && entry.intersectionRatio >= 0.6) {
                            this.active = Number(entry.target.dataset.slide) || 0;
                        }
                    });
                },
                { root: track, threshold: [0.6] },
            );

            track.querySelectorAll('[data-slide]').forEach((slide) => this.observer.observe(slide));

            const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            if (!reduced && config.interval) {
                this.timer = setInterval(() => {
                    if (!this.paused && document.visibilityState === 'visible') {
                        this.go((this.active + 1) % this.count);
                    }
                }, Number(config.interval));
            }
        },

        destroy() {
            clearInterval(this.timer);

            if (this.observer) {
                this.observer.disconnect();
            }
        },

        go(index) {
            const track = this.$refs.track;
            const slide = track && track.querySelector(`[data-slide="${index}"]`);

            if (slide) {
                track.scrollTo({ left: slide.offsetLeft - track.offsetLeft, behavior: 'smooth' });
                this.active = index;
            }
        },

        prev() {
            this.go((this.active - 1 + this.count) % this.count);
        },

        next() {
            this.go((this.active + 1) % this.count);
        },
    }));
}
