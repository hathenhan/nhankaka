/*
 | Countdown to an ISO-8601 instant (flash sales). Rendered from the visitor's
 | clock, so the HTML stays cacheable.
 |   <div x-data="countdown('2026-12-01T00:00:00+07:00')" x-show="!expired">
 |     <span x-text="hours"></span>:<span x-text="minutes"></span>:<span x-text="seconds"></span>
 */
export default function (Alpine) {
    Alpine.data('countdown', (endsAt) => ({
        days: 0,
        hours: '00',
        minutes: '00',
        seconds: '00',
        expired: false,
        timer: null,

        init() {
            this.end = new Date(endsAt).getTime();
            this.tick();

            if (!this.expired) {
                this.timer = setInterval(() => this.tick(), 1000);
            }
        },

        destroy() {
            clearInterval(this.timer);
        },

        tick() {
            const left = Number.isFinite(this.end) ? Math.max(0, this.end - Date.now()) : 0;
            const total = Math.floor(left / 1000);
            const pad = (value) => String(value).padStart(2, '0');

            this.days = Math.floor(total / 86400);
            this.hours = pad(Math.floor((total % 86400) / 3600));
            this.minutes = pad(Math.floor((total % 3600) / 60));
            this.seconds = pad(total % 60);

            if (total === 0 && !this.expired) {
                this.expired = true;
                clearInterval(this.timer);
                this.$dispatch('countdown-end');
            }
        },
    }));
}
